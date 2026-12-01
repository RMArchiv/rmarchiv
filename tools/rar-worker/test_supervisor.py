"""Host integration tests: run ONLY on a disposable, dedicated CI runner.

Creates a fresh 32 MiB loop-backed ext4 filesystem for each test. No live
storage, network, Docker socket inside worker, or real archive input.
"""
from contextlib import contextmanager
from concurrent.futures import ThreadPoolExecutor
import hashlib
import json
import os
from pathlib import Path
import subprocess
import sys
import struct
import tempfile
import uuid
import time
import unittest
import zipfile

import supervisor
from test_convert import block4, rar4, rar5


PRODUCTION = os.environ.get("RMARCHIV_SUPERVISOR_IMAGE")
FAILING = os.environ.get("RMARCHIV_SUPERVISOR_TEST_IMAGE")
SOLID = os.environ.get("RMARCHIV_SUPERVISOR_SOLID_IMAGE")
SOLID_BLOCKING = os.environ.get("RMARCHIV_SUPERVISOR_SOLID_BLOCKING_IMAGE")
SOLID_FIXTURE = os.environ.get("RMARCHIV_SUPERVISOR_SOLID_FIXTURE")
SOLID_SOURCE_SHA = "0944932546b994f282cdb3ac724112c312d406b4c1aecfe1eaf9e734e8f96aa2"
SOLID_MEMBER_SHA = "2eaebb4c18cdef7f20089f8a2fa3475bc59c2a193f66e2f1513609a4bef13e22"


class HostSupervisorTest(unittest.TestCase):
    @classmethod
    def setUpClass(cls):
        if (os.environ.get("RMARCHIV_DISPOSABLE_CI") != "1"
                or os.geteuid() != 0 or not PRODUCTION or not FAILING
                or not SOLID or not SOLID_FIXTURE or not SOLID_BLOCKING
                or len({PRODUCTION, FAILING, SOLID, SOLID_BLOCKING}) != 4):
            raise RuntimeError("Only a dedicated synthetic CI runner is allowed")
        supervisor.verify_image(PRODUCTION)
        supervisor.verify_image(FAILING)
        supervisor.verify_image(SOLID, solid_candidate=True)
        supervisor.verify_image(SOLID_BLOCKING, solid_candidate=True)
        os.umask(0o077)

    def setUp(self):
        self.temp = tempfile.TemporaryDirectory(prefix="rmarchiv-rar-ci-", dir="/tmp")
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name)
        input_dir = self.root / "input"
        input_dir.mkdir(mode=0o700)
        self.source = input_dir / "source.rar"
        self.scratch = self.root / "scratch"
        self.scratch.mkdir(mode=0o700)

    def prepare(self, data):
        if self.source.exists():
            self.source.unlink()
        self.source.write_bytes(data)
        self.source.chmod(0o444)

    @contextmanager
    def bounded_disk(self):
        image = self.root / "scratch.ext4"
        with image.open("xb") as file:
            file.truncate(32 * 1024 * 1024)
        subprocess.run(["/usr/sbin/mkfs.ext4", "-q", "-F", str(image)],
                       check=True, timeout=15)
        subprocess.run(["/usr/bin/mount", "-o", "loop,nodev,nosuid,noexec",
                        str(image), str(self.scratch)], check=True, timeout=15)
        try:
            self.scratch.chmod(0o700)
            self.assertEqual(supervisor.verify_scratch(self.scratch), self.scratch)
            yield
        finally:
            subprocess.run(["/usr/bin/umount", str(self.scratch)], check=True, timeout=15)

    def jobs(self):
        return [p for p in self.scratch.iterdir() if p.name != "lost+found"]

    def assert_removed(self, job):
        token = job.name
        self.assertEqual(supervisor.docker("ps", "-aq", "--filter",
                         "label=rmarchiv.rar.run=" + token), "")

    def solid_fixture(self):
        with Path(SOLID_FIXTURE).open("rb") as stream:
            raw = stream.read(222)
        self.assertEqual(len(raw), 221)
        self.assertEqual(hashlib.sha256(raw).hexdigest(), SOLID_SOURCE_SHA)
        return raw

    @staticmethod
    def process_identity(pid):
        # Linux proc stat field 22 (starttime) distinguishes a recycled PID.
        try:
            fields = Path("/proc", str(pid), "stat").read_text().rsplit(")", 1)[1].split()
            return fields[19]
        except FileNotFoundError:
            return None

    def wait_for_solid_child(self):
        until = time.monotonic() + 10
        while time.monotonic() < until:
            jobs = self.jobs()
            if jobs and (jobs[0] / "output" / "solid-child.started").is_file():
                job = jobs[0]
                record = json.loads((job / "run.json").read_text())
                self.assertEqual(record["image"], SOLID_BLOCKING)
                cid = supervisor.docker("inspect", "--format", "{{.Id}}", record["container"])
                # Only inspect processes of this uniquely identified synthetic container.
                rows = supervisor.docker("top", cid, "-eo", "pid,args").splitlines()[1:]
                children = [int(row.split(None, 1)[0]) for row in rows
                            if "/usr/local/bin/rmarchiv-solid-reader" in row]
                self.assertEqual(len(children), 1)
                pid = children[0]
                identity = self.process_identity(pid)
                self.assertIsNotNone(identity)
                return job, cid, pid, identity
            time.sleep(0.05)
        self.fail("Solid subprocess did not become ready")

    def assert_child_removed(self, job, pid, identity):
        self.assert_removed(job)
        until = time.monotonic() + 5
        while self.process_identity(pid) == identity and time.monotonic() < until:
            time.sleep(0.05)
        self.assertNotEqual(self.process_identity(pid), identity)
        self.assertFalse((job / "accepted.json").exists())
        self.assertFalse((job / "output" / "result").exists())

    def test_solid_external_deadline_removes_blocked_child(self):
        original = self.solid_fixture()
        self.prepare(original)
        with self.bounded_disk(), ThreadPoolExecutor(max_workers=1) as pool:
            future = pool.submit(supervisor.supervise, SOLID_BLOCKING,
                                 self.source, self.scratch, deadline=12, solid_candidate=True)
            job, cid, pid, identity = self.wait_for_solid_child()
            with self.assertRaises(supervisor.Refused) as failure:
                future.result(timeout=25)
            self.assertNotIsInstance(failure.exception, supervisor.WorkerExit)
            self.assert_child_removed(job, pid, identity)
            self.assertEqual(self.source.read_bytes(), original)

    def test_solid_orphan_abort_removes_blocked_child(self):
        original = self.solid_fixture()
        self.prepare(original)
        with self.bounded_disk():
            process = subprocess.Popen([sys.executable, "-I", "-B",
                                        str(Path(supervisor.__file__).resolve()),
                                        "--image", SOLID_BLOCKING, "--source", str(self.source),
                                        "--scratch", str(self.scratch), "--solid-candidate"],
                                       stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
            try:
                job, cid, pid, identity = self.wait_for_solid_child()
                with self.assertRaises(BlockingIOError):
                    supervisor.abort_run(self.scratch, job.name)
                process.kill()
                self.assertEqual(process.wait(timeout=5), -9)
                self.assertEqual(self.process_identity(pid), identity)
                self.assertEqual(supervisor.abort_run(self.scratch, job.name), job)
                self.assert_child_removed(job, pid, identity)
                self.assertEqual(json.loads((job / "aborted.json").read_text()),
                                 {"schema": 1, "container": cid, "image": SOLID_BLOCKING})
                self.assertEqual(self.source.read_bytes(), original)
            finally:
                if process.poll() is None:
                    process.kill()
                    process.wait(timeout=5)
                for job in self.jobs():
                    for orphan in supervisor.docker("ps", "-aq", "--no-trunc", "--filter",
                                                    "label=rmarchiv.rar.run=" + job.name).splitlines():
                        supervisor.docker("rm", "--force", orphan)

    def test_solid_profile_refuses_wrong_image_before_allocating_job(self):
        self.prepare(self.solid_fixture())
        with self.bounded_disk():
            with self.assertRaises(supervisor.Refused):
                supervisor.supervise(SOLID, self.source, self.scratch)
            with self.assertRaises(supervisor.Refused):
                supervisor.supervise(PRODUCTION, self.source, self.scratch, solid_candidate=True)
            self.assertEqual(self.jobs(), [])

    def test_solid_reference_via_host_supervisor(self):
        original = self.solid_fixture()
        self.prepare(original)
        with self.bounded_disk():
            job = supervisor.supervise(SOLID, self.source, self.scratch, solid_candidate=True)
            self.assertEqual(self.jobs(), [job])
            self.assert_removed(job)
            self.assertEqual(self.source.read_bytes(), original)
            marker = json.loads((job / "accepted.json").read_text())
            self.assertEqual(marker["image"], SOLID)
            self.assertEqual(marker["receipt"]["source_sha256"], SOLID_SOURCE_SHA)
            self.assertEqual(marker["receipt"]["expanded_bytes"], 4096)
            self.assertEqual(marker["receipt"]["files"], 2)
            archive_path = job / "output" / "result" / "derived.zip"
            self.assertEqual(supervisor.hash_file(archive_path), marker["receipt"]["derived_sha256"])
            with zipfile.ZipFile(archive_path) as archive:
                self.assertEqual(archive.namelist(), ["stest1.txt", "stest2.txt"])
                for member in archive.namelist():
                    self.assertEqual(hashlib.sha256(archive.read(member)).hexdigest(), SOLID_MEMBER_SHA)
            self.assertEqual((job / "accepted.json").stat().st_mode & 0o777, 0o600)
            with self.assertRaises(supervisor.Refused):
                supervisor.abort_run(self.scratch, job.name)

    def test_corrupted_solid_never_approved(self):
        raw = self.solid_fixture()
        member = 7 + struct.unpack_from("<H", raw, 12)[0]
        offset = member + struct.unpack_from("<H", raw, member+5)[0] + 30
        original = raw[:offset] + bytes([raw[offset] ^ 255]) + raw[offset+1:]
        self.prepare(original)
        with self.bounded_disk():
            with self.assertRaises(supervisor.WorkerExit) as failure:
                supervisor.supervise(SOLID, self.source, self.scratch, solid_candidate=True)
            self.assertEqual(failure.exception.code, 1)
            self.assertEqual(len(self.jobs()), 1)
            job = self.jobs()[0]
            self.assert_removed(job)
            self.assertFalse((job / "accepted.json").exists())
            self.assertFalse((job / "output" / "result").exists())
            self.assertEqual(self.source.read_bytes(), original)

    def test_solid_candidate_bounded_scratch_refuses_large_inert_fixture(self):
        # Stored deterministic incompressible bytes, larger than the entire
        # disposable scratch filesystem. No host paths in the archive.
        data = hashlib.shake_256(b"rmarchiv synthetic solid quota").digest(34 * 1024 * 1024)
        raw = rar4([("fixture.bin", data)])
        original = raw[:7] + block4(0x73, 8, bytes(6)) + raw[20:]
        self.prepare(original)
        with self.bounded_disk():
            with self.assertRaises(supervisor.WorkerExit) as failure:
                supervisor.supervise(SOLID, self.source, self.scratch, solid_candidate=True)
            self.assertEqual(failure.exception.code, 1)
            self.assertEqual(len(self.jobs()), 1)
            job = self.jobs()[0]
            self.assert_removed(job)
            self.assertFalse((job / "accepted.json").exists())
            self.assertFalse((job / "output" / "result").exists())
            self.assertEqual(self.source.read_bytes(), original)

    def test_real_conversion(self):
        data = b"synthetic game data"
        original = rar5([("Game/fixture.txt", data)])
        self.prepare(original)
        with self.bounded_disk():
            job = supervisor.supervise(PRODUCTION, self.source, self.scratch)
            self.assertEqual(self.jobs(), [job])
            self.assert_removed(job)
            self.assertEqual(self.source.read_bytes(), original)
            marker = json.loads((job / "accepted.json").read_text())
            self.assertEqual(marker["image"], PRODUCTION)
            self.assertEqual(marker["receipt"]["source_sha256"], hashlib.sha256(original).hexdigest())
            with zipfile.ZipFile(job / "output" / "result" / "derived.zip") as archive:
                self.assertEqual(archive.namelist(), ["Game/fixture.txt"])
                self.assertEqual(archive.read("Game/fixture.txt"), data)
            self.assertEqual((job / "accepted.json").stat().st_mode & 0o777, 0o600)
            with self.assertRaises(supervisor.Refused):
                supervisor.supervise(PRODUCTION, self.source, self.scratch)
            self.assertEqual(self.jobs(), [job])
            with self.assertRaises(supervisor.Refused):
                supervisor.abort_run(self.scratch, job.name)
            self.assertTrue((job / "accepted.json").is_file())
            self.assertFalse((job / "aborted.json").exists())

    def test_explicit_recovery_after_supervisor_kill(self):
        original = b"Rar!\x1a\x07\x01\x00timeout"
        self.prepare(original)
        with self.bounded_disk():
            sentinel = supervisor.docker("create", "--name", "rar-ci-sentinel-" + uuid.uuid4().hex,
                                         "--network", "none", "--pull", "never", FAILING)
            process = None
            job = None
            cid = None
            try:
                process = subprocess.Popen([sys.executable, "-I", "-B",
                                            str(Path(supervisor.__file__).resolve()),
                                            "--image", FAILING, "--source", str(self.source),
                                            "--scratch", str(self.scratch)],
                                           stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
                until = time.monotonic() + 10
                while time.monotonic() < until:
                    jobs = self.jobs()
                    if jobs:
                        job = jobs[0]
                        if (job / "output" / "result" / "started").is_file():
                            break
                    self.assertIsNone(process.poll(), "Supervisor exited before test readiness")
                    time.sleep(0.05)
                self.assertIsNotNone(job)
                self.assertTrue((job / "output" / "result" / "started").is_file())
                record = job / "run.json"
                original_record = record.read_bytes()
                run = json.loads(original_record)
                cid = supervisor.docker("inspect", "--format", "{{.Id}}", run["container"])
                self.assertEqual(supervisor.docker("inspect", "--format", "{{.State.Status}}", cid),
                                 "running")
                # A still-active supervisor holds the exclusive scratch lock.
                with self.assertRaises(BlockingIOError):
                    supervisor.abort_run(self.scratch, job.name)
                process.kill()
                self.assertEqual(process.wait(timeout=5), -9)
                self.assertEqual(supervisor.docker("inspect", "--format", "{{.State.Status}}", cid),
                                 "running")
                # A mismatched recorded image must never remove a container.
                record.write_text(json.dumps({**run, "image": PRODUCTION}))
                with self.assertRaises(supervisor.Refused):
                    supervisor.abort_run(self.scratch, job.name)
                self.assertEqual(supervisor.docker("inspect", "--format", "{{.State.Status}}", cid),
                                 "running")
                self.assertFalse((job / "aborted.json").exists())
                record.write_bytes(original_record)
                result = supervisor.abort_run(self.scratch, job.name)
                self.assertEqual(result, job)
                self.assert_removed(job)
                self.assertFalse((job / "accepted.json").exists())
                marker = json.loads((job / "aborted.json").read_text())
                self.assertEqual(marker, {"schema": 1, "container": cid, "image": FAILING})
                self.assertEqual(self.source.read_bytes(), original)
                self.assertTrue((job / "output" / "result" / "started").is_file())
                self.assertEqual(supervisor.docker("inspect", "--format", "{{.Id}}", sentinel),
                                 sentinel)
                with self.assertRaises(supervisor.Refused):
                    supervisor.abort_run(self.scratch, job.name)
                self.assertEqual(self.jobs(), [job])
            finally:
                if process is not None and process.poll() is None:
                    process.kill()
                    process.wait(timeout=5)
                # Dedicated runner, exact synthetic job label only; do not
                # leave a test orphan if an assertion fails before recovery.
                if job is not None:
                    for orphan in supervisor.docker("ps", "-aq", "--no-trunc", "--filter",
                                                    "label=rmarchiv.rar.run=" + job.name).splitlines():
                        supervisor.docker("rm", "--force", orphan)
                supervisor.docker("rm", "--force", sentinel)

    def rejected(self, suffix, *, deadline=supervisor.DEADLINE):
        original = b"Rar!\x1a\x07\x01\x00" + suffix
        self.prepare(original)
        with self.bounded_disk():
            start = time.monotonic()
            expected = supervisor.WorkerExit if suffix in (b"quota", b"failure") else supervisor.Refused
            with self.assertRaises(expected) as failure:
                supervisor.supervise(FAILING, self.source, self.scratch, deadline=deadline)
            if suffix == b"quota":
                self.assertEqual(failure.exception.code, 73)
            elif suffix == b"failure":
                self.assertEqual(failure.exception.code, 1)
            self.assertEqual(len(self.jobs()), 1)
            job = self.jobs()[0]
            self.assert_removed(job)
            self.assertFalse((job / "accepted.json").exists())
            self.assertEqual(self.source.read_bytes(), original)
            if suffix == b"timeout":
                self.assertTrue((job / "output" / "result" / "started").is_file())
                self.assertLess(time.monotonic() - start, 25)
            if suffix == b"quota":
                written = (job / "output" / "result" / "scratch.bin").stat().st_size
                self.assertGreater(written, 0)
                self.assertLess(written, 40 * 1024 * 1024)
                # ext4 can return ENOSPC before f_bavail reaches zero due to
                # reserved blocks/metadata and allocation granularity. The
                # dedicated exit code proves the actual kernel write error.
                self.assertLess(os.statvfs(self.scratch).f_bavail * os.statvfs(self.scratch).f_frsize,
                                1024 * 1024)

    def test_persistent_scratch_exhaustion_never_approved(self):
        self.rejected(b"quota")

    def test_external_deadline_kills_running_container(self):
        self.rejected(b"timeout", deadline=4)

    def test_nonzero_exit_never_approved(self):
        self.rejected(b"failure")

    def test_zero_exit_with_invalid_receipt_never_approved(self):
        self.rejected(b"invalid")

    def test_zero_exit_with_symlink_never_approved(self):
        self.rejected(b"symlink")

    def test_rejects_unbounded_directory_and_image_tag(self):
        self.prepare(rar5([("fixture.txt", b"fixture")]))
        with self.assertRaises(supervisor.Refused):
            supervisor.supervise(PRODUCTION, self.source, self.scratch)
        with self.assertRaises(supervisor.Refused):
            supervisor.supervise("latest", self.source, self.scratch)
        self.assertEqual(self.jobs(), [])

    def test_rejects_non_private_input_and_symlink(self):
        self.prepare(rar5([("fixture.txt", b"fixture")]))
        self.source.chmod(0o644)
        with self.assertRaises(supervisor.Refused):
            supervisor.supervise(PRODUCTION, self.source, self.scratch)
        self.source.chmod(0o444)
        link = self.source.parent / "link.rar"
        link.symlink_to(self.source)
        with self.assertRaises(supervisor.Refused):
            supervisor.supervise(PRODUCTION, link, self.scratch)
        self.assertEqual(self.jobs(), [])


if __name__ == "__main__":
    unittest.main()
