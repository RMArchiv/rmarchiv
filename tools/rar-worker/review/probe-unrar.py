# Fixed public reference fixture only, not a production adapter.
from pathlib import Path
import hashlib
import subprocess
import tempfile
import zlib

source = Path("/fixtures/rar3-solid.rar")
raw = source.read_bytes()
assert len(raw) == 221
assert hashlib.sha256(raw).hexdigest() == "0944932546b994f282cdb3ac724112c312d406b4c1aecfe1eaf9e734e8f96aa2"
def read_fixture(path, name):
    args = ["/usr/bin/unrar-nonfree", "p", "-inul", "-p-", "-y", "--", str(path)]
    if name:
        args.append(name)
    return subprocess.run(args, stdin=subprocess.DEVNULL, capture_output=True, timeout=5, check=False)

first = read_fixture(source, "stest1.txt")
second = read_fixture(source, "stest2.txt")
both = read_fixture(source, None)
for result in (first, second):
    assert result.returncode == 0
    assert len(result.stdout) == 2048
    assert zlib.crc32(result.stdout) == 0xc5b7e6a2
assert first.stdout == second.stdout
assert both.returncode == 0 and both.stdout == first.stdout + second.stdout
print("Both solid members and concatenated stream byte-exact, CRC32 c5b7e6a2")
print("Expanded member SHA256:", hashlib.sha256(first.stdout).hexdigest())
with tempfile.TemporaryDirectory() as work:
    damaged = Path(work) / "damaged.rar"
    # Change a compressed byte in the first member, without changing its header.
    import struct
    main = 7
    member = main + struct.unpack_from("<H",raw,main+5)[0]
    offset = member + struct.unpack_from("<H",raw,member+5)[0] + 30
    damaged.write_bytes(raw[:offset] + bytes([raw[offset] ^ 0xff]) + raw[offset+1:])
    result = read_fixture(damaged, None)
    print("Corrupt fixture exit:", result.returncode, "stdout bytes:", len(result.stdout))
    assert result.returncode != 0
assert source.read_bytes() == raw
print("Original unchanged")
