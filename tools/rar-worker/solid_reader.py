"""Experimental strict RAR4 solid adapter, not used by the default worker."""
from contextlib import contextmanager
import io
import os
from pathlib import Path
import stat
import struct
import subprocess
import zlib

import convert


def is_solid(source):
    # Selection is by header, never by a failed native decode. Full validation
    # follows before the helper starts. The non-solid path stays unchanged.
    with source.open("rb") as handle:
        prefix = handle.read(14)
    return (len(prefix) == 14 and prefix[:7] == convert.RAR4
            and prefix[9] == 0x73 and bool(struct.unpack_from("<H", prefix, 10)[0] & 8))


def header(handle):
    raw = convert.read_exact(handle, 7)
    crc, kind, flags, size = struct.unpack("<HBHH", raw)
    if size < 7:
        raise convert.Rejected("Invalid solid header length")
    body = convert.read_exact(handle, size - 7)
    if zlib.crc32(raw[2:] + body) & 0xffff != crc:
        raise convert.Rejected("Invalid solid header checksum")
    return kind, flags, body


def timestamp_extra(data):
    # Validate length of all four optional RAR4 extended time fields.
    extra = io.BytesIO(data)
    flags = struct.unpack("<H", convert.read_exact(extra, 2))[0]
    for index in range(4):
        mode = (flags >> (12 - index * 4)) & 15
        if mode & 8:
            convert.read_exact(extra, (4 if index else 0) + (mode & 3))
        elif mode:
            raise convert.Rejected("Invalid solid timestamp flags")
    if extra.read(1):
        raise convert.Rejected("Unexpected solid header data")


def manifest(source, input_size):
    """Strict initial subset: standalone, ASCII paths, RAR3/4 compression,
    regular Unix or ordinary DOS/Windows files, exact header layout."""
    result = []
    total = 0
    with source.open("rb") as handle:
        if convert.read_exact(handle, 7) != convert.RAR4:
            raise convert.Rejected("Expected RAR4")
        kind, flags, body = header(handle)
        if kind != 0x73 or flags != 8 or body != bytes(6):
            raise convert.Rejected("Unsupported solid main header")
        while handle.tell() < input_size:
            kind, flags, body = header(handle)
            if kind == 0x7b and flags in (0, 0x4000) and not body and handle.tell() == input_size:
                return result
            if (kind != 0x74 or flags & ~0x90f0 or not flags & 0x8000
                    or len(body) < 25):
                raise convert.Rejected("Unsupported solid file header")
            packed, size, host, crc, _, version, method, name_len, attr = struct.unpack_from("<IIBIIBBHI", body)
            directory = flags & 0xe0 == 0xe0
            if version not in (20, 26, 29, 36) or not 0x30 <= method <= 0x35:
                raise convert.Rejected("Unsupported solid compression")
            if host == 3:
                if stat.S_IFMT(attr) != (stat.S_IFDIR if directory else stat.S_IFREG):
                    raise convert.Rejected("Nonregular solid member")
            elif host in (0, 2):
                if attr & ~0x37 or bool(attr & 0x10) != directory:
                    raise convert.Rejected("Unsupported solid DOS attributes")
            else:
                raise convert.Rejected("Unsupported solid host type")
            if not 0 < name_len <= len(body)-25 or name_len > convert.MAX_PATH:
                raise convert.Rejected("Invalid solid member name length")
            try:
                name = body[25:25+name_len].decode("ascii").replace(chr(92), "/")
            except UnicodeDecodeError:
                raise convert.Rejected("Unsupported solid filename encoding") from None
            name = convert.validate_name(name, directory)
            extra = body[25+name_len:]
            if flags & 0x1000:
                timestamp_extra(extra)
            elif extra:
                raise convert.Rejected("Unexpected solid header data")
            if ((directory and (packed or size or crc)) or (method == 0x30 and packed != size)
                    or (flags & 0x10 and not result)):
                raise convert.Rejected("Invalid solid member payload")
            if (len(result) >= convert.MAX_MEMBERS or size > convert.MAX_MEMBER
                    or total + size > convert.MAX_TOTAL or packed > input_size-handle.tell()):
                raise convert.Rejected("Solid archive exceeds limits")
            result.append((directory, size, crc, name))
            total += size
            handle.seek(packed, io.SEEK_CUR)
    raise convert.Rejected("Solid archive end missing")


class Entry:
    def __init__(self, stream, record):
        self.stream = stream
        self.isdir, self.size, _, self.pathname = record
        self.isfile = not self.isdir
        self.islnk = self.issym = False
        self.remaining = self.size

    def get_blocks(self, chunk):
        while self.remaining:
            block = convert.read_exact(self.stream, min(chunk, self.remaining))
            self.remaining -= len(block)
            yield block


def entries(stream, records):
    for record in records:
        kind = convert.read_exact(stream, 1)[0]
        if kind != (2 if record[0] else 1):
            raise convert.Rejected("Unexpected solid decoder member type")
        name_len, size = struct.unpack("<HQ", convert.read_exact(stream, 10))
        if not 0 < name_len <= convert.MAX_PATH or size != record[1]:
            raise convert.Rejected("Unexpected solid decoder member size")
        try:
            name = convert.read_exact(stream, name_len).decode("utf-8", errors="strict")
        except UnicodeDecodeError:
            raise convert.Rejected("Invalid solid decoder name") from None
        if convert.validate_name(name, record[0]) != record[3]:
            raise convert.Rejected("Unexpected solid decoder member name")
        entry = Entry(stream, record)
        yield entry
        if entry.remaining:
            raise convert.Rejected("Solid decoder member not consumed")
    if convert.read_exact(stream, 1) != bytes(1) or stream.read(1):
        raise convert.Rejected("Unexpected solid decoder end")


@contextmanager
def reader(source, records):
    # Fixed executable, no shell, filenames or archive-driven CLI options.
    # The helper only receives the source as an already opened descriptor.
    with source.open("rb") as handle, subprocess.Popen(
            ["/usr/local/bin/rmarchiv-solid-reader"], stdin=handle,
            stdout=subprocess.PIPE, stderr=subprocess.DEVNULL,
            env={"GOMAXPROCS": "1", "GOMEMLIMIT": "128MiB", "LANG": "C.UTF-8"}) as process:
        try:
            yield entries(process.stdout, records)
            if process.wait(timeout=5) != 0:
                raise convert.Rejected("Solid decoder did not complete successfully")
        finally:
            if process.poll() is None:
                process.kill()
                process.wait(timeout=5)


if __name__ == "__main__":
    # Separate experimental image only; default worker never imports this.
    import sys
    raise SystemExit(convert.main(sys.modules[__name__]))
