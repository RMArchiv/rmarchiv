"""Test-only image entrypoint: real CLI, immutable synthetic input and bounded scratch."""
import errno
import hashlib
import json
import os
from pathlib import Path
import resource
import signal
import subprocess
import sys
import zipfile

import convert
from test_convert import rar5

SOURCE = Path("/input/source.rar")
OUTPUT = Path("/output")


def fixture_bytes():
    return b"".join(hashlib.sha256(i.to_bytes(4, "little")).digest()
                    for i in range(2048))


def prepare():
    SOURCE.parent.mkdir(mode=0o755)
    SOURCE.write_bytes(rar5([("Game", None), ("Game/fixture.bin", fixture_bytes())]))
    SOURCE.chmod(0o444)


def check_sandbox():
    assert os.getpid() != 1, 'Run worker under a container init'
    assert os.getuid() == os.geteuid() == 65534
    status = dict(line.split(":", 1) for line in Path("/proc/self/status").read_text().splitlines()
                  if ":" in line)
    assert int(status["CapEff"].strip(), 16) == 0
    assert int(status["CapBnd"].strip(), 16) == 0
    assert status["NoNewPrivs"].strip() == "1"
    assert {p.name for p in Path("/sys/class/net").iterdir()} == {"lo"}
    # CI and the DEV Docker host use cgroup v2. Fail rather than report
    # isolation if the expected kernel controls are not observable.
    cgroup = Path("/sys/fs/cgroup")
    assert int((cgroup / "memory.max").read_text()) == 384 * 1024 * 1024
    assert int((cgroup / "memory.swap.max").read_text()) == 0
    quota, period = map(int, (cgroup / "cpu.max").read_text().split())
    assert 0 < quota <= period
    assert int((cgroup / "pids.max").read_text()) == 32
    assert os.statvfs(SOURCE).f_flag & os.ST_RDONLY
    assert not os.statvfs(OUTPUT).f_flag & os.ST_RDONLY
    assert not any(OUTPUT.iterdir())
    try:
        SOURCE.open("r+b").close()
    except OSError as exc:
        assert exc.errno in (errno.EROFS, errno.EACCES)
    else:
        raise AssertionError("Source can be opened for writing")


def check_run(mode):
    check_sandbox()
    source_digest = convert.digest(SOURCE)
    capacity = os.statvfs(OUTPUT).f_blocks * os.statvfs(OUTPUT).f_frsize
    if mode == "success":
        assert capacity >= 1024 * 1024
    else:
        assert capacity <= 4096
    # Invoke exactly the production CLI, with no patched parser or limits.
    result = subprocess.run([sys.executable, "/worker/convert.py"],
                            capture_output=True, text=True, timeout=30)
    assert not result.stderr, result.stderr
    assert convert.digest(SOURCE) == source_digest
    if mode == "success":
        assert result.returncode == 0, result.stdout
        receipt = json.loads(result.stdout)
        folder = OUTPUT / "result"
        assert receipt == json.loads((folder / "receipt.json").read_text())
        assert receipt["source_sha256"] == source_digest
        assert receipt["derived_sha256"] == convert.digest(folder / "derived.zip")
        assert receipt["expanded_bytes"] == len(fixture_bytes())
        assert receipt["files"] == 1
        with zipfile.ZipFile(folder / "derived.zip") as archive:
            assert archive.namelist() == ["Game/fixture.bin"]
            assert archive.read("Game/fixture.bin") == fixture_bytes()
        assert {p.name for p in OUTPUT.iterdir()} == {"result"}
        # A second invocation must not replace an already completed output.
        retry = subprocess.run([sys.executable, "/worker/convert.py"],
                               capture_output=True, text=True, timeout=30)
        assert retry.returncode == 1
        assert convert.digest(folder / "derived.zip") == receipt["derived_sha256"]
    else:
        assert result.returncode == 1, result.stdout
        assert "no result is approved" in result.stdout
        assert not any(OUTPUT.iterdir()), "Partial output survived quota failure"
    assert convert.digest(SOURCE) == source_digest
    print("Actual CLI sandbox " + mode + ": passed")


def check_limits():
    # Invoke real main against the same immutable input and inspect its
    # resulting process limits. The quota scenario already tests failure.
    check_sandbox()
    assert convert.main() == 0
    assert resource.getrlimit(resource.RLIMIT_CPU) == (120, 125)
    assert resource.getrlimit(resource.RLIMIT_FSIZE) == (1100 * 1024 * 1024,) * 2
    assert resource.getrlimit(resource.RLIMIT_NOFILE) == (64, 64)
    assert 0 < signal.alarm(0) <= 180
    print("Actual CLI configured process limits: passed")


def check_enforced_limits():
    check_sandbox()
    source_digest = convert.digest(SOURCE)

    # A supervisor may supply stricter limits. A real conversion must fail
    # cleanly if the output file exceeds that limit, even with ample scratch.
    def limit_file():
        resource.setrlimit(resource.RLIMIT_FSIZE, (4096, 4096))

    result = subprocess.run([sys.executable, "/worker/convert.py"],
                            preexec_fn=limit_file, capture_output=True,
                            text=True, timeout=15)
    assert result.returncode == 1, (result.returncode, result.stdout)
    assert "no result is approved" in result.stdout
    assert not any(OUTPUT.iterdir())
    assert convert.digest(SOURCE) == source_digest

    # Bounded child probes, never an unbounded load on the host. Shortened
    # inherited CPU limit and test-only alarm exercise actual kernel signals.
    cpu = subprocess.run([sys.executable, __file__, "probe-cpu"], timeout=8)
    assert cpu.returncode in (-signal.SIGXCPU, -signal.SIGKILL), cpu.returncode
    wall = subprocess.run([sys.executable, __file__, "probe-wall"], timeout=5)
    assert wall.returncode == -signal.SIGALRM, wall.returncode
    fd = subprocess.run([sys.executable, __file__, "probe-fd"], timeout=5)
    assert fd.returncode == 0
    assert not any(OUTPUT.iterdir())
    assert convert.digest(SOURCE) == source_digest
    print("Actual file-size, CPU, alarm and descriptor enforcement: passed")


def check_cgroup_limits():
    check_sandbox()
    digest = convert.digest(SOURCE)
    # A single bounded child exceeds the no-swap container memory budget.
    # cgroup v2 reports the resulting OOM kill; no host files or services used.
    events = Path("/sys/fs/cgroup/memory.events")
    def oom_kills():
        return int(dict(line.split() for line in events.read_text().splitlines())["oom_kill"])

    before = oom_kills()
    child = subprocess.run([sys.executable, __file__, "probe-memory"], timeout=15)
    assert child.returncode == -signal.SIGKILL, child.returncode
    assert oom_kills() > before, "Expected kernel cgroup OOM kill"

    # At most 32 children, all waiting and all reaped in finally. Verify the
    # kernel rejects another process under the container's actual PID cap.
    children = []
    try:
        for _ in range(32):
            try:
                children.append(subprocess.Popen(["/usr/bin/sleep", "15"]))
            except OSError as exc:
                assert exc.errno == errno.EAGAIN, exc.errno
                break
        else:
            raise AssertionError("PID ceiling did not reject a process")
        assert 1 <= len(children) < 32
    finally:
        for process in children:
            process.terminate()
        for process in children:
            process.wait(timeout=5)
    assert not any(OUTPUT.iterdir())
    assert convert.digest(SOURCE) == digest
    print("Actual no-swap memory and PID ceiling enforcement: passed")


def probe(mode):
    # Only in the test image, never reachable through the conversion CLI.
    if mode == "probe-cpu":
        resource.setrlimit(resource.RLIMIT_CPU, (1, 2))
        convert.apply_process_limits()
        assert resource.getrlimit(resource.RLIMIT_CPU) == (1, 2)
        while True:
            pass
    elif mode == "probe-wall":
        import time
        convert.apply_process_limits(wall_seconds=1)
        time.sleep(4)
        raise AssertionError("Alarm did not interrupt the process")
    elif mode == "probe-fd":
        convert.apply_process_limits()
        handles = []
        try:
            for _ in range(65):
                try:
                    handles.append(os.open("/dev/null", os.O_RDONLY))
                except OSError as exc:
                    assert exc.errno == errno.EMFILE, exc.errno
                    return
            raise AssertionError("Descriptor limit not enforced")
        finally:
            for fd in handles:
                os.close(fd)
    elif mode == "probe-memory":
        # bytearray alone may use lazy zero pages, so explicitly touch them.
        data = bytearray(400 * 1024 * 1024)
        for offset in range(0, len(data), 4096):
            data[offset] = 1
        raise AssertionError("Memory ceiling not enforced")
    else:
        raise AssertionError("Unknown test probe")


if __name__ == "__main__":
    if sys.argv[1:] == ["prepare"]:
        prepare()
    elif sys.argv[1:] == ["limits"]:
        check_limits()
    elif sys.argv[1:] in (["success"], ["quota"]):
        check_run(sys.argv[1])
    elif sys.argv[1:] == ["enforced"]:
        check_enforced_limits()
    elif sys.argv[1:] == ["cgroup"]:
        check_cgroup_limits()
    elif len(sys.argv) == 2 and sys.argv[1].startswith("probe-"):
        probe(sys.argv[1])
    else:
        raise SystemExit("Expected prepare, limits, success, quota, enforced or cgroup")
