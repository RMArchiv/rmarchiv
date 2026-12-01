"""Convert one RAR to a bounded, inert ZIP in a dedicated offline worker."""
from contextlib import contextmanager
import hashlib
import io
import json
import logging
import os
from pathlib import Path
import resource
import signal
import stat
import struct
import tempfile
import zlib
import zipfile


MAX_INPUT = 2_147_483_647
MAX_MEMBERS = 20_000
MAX_MEMBER = 64 * 1024 * 1024
MAX_TOTAL = 1024 * 1024 * 1024
MAX_PATH = 1024
MAX_DEPTH = 32
MAX_DIRECTORIES = 20_000
CHUNK = 64 * 1024
RAR4 = b"Rar!\x1a\x07\x00"
RAR5 = b"Rar!\x1a\x07\x01\x00"


class Rejected(Exception):
    """Fixed validation messages only."""


class RejectWarnings(logging.Handler):
    def emit(self, record):
        raise Rejected("RAR parser reported an unsupported or damaged entry")


def fingerprint(path):
    info = path.lstat()
    if not stat.S_ISREG(info.st_mode):
        raise Rejected("Expected regular source file")
    return info.st_dev, info.st_ino, info.st_size, info.st_mtime_ns, info.st_ctime_ns


def digest(path):
    with path.open("rb") as source:
        return hashlib.file_digest(source, "sha256").hexdigest()


def validate_name(name, directory):
    if not isinstance(name, str):
        raise Rejected("Unsupported filename encoding")
    if directory and name.endswith("/"):
        name = name[:-1]
    if (not name or len(name.encode("utf-8", errors="strict")) > MAX_PATH
            or "\\" in name or ":" in name or name.startswith("/")
            or any(ord(char) < 32 or ord(char) == 127 for char in name)
            or len(name.split("/")) > MAX_DEPTH
            or any(part in ("", ".", "..") for part in name.split("/"))):
        raise Rejected("Unsafe archive member path")
    return name


def vint(handle):
    value = 0
    for i in range(10):
        byte = handle.read(1)
        if not byte:
            raise Rejected("Incomplete RAR header")
        value |= (byte[0] & 127) << (7 * i)
        if not byte[0] & 128:
            if value > 0xffffffffffffffff:
                raise Rejected('Invalid RAR header integer')
            return value
    raise Rejected("Invalid RAR header integer")


def source_format(source):
    # Reject volume sets and encrypted main headers before opening the decoder.
    with source.open("rb") as handle:
        magic = handle.read(8)
        if magic.startswith(RAR4):
            handle.seek(len(RAR4))
            header = handle.read(7)
            if len(header) != 7:
                raise Rejected("Incomplete RAR4 header")
            crc, kind, flags, size = struct.unpack("<HBHH", header)
            if kind != 0x73 or size < 13 or flags & 0x81:
                raise Rejected("Unsupported RAR4 main header")
            body = handle.read(size - 7)
            if len(body) != size - 7 or (zlib.crc32(header[2:] + body) & 0xffff) != crc:
                raise Rejected("Damaged RAR4 main header")
            # The RAR4 decoder cannot continue a solid dictionary across files.
            # Reject explicitly rather than decoding a partial archive first.
            if flags & 0x0008:
                raise Rejected("RAR4 solid archives are not supported")
            return "rar"
        if magic == RAR5:
            checksum = handle.read(4)
            start = handle.tell()
            size = vint(handle)
            end = handle.tell()
            if len(checksum) != 4 or not 1 <= size <= 1024 * 1024:
                raise Rejected("Invalid RAR5 main header size")
            handle.seek(start)
            size_bytes = handle.read(end - start)
            body = handle.read(size)
            if len(body) != size or zlib.crc32(size_bytes + body) != struct.unpack("<I",checksum)[0]:
                raise Rejected("Damaged RAR5 main header")
            header = io.BytesIO(body)
            kind = vint(header)
            flags = vint(header)
            # 0x04 means skip an unknown block on update, not split or encryption.
            # Only known main/file/end types are accepted by the manifest.
            if kind != 1 or flags & ~5:
                raise Rejected("Unsupported RAR5 main header")
            extra = vint(header) if flags & 1 else 0
            archive_flags = vint(header)
            if archive_flags & 3:
                raise Rejected("Multi-volume RAR is not supported")
            if archive_flags & ~0x1c or header.tell() != len(body) - extra:
                raise Rejected("Unsupported RAR5 archive header fields")
            return "rar5"
        raise Rejected("Only standalone RAR4 and RAR5 archives are accepted")


def read_exact(handle, length):
    data = handle.read(length)
    if len(data) != length:
        raise Rejected("Truncated RAR header")
    return data


def integrity_manifest(source, archive_format, input_size):
    """Independently verify file-header CRCs and record data CRCs in archive order.

    This deliberately accepts only a bounded standalone main/file/end sequence.
    Unknown service blocks, split entries and checksum-less files fail closed.
    The native decoder is still responsible for names, types and decompression.
    """
    manifest = []
    total = 0
    with source.open("rb") as handle:
        handle.seek(len(RAR4 if archive_format == "rar" else RAR5))
        first = True
        while handle.tell() < input_size:
            packed = 0
            if archive_format == "rar":
                header = read_exact(handle, 7)
                checksum, kind, flags, size = struct.unpack("<HBHH", header)
                if size < 7:
                    raise Rejected("Invalid RAR4 header size")
                body = read_exact(handle, size - 7)
                if zlib.crc32(header[2:] + body) & 0xffff != checksum:
                    raise Rejected("Damaged RAR4 header")
                if first and kind == 0x73:
                    if flags & 0x0008:
                        raise Rejected("RAR4 solid archives are not supported")
                    first = False
                    continue
                if kind == 0x7b and not flags & 1:
                    if handle.tell() == input_size:
                        return manifest
                    raise Rejected("Unexpected data after RAR end")
                if kind != 0x74 or first or flags & 0x107 or not flags & 0x8000 or len(body) < 25:
                    raise Rejected("Unsupported RAR4 entry header")
                if flags & 0x0010:
                    raise Rejected("RAR4 solid entries are not supported")
                packed, expanded = struct.unpack_from("<II", body)
                crc = struct.unpack_from("<I", body, 9)[0]
                name_length = struct.unpack_from("<H", body, 19)[0]
                if not 0 < name_length <= len(body) - 25:
                    raise Rejected("Invalid RAR4 member name length")
                directory = flags & 0xe0 == 0xe0
            else:
                checksum = struct.unpack("<I", read_exact(handle, 4))[0]
                start = handle.tell()
                size = vint(handle)
                end = handle.tell()
                if not 1 <= size <= 1024 * 1024:
                    raise Rejected("Invalid RAR5 header size")
                handle.seek(start)
                size_bytes = read_exact(handle, end - start)
                body = read_exact(handle, size)
                if zlib.crc32(size_bytes + body) != checksum:
                    raise Rejected("Damaged RAR5 header")
                header = io.BytesIO(body)
                kind, flags = vint(header), vint(header)
                if flags & ~7:
                    raise Rejected("Unsupported RAR5 entry flags")
                extra = vint(header) if flags & 1 else 0
                packed = vint(header) if flags & 2 else 0
                if extra > len(body) - header.tell():
                    raise Rejected("Invalid RAR5 extra area")
                if first and kind == 1 and not packed:
                    first = False
                    continue
                if kind == 5 and not packed and not vint(header) & 1:
                    if handle.tell() == input_size:
                        return manifest
                    raise Rejected("Unexpected data after RAR end")
                if kind != 2 or first:
                    raise Rejected("Unsupported RAR5 entry header")
                file_flags = vint(header)
                if file_flags & ~7:
                    raise Rejected("Unsupported RAR5 file flags")
                directory = bool(file_flags & 1)
                expanded = vint(header)
                vint(header)  # attributes
                if file_flags & 2:
                    read_exact(header, 4)
                crc = struct.unpack("<I", read_exact(header, 4))[0] if file_flags & 4 else None
                if crc is None and not directory:
                    raise Rejected("RAR5 member lacks required CRC32")
                vint(header)  # compression information
                vint(header)  # host OS
                name_length = vint(header)
                if not 0 < name_length <= len(body) - extra - header.tell():
                    raise Rejected("Invalid RAR5 member name length")
                read_exact(header, name_length)
                if header.tell() != len(body) - extra:
                    raise Rejected("Unexpected RAR5 file header data")
            if len(manifest) >= MAX_MEMBERS or expanded > MAX_MEMBER or total + expanded > MAX_TOTAL:
                raise Rejected("Declared RAR data exceeds limit")
            if directory and (packed or expanded):
                raise Rejected("Unexpected directory payload")
            if packed > input_size - handle.tell():
                raise Rejected("Truncated RAR payload")
            manifest.append((directory, expanded, crc))
            total += expanded
            handle.seek(packed, io.SEEK_CUR)
    raise Rejected("RAR end header missing")


@contextmanager
def private_stage(output):
    """Clean up only our two fixed filenames; never recursively traverse."""
    stage = Path(tempfile.mkdtemp(prefix=".staging-", dir=output))
    fd = os.open(stage, os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW)
    try:
        try:
            yield stage
        except BaseException:
            try:
                # The output is exclusively allocated to this worker. Do not
                # touch a replaced stage or follow links while removing files.
                opened = os.fstat(fd)
                current = stage.lstat()
                if (opened.st_dev, opened.st_ino) != (current.st_dev, current.st_ino):
                    raise Rejected("Staging directory changed; manual review required")
                for name in ("derived.zip", "receipt.json"):
                    try:
                        os.unlink(name, dir_fd=fd)
                    except FileNotFoundError:
                        pass
                # Unknown contents are never removed recursively, chmod'ed,
                # or followed. A nonempty directory is an unapproved failure.
                stage.rmdir()
            except OSError:
                raise Rejected("Staging cleanup incomplete; manual review required") from None
            raise
    finally:
        os.close(fd)


def convert(source, output, solid_decoder=None):
    import libarchive

    before = fingerprint(source)
    if not 0 < before[2] <= MAX_INPUT:
        raise Rejected("Source size exceeds limit")
    solid = solid_decoder is not None and solid_decoder.is_solid(source)
    archive_format = 'rar' if solid else source_format(source)
    if archive_format == 'rar5':
        # Noble's python3-libarchive-c 2.9 omits the RAR5 binding even though
        # the native library exports it. Enable only that format, not 'all'.
        from libarchive import ffi
        if not hasattr(ffi, 'read_support_format_rar5'):
            ffi.ffi('read_support_format_rar5', [ffi.c_archive_p], ffi.c_int, ffi.check_int)
    original_hash = digest(source)
    if solid:
        records = solid_decoder.manifest(source, before[2])
        manifest = [record[:3] for record in records]
        reader_context = solid_decoder.reader(source, records)
    else:
        manifest = integrity_manifest(source, archive_format, before[2])
        reader_context = libarchive.file_reader(str(source), format_name=archive_format, filter_name="none")
    if not output.is_dir() or output.is_symlink() or any(output.iterdir()):
        raise Rejected("Output must be an empty dedicated directory")

    # Publish a directory containing ZIP and receipt only after all checks.
    # Staging is inside the private output mount; a killed worker may leave it.
    with private_stage(output) as stage:
        archive_path = stage / "derived.zip"
        explicit = set()
        directories = {}
        regular = set()
        expected = {}
        total = count = 0
        with reader_context as reader, \
                zipfile.ZipFile(archive_path, "x", compression=zipfile.ZIP_DEFLATED,
                                compresslevel=1, allowZip64=False) as target:
            for entry in reader:
                count += 1
                if count > MAX_MEMBERS:
                    raise Rejected("Entry count exceeds limit")
                is_directory = entry.isdir
                if count > len(manifest):
                    raise Rejected('Decoder returned unexpected entry')
                declared_directory, declared_size, declared_crc = manifest[count - 1]
                if bool(is_directory) != declared_directory or entry.size != declared_size:
                    raise Rejected('Decoder entry differs from RAR header')
                if entry.islnk or entry.issym or not (is_directory or entry.isfile):
                    raise Rejected("Archive contains links or special files")
                name = validate_name(entry.pathname, is_directory)
                canonical = name.casefold()
                parts = name.split('/')
                parents = ['/'.join(parts[:i]) for i in range(1, len(parts))]
                if canonical in explicit or any(p.casefold() in regular for p in parents):
                    raise Rejected("Duplicate or conflicting archive path")
                explicit.add(canonical)
                for parent in parents + ([name] if is_directory else []):
                    key = parent.casefold()
                    if key in directories and directories[key] != parent:
                        raise Rejected('Ambiguous directory spelling')
                    directories[key] = parent
                    if len(directories) > MAX_DIRECTORIES:
                        raise Rejected('Directory count exceeds limit')
                if is_directory:
                    if entry.size not in (0, None):
                        raise Rejected("Unexpected directory payload")
                    continue
                if canonical in directories:
                    raise Rejected("Conflicting file and directory paths")
                regular.add(canonical)
                size = entry.size
                if not isinstance(size, int) or not 0 <= size <= MAX_MEMBER or total + size > MAX_TOTAL:
                    raise Rejected("Expanded data exceeds limit")
                # Use fixed non-executable metadata, never archive permissions.
                info = zipfile.ZipInfo(name, date_time=(1980, 1, 1, 0, 0, 0))
                info.create_system = 3
                info.external_attr = (stat.S_IFREG | 0o640) << 16
                info.compress_type = zipfile.ZIP_DEFLATED
                info._compresslevel = 1  # Python 3.12 ZipInfo-specific compression level
                written = 0
                sha = hashlib.sha256()
                crc = 0
                with target.open(info, "w") as member:
                    for block in entry.get_blocks(CHUNK):
                        written += len(block)
                        if written > size or total + written > MAX_TOTAL:
                            raise Rejected("Actual expanded data exceeds limit")
                        sha.update(block)
                        crc = zlib.crc32(block, crc)
                        member.write(block)
                if written != size or crc != declared_crc:
                    raise Rejected("Incomplete or damaged archive member")
                total += written
                expected[name] = sha.hexdigest()

        if count != len(manifest):
            raise Rejected('Decoder omitted RAR entries')
        if not regular:
            raise Rejected("Archive has no regular files")
        # Independent reread checks actual bytes and ZIP CRC before publication.
        with zipfile.ZipFile(archive_path, "r") as result:
            if len(result.infolist()) != len(expected):
                raise Rejected("Derived ZIP entry count differs")
            for info in result.infolist():
                with result.open(info) as member:
                    if hashlib.file_digest(member, "sha256").hexdigest() != expected[info.filename]:
                        raise Rejected("Derived ZIP member differs")
        if fingerprint(source) != before or digest(source) != original_hash:
            raise Rejected("Source changed during conversion")
        receipt = {
            "schema": 1,
            "source_format": archive_format,
            "source_sha256": original_hash,
            "source_bytes": before[2],
            "derived_sha256": digest(archive_path),
            "derived_bytes": archive_path.stat().st_size,
            "files": len(expected),
            "expanded_bytes": total,
        }
        receipt_path = stage / "receipt.json"
        receipt_path.write_text(json.dumps(receipt, sort_keys=True) + "\n", encoding="utf-8")
        for path in (archive_path, receipt_path):
            path.chmod(0o440)
            with path.open("rb") as handle:
                os.fsync(handle.fileno())
        # Fixed final name in an exclusively allocated output directory.
        final = output / "result"
        if final.exists() or final.is_symlink():
            raise Rejected("Result already exists")
        stage.rename(final)
        return receipt


def tighten_limit(kind, soft, hard):
    """Never relax a stricter limit supplied by the worker supervisor."""
    inherited_soft, inherited_hard = resource.getrlimit(kind)
    if inherited_hard != resource.RLIM_INFINITY:
        hard = min(hard, inherited_hard)
    if inherited_soft != resource.RLIM_INFINITY:
        soft = min(soft, inherited_soft)
    resource.setrlimit(kind, (min(soft, hard), hard))


def apply_process_limits(wall_seconds=180):
    # The CLI always uses the default wall clock limit. The optional argument
    # permits a short real-alarm test, not a configurable command-line override.
    tighten_limit(resource.RLIMIT_CPU, 120, 125)
    tighten_limit(resource.RLIMIT_FSIZE, 1100 * 1024 * 1024, 1100 * 1024 * 1024)
    tighten_limit(resource.RLIMIT_NOFILE, 64, 64)
    signal.signal(signal.SIGALRM, signal.SIG_DFL)
    signal.alarm(wall_seconds)


def main(solid_decoder=None):
    # Linux namespace PID 1 has special default signal semantics. Require
    # a real init/supervisor so the kernel's CPU/alarm signals can stop us.
    if os.getpid() == 1:
        print("Worker requires an init supervisor (--init)", flush=True)
        return 1
    # In addition to container limits, bound CPU, output file size and wall time.
    apply_process_limits()
    logger = logging.getLogger("libarchive")
    logger.handlers = [RejectWarnings()]
    logger.propagate = False
    logger.setLevel(logging.WARNING)
    try:
        receipt = convert(Path("/input/source.rar"), Path("/output"), solid_decoder)
    except Rejected as exc:
        print(str(exc), flush=True)
        return 1
    except Exception:
        # Never emit archive-controlled paths or decoder errors to shared logs.
        print("RAR conversion failed; no result is approved", flush=True)
        return 1
    print(json.dumps(receipt, sort_keys=True), flush=True)
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
