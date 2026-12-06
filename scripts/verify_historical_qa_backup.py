#!/usr/bin/env python3
"""Offline verification of operator-controlled DEV backup evidence. Never applies a transfer."""
import argparse
import datetime as dt
import hashlib
import json
import os
import re
import stat
import sys
from pathlib import Path

SHA = re.compile(r"[a-f0-9]{64}\Z")
REVISION = re.compile(r"[a-f0-9]{40}\Z")
IDENTIFIER = re.compile(r"[A-Za-z0-9_]{1,64}\Z")
REQUIRED_TABLES = {
    "migrations", "games", "developer", "games_files", "screenshots",
    "internal_qa_audit", "internal_qa_developer_audit", "qa_duplicate_fixture_events",
}
FILES = ("receipt.json", "source.json", "restore.json", "current.json", "backup.sql")
MAX_EVIDENCE_BYTES = 2 * 1024 * 1024


class EvidenceError(Exception):
    pass


def require(condition, message):
    if not condition:
        raise EvidenceError(message)


def digest(value):
    return isinstance(value, str) and SHA.fullmatch(value) is not None


def strict_pairs(pairs):
    result = {}
    for key, value in pairs:
        require(key not in result, "Duplicate JSON field.")
        result[key] = value
    return result


def timestamp(value):
    require(isinstance(value, str) and re.fullmatch(r"\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z", value),
            "Invalid UTC evidence timestamp.")
    try:
        return dt.datetime.strptime(value, "%Y-%m-%dT%H:%M:%SZ").replace(tzinfo=dt.timezone.utc)
    except ValueError:
        raise EvidenceError("Invalid UTC evidence timestamp.") from None


def signature(st):
    return st.st_dev, st.st_ino, st.st_size, st.st_mtime_ns, st.st_ctime_ns


class PrivateEvidence:
    def __init__(self, path):
        path = Path(path)
        require(path.is_absolute() and path.resolve(strict=True) == path, "Evidence directory must be canonical and absolute.")
        require(not path.is_relative_to(Path(__file__).resolve().parent.parent), "Keep backup evidence outside the repository.")
        self.fd = os.open(path, os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW)
        self.signatures = {}
        try:
            st = os.fstat(self.fd)
            require(st.st_uid == os.geteuid() and stat.S_IMODE(st.st_mode) == 0o700,
                    "Evidence directory must be owned by the operator and mode 0700.")
        except Exception:
            os.close(self.fd)
            raise

    def close(self):
        os.close(self.fd)

    def read(self, name, json_file=True):
        require(name in FILES, "Unknown evidence artifact.")
        fd = os.open(name, os.O_RDONLY | os.O_NOFOLLOW | os.O_NONBLOCK, dir_fd=self.fd)
        with os.fdopen(fd, "rb") as stream:
            before = os.fstat(stream.fileno())
            require(stat.S_ISREG(before.st_mode) and before.st_nlink == 1
                    and before.st_uid == os.geteuid() and stat.S_IMODE(before.st_mode) == 0o600
                    and before.st_size > 0, "Evidence artifact must be a nonempty private regular file.")
            if json_file:
                require(before.st_size <= MAX_EVIDENCE_BYTES, "Evidence metadata exceeds the size bound.")
            sha = hashlib.sha256()
            contents = []
            size = 0
            for chunk in iter(lambda: stream.read(1024 * 1024), b""):
                size += len(chunk)
                require(size <= before.st_size, "Evidence artifact changed while reading.")
                sha.update(chunk)
                if json_file:
                    contents.append(chunk)
            require(size == before.st_size and signature(before) == signature(os.fstat(stream.fileno())),
                    "Evidence artifact changed while reading.")
            self.signatures[name] = signature(before)
            if not json_file:
                return sha.hexdigest(), size
            try:
                obj = json.loads(b"".join(contents), object_pairs_hook=strict_pairs,
                                 parse_constant=lambda _: (_ for _ in ()).throw(EvidenceError("Invalid JSON constant.")))
            except (ValueError, UnicodeError, RecursionError):
                raise EvidenceError("Invalid evidence JSON.") from None
            require(isinstance(obj, dict), "Evidence JSON must be an object.")
            return obj, sha.hexdigest()

    def unchanged(self):
        for name, old in self.signatures.items():
            require(old == signature(os.stat(name, dir_fd=self.fd, follow_symlinks=False)),
                    "Evidence artifact was replaced or changed.")


def validate_inventory(data, database, owner):
    require(set(data) == {"version", "mode", "captured_at", "database", "server_fingerprint",
                          "server_version", "owner", "preview", "tables", "media"},
            "Unknown or incomplete backup inventory.")
    require(type(data["version"]) is int and data["version"] == 1
            and data["mode"] == "historical-backup-inventory"
            and data["database"] == database and type(data["owner"]) is int and data["owner"] == owner
            and digest(data["server_fingerprint"]) and isinstance(data["server_version"], str)
            and "mariadb" in data["server_version"].lower(), "Inventory identity differs.")
    preview = data["preview"]
    require(isinstance(preview, dict) and set(preview) == {"digest", "preserved_digest", "changes", "counts"}
            and digest(preview["digest"]) and digest(preview["preserved_digest"])
            and preview["changes"] == {"games": 2, "developers": 2}
            and isinstance(preview["counts"], dict) and preview["counts"].get("games") == 2
            and preview["counts"].get("developers") == 2
            and all(type(n) is int and n >= 0 for n in preview["counts"].values()),
            "Historical preview is not the exact unclassified baseline.")
    tables = data["tables"]
    require(isinstance(tables, dict) and REQUIRED_TABLES <= tables.keys(), "Required application tables are missing.")
    for name, entry in tables.items():
        require(IDENTIFIER.fullmatch(name) and isinstance(entry, dict)
                and set(entry) == {"schema_sha256", "checksum", "rows"} and digest(entry["schema_sha256"])
                and isinstance(entry["checksum"], str) and re.fullmatch(r"[0-9]{1,20}", entry["checksum"])
                and type(entry["rows"]) is int and entry["rows"] >= 0, "Invalid application table evidence.")
    media = data["media"]
    expected_media = {*(f"file:{n}" for n in range(5116, 5121)), "screenshot:18673", "screenshot:18674"}
    require(isinstance(media, dict) and set(media) == expected_media and media["file:5119"] is None,
            "Incomplete historical media inventory or changed missing original.")
    for key in expected_media - {"file:5119"}:
        entry = media[key]
        require(isinstance(entry, dict) and set(entry) == {"bytes", "sha256"}
                and type(entry["bytes"]) is int and 0 < entry["bytes"] <= 2147483648
                and digest(entry["sha256"]), "Invalid historical original evidence.")
    return timestamp(data["captured_at"])


def verify(directory, expected_source, expected_database, expected_owner, expected_revision,
           receipt_sha256, *, now=None):
    require(digest(expected_source) and IDENTIFIER.fullmatch(expected_database)
            and type(expected_owner) is int and expected_owner > 0
            and REVISION.fullmatch(expected_revision) and digest(receipt_sha256),
            "Independent expected target, owner, revision and receipt hash are required.")
    test_clock = now
    now = now or dt.datetime.now(dt.timezone.utc)
    evidence = PrivateEvidence(directory)
    try:
        receipt, actual_receipt = evidence.read("receipt.json")
        require(actual_receipt == receipt_sha256, "Receipt does not match the independently retained SHA-256.")
        require(set(receipt) == {"version", "scope", "revision", "source_sha256", "restore_sha256",
                                "dump_sha256", "dump_bytes", "restore_input_sha256", "dump_exit",
                                "restore_exit", "writers_quiesced", "restore_isolated",
                                "source_identity_verified", "restore_identity_verified",
                                "dump_completed_at", "restore_completed_at", "created_at",
                                "expected_tables", "sql_objects"},
                "Unknown or incomplete backup receipt.")
        require(type(receipt["version"]) is int and receipt["version"] == 1
                and receipt["scope"] == "historical-qa-dev"
                and receipt["revision"] == expected_revision
                and type(receipt["dump_exit"]) is int and receipt["dump_exit"] == 0
                and type(receipt["restore_exit"]) is int and receipt["restore_exit"] == 0
                and all(receipt[key] is True for key in ("writers_quiesced", "restore_isolated",
                                                        "source_identity_verified", "restore_identity_verified"))
                and type(receipt["dump_bytes"]) is int and receipt["dump_bytes"] > 0
                and digest(receipt["dump_sha256"]) and receipt["restore_input_sha256"] == receipt["dump_sha256"],
                "Incomplete or unsuccessful backup/restore attestation.")
        source, source_hash = evidence.read("source.json")
        restore, restore_hash = evidence.read("restore.json")
        current, _ = evidence.read("current.json")
        require(source_hash == receipt["source_sha256"] and restore_hash == receipt["restore_sha256"],
                "Source or restored inventory hash differs.")
        require(isinstance(receipt["expected_tables"], list)
                and all(isinstance(name, str) and IDENTIFIER.fullmatch(name) for name in receipt["expected_tables"])
                and receipt["expected_tables"] == sorted(set(receipt["expected_tables"]))
                and receipt["sql_objects"] == {"views": 0, "routines": 0, "triggers": 0, "events": 0},
                "Unsupported or incomplete privileged SQL object inventory.")
        source_time = validate_inventory(source, expected_database, expected_owner)
        require(receipt["expected_tables"] == sorted(source["tables"]),
                "Application tables differ from the independently enumerated privileged inventory.")
        restore_time = validate_inventory(restore, expected_database, expected_owner)
        current_time = validate_inventory(current, expected_database, expected_owner)
        require(source["server_fingerprint"] == current["server_fingerprint"] == expected_source
                and restore["server_fingerprint"] != expected_source,
                "Restore must be a different instance and current inventory must identify the approved source.")
        require(source["server_version"] == restore["server_version"] == current["server_version"],
                "MariaDB version differs between source, restore and current inventory.")
        for candidate in (restore, current):
            require(source["preview"] == candidate["preview"], "Historical inventory changed or restore differs.")
            require(source["tables"] == candidate["tables"], "Application table inventory differs.")
            require(source["media"] == candidate["media"], "Historical original bytes differ.")
        require(source_time <= timestamp(receipt["dump_completed_at"])
                <= timestamp(receipt["restore_completed_at"]) <= restore_time
                <= timestamp(receipt["created_at"]) <= current_time <= now,
                "Backup, restore and current evidence timestamps are inconsistent.")
        require(now - source_time <= dt.timedelta(hours=1) and now - current_time <= dt.timedelta(minutes=5),
                "Backup or current source evidence is stale.")
        actual_dump, actual_size = evidence.read("backup.sql", json_file=False)
        require(actual_dump == receipt["dump_sha256"] and actual_size == receipt["dump_bytes"],
                "SQL artifact size or SHA-256 differs.")
        evidence.unchanged()
        # A long hash operation must not extend evidence validity. The injectable
        # clock is only used by deterministic tests, never a CLI argument.
        finished = test_clock or dt.datetime.now(dt.timezone.utc)
        require(finished - source_time <= dt.timedelta(hours=1) and finished - current_time <= dt.timedelta(minutes=5),
                "Backup or current source evidence expired during verification.")
        return {"result": "backup-evidence-matches", "tables": len(source["tables"]),
                "preview_digest": source["preview"]["digest"], "transfer_authorized": False}
    finally:
        evidence.close()


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("directory")
    parser.add_argument("--expected-source", required=True)
    parser.add_argument("--expected-database", required=True)
    parser.add_argument("--expected-owner", type=int, required=True)
    parser.add_argument("--expected-revision", required=True)
    parser.add_argument("--receipt-sha256", required=True)
    args = parser.parse_args()
    try:
        result = verify(args.directory, args.expected_source, args.expected_database,
                        args.expected_owner, args.expected_revision, args.receipt_sha256)
    except EvidenceError as exc:
        print("Backup evidence rejected: " + str(exc), file=sys.stderr)
        return 1
    except (OSError, ValueError, TypeError, RecursionError):
        print("Backup evidence rejected: unreadable or invalid artifact.", file=sys.stderr)
        return 1
    print(json.dumps(result, sort_keys=True))
    return 0


if __name__ == "__main__":
    sys.exit(main())
