#!/usr/bin/env python3
"""#615: disposable MariaDB physical upgrade and logical rollback rehearsal.

No connection options or existing container/volume names are accepted.
Every database starts with a new UUID-named Docker volume, no network,
no ports, no host mounts and a local-only disposable root account.
"""
import os
import subprocess
import time
import uuid

OLD = "mariadb:11.2.2@sha256:c5077bb44d13a3f34dadb5a15861149e29b3251d1e24036d2dad9611dc9d940b"
NEW = "mariadb:13.0.2@sha256:54f493ea0d60b621a5bff84e5b20100f8b86b6efa6b79158e04756c5194a5e4d"
PREFIX = "rmarchiv-ci-615-" + uuid.uuid4().hex
DB = "rmarchiv_upgrade_fixture"
containers = set()
volumes = set()


def docker(*args, data=None, check=True, timeout=120):
    result = subprocess.run(
        ["docker", *args], input=data, capture_output=True, timeout=timeout,
        env={**os.environ, "LC_ALL": "C"},
    )
    if check and result.returncode:
        # Never print dump contents or environment.
        raise RuntimeError(f"Docker {args[0]} failed: {result.stderr.decode(errors='replace')[:1000]}")
    return result


def volume(suffix):
    name = PREFIX + "-" + suffix
    docker("volume", "create", "--label", "rmarchiv.test=615", name)
    volumes.add(name)
    return name


def sql(name, statement, check=True):
    return docker("exec", "-i", name, "mariadb", "--no-defaults",
                  "--protocol=socket", "-uroot", "--batch", "--skip-column-names",
                  data=statement.encode(), check=check)


def start(suffix, image, storage):
    name = PREFIX + "-" + suffix
    docker("run", "-d", "--name", name, "--label", "rmarchiv.test=615",
           "--network", "none", "-e", "MARIADB_ALLOW_EMPTY_ROOT_PASSWORD=1",
           "--mount", f"type=volume,source={storage},target=/var/lib/mysql",
           image, "--skip-networking", "--event-scheduler=OFF")
    containers.add(name)
    deadline = time.monotonic() + 120
    while time.monotonic() < deadline:
        pid = docker("exec", name, "cat", "/proc/1/comm", check=False)
        if pid.stdout.strip() == b"mariadbd":
            probe = sql(name, "SELECT VERSION()", check=False)
            if probe.returncode == 0:
                print(f"{suffix}: server {probe.stdout.decode().strip()}", flush=True)
                return name
        time.sleep(1)
    raise RuntimeError(f"{suffix}: server did not become ready")


def stop(name):
    docker("stop", "-t", "30", name)
    docker("rm", name)
    containers.remove(name)


def dump(name, check=True):
    return docker("exec", name, "mariadb-dump", "--no-defaults", "--protocol=socket",
                  "-uroot", "--single-transaction", "--routines", "--events",
                  "--triggers", "--hex-blob", "--databases", DB, check=check)


def metadata(name, check=True):
    return sql(name, f"SELECT ROUTINE_NAME FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA='{DB}'", check=check)


def verify(name):
    assert metadata(name).stdout.strip() == b"fixture_total"
    assert sql(name, f"CALL {DB}.fixture_total()").stdout.strip() == b"42"
    assert sql(name, f"SELECT COUNT(*) FROM {DB}.entries").stdout.strip() == b"2"
    assert sql(name, f"SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA='{DB}'").stdout.strip() == b"1"
    assert sql(name, f"SELECT COUNT(*) FROM information_schema.EVENTS WHERE EVENT_SCHEMA='{DB}'").stdout.strip() == b"1"
    assert b"fixture_total" in dump(name).stdout


def main():
    for image in (OLD, NEW):
        docker("pull", image, timeout=300)
    original = volume("physical")
    old = start("old", OLD, original)
    sql(old, f"""
CREATE DATABASE {DB};
USE {DB};
CREATE TABLE entries (id INT PRIMARY KEY, amount INT NOT NULL);
CREATE TRIGGER fixture_insert BEFORE INSERT ON entries FOR EACH ROW SET NEW.amount=ABS(NEW.amount);
INSERT INTO entries VALUES (1,-20),(2,22);
CREATE PROCEDURE fixture_total() SELECT SUM(amount) FROM entries;
CREATE EVENT fixture_event ON SCHEDULE EVERY 1 DAY DISABLE DO SELECT 1;
""")
    verify(old)
    backup = dump(old).stdout
    assert b"CREATE DATABASE" in backup and b"fixture_total" in backup
    stop(old)
    new = start("new", NEW, original)
    broken_metadata = metadata(new, check=False)
    broken_dump = dump(new, check=False)
    assert broken_metadata.returncode != 0 and b"1558" in broken_metadata.stderr, broken_metadata.stderr.decode()
    assert broken_dump.returncode != 0 and b"1558" in broken_dump.stderr, broken_dump.stderr.decode()
    print("ERROR 1558 reproduced in real routine metadata and dump", flush=True)
    # The supported vendor utility, not hand-written edits to mysql.proc.
    docker("exec", new, "mariadb-upgrade", "--no-defaults", "--protocol=socket", "-uroot", "--force")
    verify(new)
    stop(new)
    restarted = start("restarted", NEW, original)
    verify(restarted)
    stop(restarted)
    print("mariadb-upgrade, restart, routine/trigger/event and dump PASS", flush=True)
    # Logical rollback uses the pre-upgrade backup and a fresh OLD volume.
    rollback = start("rollback", OLD, volume("rollback"))
    docker("exec", "-i", rollback, "mariadb", "--no-defaults", "--protocol=socket", "-uroot", data=backup)
    verify(rollback)
    stop(rollback)
    print("Pre-upgrade routine-inclusive backup restored on old version PASS", flush=True)


if __name__ == "__main__":
    try:
        main()
    finally:
        for name in sorted(containers):
            docker("rm", "-f", name)
        for name in sorted(volumes):
            docker("volume", "rm", name)
