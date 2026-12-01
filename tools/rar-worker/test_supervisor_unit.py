"""Offline tests of the host-side receipt and marker rules (no Docker socket)."""
import json
import os
from pathlib import Path
import tempfile
import unittest

import supervisor


class SupervisorReceiptTest(unittest.TestCase):
    def setUp(self):
        if os.getuid() != 65534:
            raise RuntimeError("Run as worker UID 65534 inside isolated test container")
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.root = Path(self.temp.name)
        self.source = self.root / "source.rar"
        self.source.write_bytes(b"Rar!\x1a\x07\x01\x00fixture")
        self.identity = (self.source, supervisor.fingerprint(self.source.stat()),
                         supervisor.hash_file(self.source), "rar5")
        self.output = self.root / "output"
        self.output.mkdir()
        self.result = self.output / "result"
        self.result.mkdir(mode=0o700)
        self.archive = self.result / "derived.zip"
        self.archive.write_bytes(b"synthetic bytes, not a ZIP approval")
        self.archive.chmod(0o440)
        self.receipt = self.result / "receipt.json"
        self.expected = {"schema": 1, "source_format": "rar5",
                         "source_sha256": self.identity[2],
                         "source_bytes": self.source.stat().st_size,
                         "derived_sha256": supervisor.hash_file(self.archive),
                         "derived_bytes": self.archive.stat().st_size,
                         "files": 1, "expanded_bytes": 4}
        self.write_receipt(self.expected)

    def write_receipt(self, value):
        if self.receipt.exists():
            self.receipt.unlink()
        self.receipt.write_text(json.dumps(value))
        self.receipt.chmod(0o440)

    def test_exact_receipt(self):
        self.assertEqual(supervisor.validate_result(self.output, self.identity), self.expected)

    def test_mismatch_refused(self):
        for key, value in [("schema", True), ("source_sha256", "0" * 64),
                           ("derived_sha256", "0" * 64), ("files", 20001),
                           ("expanded_bytes", 2**31), ("source_format", "rar"),
                           ("derived_bytes", 1), ("source_bytes", 1)]:
            with self.subTest(key=key):
                self.write_receipt({**self.expected, key: value})
                with self.assertRaises(supervisor.Refused):
                    supervisor.validate_result(self.output, self.identity)

    def test_modified_source_refused(self):
        self.source.write_bytes(b"changed")
        with self.assertRaises(supervisor.Refused):
            supervisor.validate_result(self.output, self.identity)

    def test_symlink_and_hardlink_refused(self):
        self.archive.unlink()
        self.archive.symlink_to(self.source)
        with self.assertRaises(supervisor.Refused):
            supervisor.validate_result(self.output, self.identity)
        self.archive.unlink()
        self.source.chmod(0o440)
        os.link(self.source, self.archive)
        # Rebuild identity so rejection is from link metadata, not changed source.
        self.identity = (self.source, supervisor.fingerprint(self.source.stat()),
                         supervisor.hash_file(self.source), "rar5")
        with self.assertRaises(supervisor.Refused):
            supervisor.validate_result(self.output, self.identity)

    def test_extra_output_and_oversized_receipt_refused(self):
        extra = self.output / "unexpected"
        extra.write_text("fixture")
        with self.assertRaises(supervisor.Refused):
            supervisor.validate_result(self.output, self.identity)
        extra.unlink()
        self.receipt.unlink()
        self.receipt.write_bytes(b" " * 4097)
        self.receipt.chmod(0o440)
        with self.assertRaises(supervisor.Refused):
            supervisor.validate_result(self.output, self.identity)

    def test_duplicate_receipt_keys_refused(self):
        self.receipt.unlink()
        self.receipt.write_text('{"schema": 0, ' + json.dumps(self.expected)[1:])
        self.receipt.chmod(0o440)
        with self.assertRaises(supervisor.Refused):
            supervisor.validate_result(self.output, self.identity)

    def test_marker_atomic_no_overwrite(self):
        marker = self.root / "accepted.json"
        supervisor.write_marker(marker, {"candidate": 1})
        self.assertEqual(marker.stat().st_mode & 0o777, 0o600)
        self.assertEqual(json.loads(marker.read_text()), {"candidate": 1})
        with self.assertRaises(FileExistsError):
            supervisor.write_marker(marker, {"candidate": 2})
        self.assertEqual(json.loads(marker.read_text()), {"candidate": 1})

    def test_mountinfo_escaping(self):
        self.assertEqual(supervisor.unescape_mount(r"/test\040space"), "/test space")


if __name__ == "__main__":
    unittest.main()
