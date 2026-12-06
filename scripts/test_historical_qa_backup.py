import copy
import datetime as dt
import hashlib
import json
import os
from pathlib import Path
import tempfile
import unittest

from verify_historical_qa_backup import EvidenceError, REQUIRED_TABLES, verify

NOW = dt.datetime(2026, 12, 7, 0, 0, tzinfo=dt.timezone.utc)
SOURCE = "1" * 64
RESTORE = "2" * 64
REVISION = "3" * 40


def sha(path):
    return hashlib.sha256(path.read_bytes()).hexdigest()


def stamp(minutes):
    return (NOW - dt.timedelta(minutes=minutes)).strftime("%Y-%m-%dT%H:%M:%SZ")


class BackupEvidenceTest(unittest.TestCase):
    def setUp(self):
        self.temp = tempfile.TemporaryDirectory()
        self.addCleanup(self.temp.cleanup)
        self.directory = Path(self.temp.name)
        self.owner = 42
        self.source = {
            "version": 1, "mode": "historical-backup-inventory", "captured_at": stamp(10),
            "database": "rmarchiv_test", "server_fingerprint": SOURCE, "server_version": "10.11-MariaDB",
            "owner": self.owner,
            "preview": {"digest": "a" * 64, "preserved_digest": "b" * 64,
                        "changes": {"games": 2, "developers": 2}, "counts": {"games": 2, "developers": 2}},
            "tables": {name: {"schema_sha256": "c" * 64, "checksum": "123", "rows": 2}
                       for name in REQUIRED_TABLES},
            "media": {key: {"bytes": 12, "sha256": "d" * 64}
                      for key in ["file:5116", "file:5117", "file:5118", "file:5120", "screenshot:18673", "screenshot:18674"]}
                      | {"file:5119": None},
        }
        self.restore = copy.deepcopy(self.source)
        self.restore.update(server_fingerprint=RESTORE, captured_at=stamp(6))
        self.current = copy.deepcopy(self.source)
        self.current["captured_at"] = stamp(1)
        self.receipt = {
            "version": 1, "scope": "historical-qa-dev", "revision": REVISION,
            "restore_input_sha256": "", "dump_exit": 0, "restore_exit": 0,
            "writers_quiesced": True, "restore_isolated": True,
            "source_identity_verified": True, "restore_identity_verified": True,
            "dump_completed_at": stamp(9), "restore_completed_at": stamp(7), "created_at": stamp(5),
            "expected_tables": sorted(REQUIRED_TABLES), "sql_objects": {"views": 0, "routines": 0, "triggers": 0, "events": 0},
        }
        self.write_bytes("backup.sql", b"-- isolated synthetic complete SQL artifact\n")
        self.seal()

    def write_bytes(self, name, data):
        file = self.directory / name
        file.write_bytes(data)
        file.chmod(0o600)

    def write_json(self, name, obj):
        self.write_bytes(name, json.dumps(obj, sort_keys=True).encode())

    def seal(self):
        self.write_json("source.json", self.source)
        self.write_json("restore.json", self.restore)
        self.write_json("current.json", self.current)
        self.receipt.update(source_sha256=sha(self.directory / "source.json"),
                            restore_sha256=sha(self.directory / "restore.json"),
                            dump_sha256=sha(self.directory / "backup.sql"),
                            dump_bytes=(self.directory / "backup.sql").stat().st_size)
        self.receipt["restore_input_sha256"] = self.receipt["dump_sha256"]
        self.write_json("receipt.json", self.receipt)
        self.pin = sha(self.directory / "receipt.json")

    def verify(self, **overrides):
        args = dict(directory=str(self.directory), expected_source=SOURCE, expected_database="rmarchiv_test",
                    expected_owner=self.owner, expected_revision=REVISION, receipt_sha256=self.pin, now=NOW)
        args.update(overrides)
        return verify(**args)

    def test_valid_evidence_never_authorizes_transfer(self):
        result = self.verify()
        self.assertEqual(len(REQUIRED_TABLES), result["tables"])
        self.assertIs(result["transfer_authorized"], False)
        self.assertEqual("a" * 64, result["preview_digest"])

    def test_independent_receipt_and_source_binding(self):
        with self.assertRaises(EvidenceError):
            self.verify(receipt_sha256="0" * 64)
        with self.assertRaises(EvidenceError):
            self.verify(expected_source=RESTORE)
        with self.assertRaises(EvidenceError):
            self.verify(expected_database="other")
        with self.assertRaises(EvidenceError):
            self.verify(expected_revision="4" * 40)
        with self.assertRaises(EvidenceError):
            self.verify(expected_owner=43)

    def test_tampered_dump_and_inventory(self):
        self.write_bytes("backup.sql", b"changed")
        with self.assertRaisesRegex(EvidenceError, "SQL artifact"):
            self.verify()
        self.write_bytes("backup.sql", b"-- isolated synthetic complete SQL artifact\n")
        self.source["tables"]["games"]["rows"] += 1
        self.write_json("source.json", self.source)
        with self.assertRaisesRegex(EvidenceError, "inventory hash"):
            self.verify()

    def test_restore_cannot_be_same_server(self):
        self.restore["server_fingerprint"] = SOURCE
        self.seal()
        with self.assertRaisesRegex(EvidenceError, "different instance"):
            self.verify()

    def test_reject_partial_failed_or_unquiesced_backup(self):
        for key, value in (("dump_exit", 1), ("restore_exit", 1), ("writers_quiesced", False),
                           ("restore_isolated", False), ("source_identity_verified", False),
                           ("restore_identity_verified", False)):
            with self.subTest(key=key):
                previous = self.receipt[key]
                self.receipt[key] = value
                self.seal()
                with self.assertRaisesRegex(EvidenceError, "attestation"):
                    self.verify()
                self.receipt[key] = previous

    def test_privileged_table_and_object_inventory_required(self):
        self.receipt["expected_tables"].append("unseen_table")
        self.receipt["expected_tables"].sort()
        self.seal()
        with self.assertRaisesRegex(EvidenceError, "privileged inventory"):
            self.verify()
        self.receipt["expected_tables"] = sorted(REQUIRED_TABLES)
        self.receipt["sql_objects"]["routines"] = 1
        self.seal()
        with self.assertRaisesRegex(EvidenceError, "SQL object inventory"):
            self.verify()

    def test_stale_future_or_out_of_order_evidence(self):
        with self.assertRaisesRegex(EvidenceError, "stale"):
            self.verify(now=NOW + dt.timedelta(minutes=6))
        self.source["captured_at"] = stamp(61)
        self.seal()
        with self.assertRaisesRegex(EvidenceError, "stale"):
            self.verify()
        self.source["captured_at"] = stamp(10)
        self.current["captured_at"] = stamp(-1)
        self.seal()
        with self.assertRaisesRegex(EvidenceError, "timestamps"):
            self.verify()
        self.current["captured_at"] = stamp(1)
        self.receipt["restore_completed_at"] = stamp(11)
        self.seal()
        with self.assertRaisesRegex(EvidenceError, "timestamps"):
            self.verify()

    def test_current_or_restored_table_preview_and_media_drift(self):
        baseline = copy.deepcopy(self.current)
        for key in ("tables", "preview", "media"):
            for target in ("current", "restore"):
                with self.subTest(key=key, target=target):
                    candidate = copy.deepcopy(baseline)
                    candidate["server_fingerprint"] = RESTORE if target == "restore" else SOURCE
                    candidate["captured_at"] = stamp(6) if target == "restore" else stamp(1)
                    if key == "tables":
                        candidate[key]["games"]["checksum"] = "999"
                    elif key == "preview":
                        candidate[key]["digest"] = "e" * 64
                    else:
                        candidate[key]["file:5117"]["sha256"] = "e" * 64
                    self.current = copy.deepcopy(baseline)
                    self.restore = copy.deepcopy(baseline)
                    self.restore.update(server_fingerprint=RESTORE, captured_at=stamp(6))
                    setattr(self, target, candidate)
                    self.seal()
                    with self.assertRaises(EvidenceError):
                        self.verify()

    def test_missing_required_table_or_missing_media(self):
        for key in ("tables", "media"):
            with self.subTest(key=key):
                original = self.current[key]
                self.current[key] = {}
                self.seal()
                with self.assertRaises(EvidenceError):
                    self.verify()
                self.current[key] = original

    def test_symlink_hardlink_and_public_permissions_rejected(self):
        current = self.directory / "current.json"
        current.chmod(0o644)
        with self.assertRaises(EvidenceError):
            self.verify()
        current.chmod(0o600)
        link = self.directory / "hardlink"
        os.link(current, link)
        with self.assertRaises(EvidenceError):
            self.verify()
        link.unlink()
        current.unlink()
        current.symlink_to(self.directory / "source.json")
        with self.assertRaises((EvidenceError, OSError)):
            self.verify()

    def test_duplicate_json_field_rejected(self):
        raw = (self.directory / "current.json").read_bytes()
        self.write_bytes("current.json", raw[:-1] + b', "owner": 42}')
        with self.assertRaisesRegex(EvidenceError, "Duplicate"):
            self.verify()


if __name__ == "__main__":
    unittest.main()
