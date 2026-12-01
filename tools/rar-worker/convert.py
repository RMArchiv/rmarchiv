"""Convert one RAR to a bounded, inert ZIP in a dedicated offline worker."""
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
            if kind != 1 or flags & ~1:
                raise Rejected("Unsupported RAR5 main header")
            if flags & 1:
                vint(header)  # extra-area size
            if vint(header) & 1:
                raise Rejected("Multi-volume RAR is not supported")
            return "rar5"
        raise Rejected("Only standalone RAR4 and RAR5 archives are accepted")


def convert(source, output):
    import libarchive

    before = fingerprint(source)
    if not 0 < before[2] <= MAX_INPUT:
        raise Rejected("Source size exceeds limit")
    archive_format = source_format(source)
    original_hash = digest(source)
    if not output.is_dir() or output.is_symlink() or any(output.iterdir()):
        raise Rejected("Output must be an empty dedicated directory")

    # Publish a directory containing ZIP and receipt only after all checks.
    # Staging is inside the private output mount; a killed worker may leave it.
    with tempfile.TemporaryDirectory(prefix=".staging-", dir=output) as temp:
        stage = Path(temp)
        archive_path = stage / "derived.zip"
        explicit = set()
        directories = {}
        regular = set()
        expected = {}
        total = count = 0
        with libarchive.file_reader(str(source), format_name=archive_format,
                                    filter_name="none") as reader, \
                zipfile.ZipFile(archive_path, "x", compression=zipfile.ZIP_DEFLATED,
                                compresslevel=1, allowZip64=False) as target:
            for entry in reader:
                count += 1
                if count > MAX_MEMBERS:
                    raise Rejected("Entry count exceeds limit")
                is_directory = entry.isdir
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
                with target.open(info, "w") as member:
                    for block in entry.get_blocks(CHUNK):
                        written += len(block)
                        if written > size or total + written > MAX_TOTAL:
                            raise Rejected("Actual expanded data exceeds limit")
                        sha.update(block)
                        member.write(block)
                if written != size:
                    raise Rejected("Incomplete archive member")
                total += written
                expected[name] = sha.hexdigest()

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


def main():
    # In addition to container limits, bound CPU, output file size and wall time.
    resource.setrlimit(resource.RLIMIT_CPU, (120, 125))
    resource.setrlimit(resource.RLIMIT_FSIZE, (1100 * 1024 * 1024, 1100 * 1024 * 1024))
    resource.setrlimit(resource.RLIMIT_NOFILE, (64, 64))
    signal.alarm(180)
    logger = logging.getLogger("libarchive")
    logger.handlers = [RejectWarnings()]
    logger.propagate = False
    logger.setLevel(logging.WARNING)
    try:
        receipt = convert(Path("/input/source.rar"), Path("/output"))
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
