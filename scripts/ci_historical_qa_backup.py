#!/usr/bin/env python3
"""Real SQL dump and fresh independent restore, exclusively in historical-qa CI."""
import datetime as dt
import hashlib
import json
import os
from pathlib import Path
import re
import subprocess
import sys
import tempfile

from verify_historical_qa_backup import verify

ROOT = Path(__file__).resolve().parent.parent


def require(condition, message):
    if not condition:
        raise RuntimeError(message)


def utc():
    return dt.datetime.now(dt.timezone.utc).strftime("%Y-%m-%dT%H:%M:%SZ")


def output(command, env=None):
    return subprocess.check_output(command, cwd=ROOT, env=env, text=True).strip()


def sha(path):
    with path.open("rb") as stream:
        return hashlib.file_digest(stream, "sha256").hexdigest()


def write(path, value):
    with path.open("x", encoding="utf-8") as stream:
        json.dump(value, stream, sort_keys=True)
        stream.write("\n")


def main():
    env = os.environ.copy()
    for key, value in {
        "GITHUB_ACTIONS": "true", "RMARCHIV_TEST_ISOLATED": "1", "APP_ENV": "testing",
        "DB_HOST": "127.0.0.1", "DB_TEST_HOST": "127.0.0.1",
        "DB_DATABASE": "rmarchiv_test", "DB_USERNAME": "rmarchiv_test",
        "DB_TEST_DATABASE": "rmarchiv_test", "DB_TEST_USERNAME": "rmarchiv_test",
        "CI_HISTORICAL_ROOT_PASSWORD": "historical-root-test-only",
        "APP_URL": "https://dev.rmarchiv.de:8443",
    }.items():
        require(env.get(key) == value, "Unsafe historical backup CI environment.")
    require(env.get("DB_PORT", "3306") == "3306" and env.get("RUNNER_TEMP"), "Unsafe CI source.")
    source = env.get("CI_HISTORICAL_SOURCE_ID", "")
    restore = env.get("CI_HISTORICAL_RESTORE_ID", "")
    revision = env.get("GITHUB_SHA", "")
    require(source != restore and all(re.fullmatch(r"[a-f0-9]{64}", name) for name in (source, restore))
            and re.fullmatch(r"[a-f0-9]{40}", revision), "Expected distinct isolated CI database services.")
    for container in (source, restore):
        require(output(["docker", "inspect", "--format", "{{.Config.Image}}", container]) == "mariadb:10.11",
                "Unexpected CI image.")
        settings = json.loads(output(["docker", "inspect", "--format", "{{json .Config.Env}}", container]))
        require("MARIADB_DATABASE=rmarchiv_test" in settings and "MARIADB_USER=rmarchiv_test" in settings,
                "Unexpected CI database identity.")
    fixture_path = Path(env["RUNNER_TEMP"]) / "rm-historical-qa.json"
    owner = json.loads(fixture_path.read_text())["ownerId"]
    require(type(owner) is int and owner > 0, "Invalid isolated fixture owner.")
    root_env = {**env, "MYSQL_PWD": env["CI_HISTORICAL_ROOT_PASSWORD"]}

    def sql(container, query):
        return output(["docker", "exec", "-e", "MYSQL_PWD", container, "mariadb", "-uroot",
                       "--batch", "--skip-column-names", "rmarchiv_test", "-e", query], root_env)

    def fingerprint(container):
        return sql(container, "SELECT LOWER(SHA2(CONCAT_WS(':', @@hostname, @@port, @@server_id),256))")

    source_id, restore_id = fingerprint(source), fingerprint(restore)
    require(source_id != restore_id, "Expected distinct source and restore server fingerprints.")
    require(sql(restore, "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'rmarchiv_test'") == "0",
            "Restore target is not empty.")
    def objects(container):
        return {
            "views": int(sql(container, "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='rmarchiv_test' AND TABLE_TYPE<>'BASE TABLE'")),
            "routines": int(sql(container, "SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA='rmarchiv_test'")),
            "triggers": int(sql(container, "SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA='rmarchiv_test'")),
            "events": int(sql(container, "SELECT COUNT(*) FROM information_schema.EVENTS WHERE EVENT_SCHEMA='rmarchiv_test'")),
        }
    expected_tables = sorted(sql(source, "SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA='rmarchiv_test' AND TABLE_TYPE='BASE TABLE'").splitlines())
    sql_objects = objects(source)
    require(expected_tables and all(count == 0 for count in sql_objects.values()), "Unexpected privileged SQL objects.")
    # Exercise rollback after all four mutations and the actual full table
    # inventory, before sealing the fresh backup. Audit auto-increment gaps
    # after the deliberate rollback are included in the subsequently captured baseline.
    subprocess.run(["php", "scripts/ci-historical-qa.php", "rollback-rehearsal", source_id],
                   cwd=ROOT, env=env, check=True)

    def capture(path, port, identity):
        with path.open("xb") as stream:
            subprocess.run(["php", "scripts/ci-historical-qa.php", "backup-inventory", identity],
                           cwd=ROOT, env={**env, "DB_PORT": str(port)}, stdout=stream, check=True)

    old_mask = os.umask(0o077)
    try:
        with tempfile.TemporaryDirectory(prefix="rm-historical-backup-", dir=env["RUNNER_TEMP"]) as folder:
            directory = Path(folder)
            dump = directory / "backup.sql"
            capture(directory / "source.json", 3306, source_id)
            with dump.open("xb") as stream:
                subprocess.run(["docker", "exec", "-e", "MYSQL_PWD", source, "mariadb-dump", "-uroot",
                                "--single-transaction", "--skip-lock-tables", "--hex-blob", "--no-tablespaces",
                                "--routines", "--events", "--triggers", "rmarchiv_test"],
                               env=root_env, stdout=stream, check=True)
            dumped_at = utc()
            original_hash = sha(dump)
            require(dump.stat().st_size > 0, "Empty SQL dump.")
            with dump.open("rb") as stream:
                subprocess.run(["docker", "exec", "-i", "-e", "MYSQL_PWD", restore, "mariadb", "-uroot",
                                "rmarchiv_test"], env=root_env, stdin=stream, check=True)
            restored_at = utc()
            require(sha(dump) == original_hash, "Restore input changed.")
            capture(directory / "restore.json", 3307, restore_id)
            require(expected_tables == sorted(sql(restore, "SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA='rmarchiv_test' AND TABLE_TYPE='BASE TABLE'").splitlines())
                    and objects(restore) == sql_objects, "Privileged restored object inventory differs.")
            receipt = {
                "version": 1, "scope": "historical-qa-dev", "revision": revision,
                "source_sha256": sha(directory / "source.json"), "restore_sha256": sha(directory / "restore.json"),
                "dump_sha256": original_hash, "dump_bytes": dump.stat().st_size,
                "restore_input_sha256": original_hash, "dump_exit": 0, "restore_exit": 0,
                "writers_quiesced": True, "restore_isolated": True,
                "source_identity_verified": True, "restore_identity_verified": True,
                "dump_completed_at": dumped_at, "restore_completed_at": restored_at, "created_at": utc(),
                "expected_tables": expected_tables, "sql_objects": sql_objects,
            }
            write(directory / "receipt.json", receipt)
            receipt_hash = sha(directory / "receipt.json")
            capture(directory / "current.json", 3306, source_id)
            result = verify(folder, source_id, "rmarchiv_test", owner, revision, receipt_hash)
            require(result["transfer_authorized"] is False, "Verifier must not authorize transfer.")
            artisan = ["php", "artisan", "qa:verify-historical-backup", folder,
                       "--expected-source", source_id, "--expected-database", "rmarchiv_test",
                       "--expected-owner", str(owner), "--expected-revision", revision,
                       "--receipt-sha256", receipt_hash]
            require(json.loads(output(artisan, env)) == result, "Artisan and Python reference results differ.")
            print("Historical Artisan backup evidence parity PASS.")
            print("Historical backup evidence PASS: actual dump restored into separate empty MariaDB, "
                  + str(result["tables"]) + " table counts/schema/checksums, exact preview and seven media entries match.")
            # Real artifact rejection, not merely a fabricated unit-test receipt.
            with dump.open("ab") as stream:
                stream.write(b"\n-- changed synthetic artifact\n")
            from verify_historical_qa_backup import EvidenceError
            try:
                verify(folder, source_id, "rmarchiv_test", owner, revision, receipt_hash)
            except EvidenceError as exc:
                require("SQL artifact" in str(exc), "Unexpected negative proof.")
            else:
                raise RuntimeError("Changed SQL dump was accepted.")
            rejected = subprocess.run(artisan, cwd=ROOT, env=env, text=True, capture_output=True)
            require(rejected.returncode == 1 and "SQL artifact" in rejected.stdout + rejected.stderr,
                    "Artisan accepted changed SQL artifact or rejected for the wrong reason.")
            print("Historical backup tamper rejection PASS (Artisan and Python reference).")
            with dump.open("r+b") as stream:
                stream.truncate(receipt["dump_bytes"])
            require(sha(dump) == original_hash, "Synthetic artifact restoration failed.")
            require(json.loads(output(artisan, env)) == result, "Restored backup artifact failed verification.")
            subprocess.run(["php", "scripts/ci-historical-qa.php", "apply", folder, source_id, revision, receipt_hash],
                           cwd=ROOT, env=env, check=True)
    finally:
        os.umask(old_mask)


if __name__ == "__main__":
    main()
