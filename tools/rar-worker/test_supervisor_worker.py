"""Deliberately failing synthetic worker, only in supervisor-test image."""
import errno
import os
from pathlib import Path
import time

source = Path("/input/source.rar").read_bytes()
output = Path("/output")
result = output / "result"
result.mkdir(mode=0o700)
if source.endswith(b"timeout"):
    (result / "started").write_bytes(b"synthetic timeout")
    time.sleep(30)
elif source.endswith(b"quota"):
    try:
        with (result / "scratch.bin").open("xb", buffering=0) as stream:
            for _ in range(640):
                stream.write(b"x" * 65536)
                os.fsync(stream.fileno())
    except OSError as exc:
        # Distinguish an actual ENOSPC from any other failure. The supervisor
        # must preserve the exit code for the host integration test.
        if exc.errno == errno.ENOSPC:
            raise SystemExit(73)
        raise
    raise SystemExit(74)
elif source.endswith(b"symlink"):
    (result / "derived.zip").symlink_to("/input/source.rar")
    (result / "receipt.json").write_text("{}")
else:
    (result / "derived.zip").write_bytes(b"not an approved archive")
    (result / "receipt.json").write_text("{}")
    for path in result.iterdir():
        path.chmod(0o440)
    if source.endswith(b"failure"):
        raise SystemExit(1)
