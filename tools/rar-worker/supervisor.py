"""Trusted Linux Docker-host operator only. Never invoke from the web app.

Requires a separately provisioned, empty, bounded private ext4 filesystem and
a trusted immutable input snapshot. No mount creation, deletion of scratch,
image pulls, archive execution or application access.
"""
import argparse
import fcntl
import hashlib
import json
import os
from pathlib import Path
import re
import signal
import stat
import subprocess
import time
import uuid

MAX_SOURCE = 2_147_483_647
MAX_DERIVED = 1100 * 1024 * 1024
MAX_SCRATCH = 1200 * 1024 * 1024
MAX_EXPANDED = 1024 * 1024 * 1024
DEADLINE = 195
IMAGE_ID = re.compile(r"sha256:[0-9a-f]{64}")
CONTAINER_ID = re.compile(r"[0-9a-f]{64}")
DIGEST = re.compile(r"[0-9a-f]{64}")
RUN_ID = re.compile(r"[0-9a-f]{32}")
DOCKER = ("/usr/bin/docker", "--host", "unix:///var/run/docker.sock")
ENV = {"PATH": "/usr/bin:/bin", "HOME": "/root", "LANG": "C.UTF-8"}


class Refused(Exception):
    pass


class WorkerExit(Refused):
    def __init__(self, code):
        super().__init__("Worker exited unsuccessfully")
        self.code = code


def require(condition, message):
    if not condition:
        raise Refused(message)


def trusted_path(path):
    path = Path(path)
    require(path.is_absolute() and path == path.resolve(strict=True),
            "Use a canonical absolute path without symlinks")
    require(not any(c in str(path) for c in ',\n\r\x00"'),
            "Unsupported mount path")
    for parent in path.parents:
        info = parent.stat()
        require(info.st_uid == 0 and stat.S_ISDIR(info.st_mode),
                "Untrusted ancestor")
        require(not info.st_mode & 0o022 or info.st_mode & stat.S_ISVTX,
                "Untrusted writable ancestor")
    return path


def private_root(path):
    path = trusted_path(path)
    info = path.stat()
    require(stat.S_ISDIR(info.st_mode) and info.st_uid == 0
            and stat.S_IMODE(info.st_mode) == 0o700, "Expected root-owned private directory")
    return path


def unescape_mount(value):
    return re.sub(r"\\([0-7]{3})", lambda m: chr(int(m.group(1), 8)), value)


def verify_scratch(path):
    path = private_root(path)
    matches = []
    devices = {}
    for line in Path("/proc/self/mountinfo").read_text().splitlines():
        left, right = line.split(" - ", 1)
        fields, fs = left.split(), right.split()
        devices[fields[2]] = devices.get(fields[2], 0) + 1
        if unescape_mount(fields[4]) == str(path):
            matches.append((fields, fs))
    require(len(matches) == 1, "Scratch must be a dedicated mount")
    fields, fs = matches[0]
    require(devices[fields[2]] == 1, "Scratch device must not have another host mount")
    require(fields[3] == "/" and fs[0] == "ext4"
            and {"rw", "nodev", "nosuid", "noexec"} <= set(fields[5].split(",")),
            "Scratch requires a private bounded ext4 mount with restrictive flags")
    require(path.stat().st_dev != path.parent.stat().st_dev,
            "Scratch cannot share the parent filesystem")
    capacity = os.statvfs(path)
    require(2 * 1024 * 1024 <= capacity.f_blocks * capacity.f_frsize <= MAX_SCRATCH,
            "Scratch filesystem capacity outside approved bounds")
    return path


def verify_empty(path):
    for entry in path.iterdir():
        info = entry.lstat()
        require(entry.name == "lost+found" and stat.S_ISDIR(info.st_mode)
                and info.st_uid == 0 and not info.st_mode & 0o077
                and not any(entry.iterdir()), "Scratch must contain no previous run")


def regular(path, owner, max_size, mode):
    info = path.lstat()
    require(stat.S_ISREG(info.st_mode) and info.st_uid == owner and info.st_gid == owner
            and info.st_nlink == 1 and stat.S_IMODE(info.st_mode) == mode
            and 0 < info.st_size <= max_size, "Invalid private file metadata")
    return info


def fingerprint(info):
    return (info.st_dev, info.st_ino, info.st_size, info.st_mtime_ns, info.st_ctime_ns)


def hash_file(path):
    with path.open("rb") as stream:
        return hashlib.file_digest(stream, "sha256").hexdigest()


def source_identity(source):
    source = trusted_path(source)
    private_root(source.parent)
    info = regular(source, 0, MAX_SOURCE, 0o444)
    with source.open("rb") as stream:
        magic = stream.read(8)
    kind = "rar5" if magic == b"Rar!\x1a\x07\x01\x00" else (
        "rar" if magic.startswith(b"Rar!\x1a\x07\x00") else None)
    require(kind is not None, "Source is not a standalone RAR signature")
    digest = hash_file(source)
    require(fingerprint(source.lstat()) == fingerprint(info), "Source changed during read")
    return source, fingerprint(info), digest, kind


def docker(*args, timeout=15):
    try:
        process = subprocess.run([*DOCKER, *args], env=ENV,
                                 stdin=subprocess.DEVNULL, capture_output=True,
                                 text=True, timeout=timeout, check=False)
    except (OSError, subprocess.TimeoutExpired) as exc:
        raise Refused("Docker command unavailable or timed out") from exc
    require(process.returncode == 0, "Docker command failed")
    return process.stdout.strip()


def verify_image(image, *, solid_candidate=False):
    # Explicit profile, never infer a runnable command from image metadata.
    entrypoint = ["/usr/bin/python3", "/worker/solid_reader.py" if solid_candidate else "/worker/convert.py"]
    require(IMAGE_ID.fullmatch(image), "Use an approved immutable local image ID")
    images = json.loads(docker("image", "inspect", image))
    require(len(images) == 1 and images[0]["Id"] == image
            and images[0]["Config"]["User"] == "65534:65534"
            and images[0]["Config"]["Entrypoint"] == entrypoint
            and not images[0]["Config"].get("Volumes"),
            "Unexpected worker image metadata")
    return entrypoint


def exact_entries(path, names):
    # Reject immediately on unexpected entries rather than enumerate an
    # attacker-controlled directory into an unbounded in-memory set.
    remaining = set(names)
    with os.scandir(path) as entries:
        for entry in entries:
            require(entry.name in remaining, "Unexpected private output")
            remaining.remove(entry.name)
    require(not remaining, "Incomplete private output")


def unique_keys(pairs):
    result = {}
    for key, value in pairs:
        require(key not in result, "Duplicate receipt key")
        result[key] = value
    return result


def validate_result(output, identity):
    source, before, original_hash, kind = identity
    require(fingerprint(source.lstat()) == before and hash_file(source) == original_hash
            and fingerprint(source.lstat()) == before, "Original changed")
    exact_entries(output, {"result"})
    result = output / "result"
    info = result.lstat()
    require(stat.S_ISDIR(info.st_mode) and info.st_uid == 65534 and info.st_gid == 65534
            and stat.S_IMODE(info.st_mode) == 0o700, "Invalid result directory")
    exact_entries(result, {"derived.zip", "receipt.json"})
    archive, receipt_file = result / "derived.zip", result / "receipt.json"
    archive_info = regular(archive, 65534, MAX_DERIVED, 0o440)
    regular(receipt_file, 65534, 4096, 0o440)
    receipt = json.loads(receipt_file.read_bytes(), object_pairs_hook=unique_keys)
    require(isinstance(receipt, dict) and set(receipt) == {
        "schema", "source_format", "source_sha256", "source_bytes",
        "derived_sha256", "derived_bytes", "files", "expanded_bytes"},
        "Unexpected receipt schema")
    require(all(type(receipt[k]) is int for k in (
        "schema", "source_bytes", "derived_bytes", "files", "expanded_bytes")),
        "Invalid receipt number")
    require(receipt["schema"] == 1 and receipt["source_format"] == kind
            and receipt["source_sha256"] == original_hash and receipt["source_bytes"] == before[2]
            and receipt["derived_bytes"] == archive_info.st_size
            and 1 <= receipt["files"] <= 20_000
            and 0 <= receipt["expanded_bytes"] <= MAX_EXPANDED
            and isinstance(receipt["derived_sha256"], str)
            and DIGEST.fullmatch(receipt["derived_sha256"])
            and hash_file(archive) == receipt["derived_sha256"],
            "Receipt does not match verified source and derivative")
    return receipt


def sync_directory(path):
    fd = os.open(path, os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW)
    try:
        os.fsync(fd)
    finally:
        os.close(fd)


def write_marker(path, value):
    # Write a complete marker before exposing its fixed final name. No overwrite.
    temp = path.with_name('.' + path.name + '.pending')
    with temp.open("x", encoding="utf-8") as stream:
        os.fchmod(stream.fileno(), 0o600)
        json.dump(value, stream, sort_keys=True)
        stream.write("\n")
        stream.flush()
        os.fsync(stream.fileno())
    os.link(temp, path)
    temp.unlink()
    # Directory metadata is persisted before returning a successful result.
    sync_directory(path.parent)


def supervise(image, source, scratch, *, deadline=DEADLINE, solid_candidate=False):
    require(os.geteuid() == 0, "Trusted root operator required")
    require(0 < deadline <= DEADLINE, "Invalid deadline")
    entrypoint = verify_image(image, solid_candidate=solid_candidate)
    identity = source_identity(source)
    source = identity[0]
    scratch = verify_scratch(scratch)
    require(source.stat().st_dev != scratch.stat().st_dev, "Input and scratch must be separate")
    fd = os.open(scratch, os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW)
    try:
        fcntl.flock(fd, fcntl.LOCK_EX | fcntl.LOCK_NB)
        verify_empty(scratch)
        token = uuid.uuid4().hex
        name = "rmarchiv-rar-" + token
        job = scratch / token
        job.mkdir(mode=0o700)
        output = job / "output"
        output.mkdir(mode=0o700)
        os.chown(output, 65534, 65534)
        write_marker(job / "run.json", {"schema": 1, "container": name,
                                         "image": image, "source": str(source)})
        # Persist the job directory itself before contacting Docker.
        sync_directory(scratch)
        # Cleanup also covers ambiguous create/start timeout. A unique name
        # and fixed label identify only the container allocated by this run.
        cid = None
        try:
            cid = docker("create", "--name", name, "--label", "rmarchiv.rar.run=" + token,
                         "--pull", "never", "--restart", "no", "--init",
                         "--network", "none", "--read-only", "--cap-drop", "ALL",
                         "--security-opt", "no-new-privileges", "--user", "65534:65534",
                         "--memory", "384m", "--memory-swap", "384m", "--cpus", "1",
                         "--pids-limit", "32", "--log-driver", "none",
                         "--tmpfs", "/tmp:rw,noexec,nosuid,nodev,size=16m",
                         "--mount", f"type=bind,src={source},dst=/input/source.rar,readonly",
                         "--mount", f"type=bind,src={output},dst=/output",
                         "--entrypoint", entrypoint[0], image, entrypoint[1])
            require(CONTAINER_ID.fullmatch(cid), "Invalid container identity")
            ends = time.monotonic() + deadline
            docker("start", cid, timeout=min(15, deadline))
            remaining = ends - time.monotonic()
            require(remaining > 0, "External worker deadline reached")
            exit_code = docker("wait", cid, timeout=remaining)
            require(time.monotonic() <= ends, "External worker deadline reached")
            require(re.fullmatch(r"[0-9]{1,3}", exit_code) is not None
                    and int(exit_code) <= 255, "Invalid worker exit code")
            if exit_code != "0":
                raise WorkerExit(int(exit_code))
            state = json.loads(docker("inspect", cid))[0]["State"]
            require(state["Status"] == "exited" and state["ExitCode"] == 0
                    and not state["OOMKilled"] and not state["Error"],
                    "Worker exit not approved")
        finally:
            # Never accept results unless the specific container is gone.
            # If daemon access fails, leave run.json and no approval marker.
            if cid and CONTAINER_ID.fullmatch(cid):
                docker("rm", "--force", cid)
            else:
                docker("rm", "--force", name)
        receipt = validate_result(output, identity)
        # Worker never sees the job root or acceptance marker.
        write_marker(job / "accepted.json", {"image": image, "receipt": receipt})
        return job
    finally:
        os.close(fd)


def abort_run(scratch, token):
    """Remove only an existing, verified orphan from this private run.

    The operator must first establish that the previous supervisor and its
    create/start requests have ended. Missing/ambiguous state is refused;
    never recycle the scratch mount or approve an interrupted result here.
    """
    require(os.geteuid() == 0, "Trusted root operator required")
    require(RUN_ID.fullmatch(token), "Invalid private run identity")
    scratch = verify_scratch(scratch)
    fd = os.open(scratch, os.O_RDONLY | os.O_DIRECTORY | os.O_NOFOLLOW)
    try:
        fcntl.flock(fd, fcntl.LOCK_EX | fcntl.LOCK_NB)
        job = private_root(scratch / token)
        require(not os.path.lexists(job / "accepted.json")
                and not os.path.lexists(job / ".accepted.json.pending")
                and not os.path.lexists(job / "aborted.json")
                and not os.path.lexists(job / ".aborted.json.pending"),
                "Run already has a disposition")
        record = job / "run.json"
        regular(record, 0, 4096, 0o600)
        run = json.loads(record.read_bytes(), object_pairs_hook=unique_keys)
        name = "rmarchiv-rar-" + token
        require(isinstance(run, dict)
                and set(run) == {"schema", "container", "image", "source"}
                and type(run["schema"]) is int and run["schema"] == 1
                and run["container"] == name
                and isinstance(run["image"], str) and IMAGE_ID.fullmatch(run["image"])
                and isinstance(run["source"], str) and Path(run["source"]).is_absolute(),
                "Invalid private run record")
        output = job / "output"
        info = output.lstat()
        require(stat.S_ISDIR(info.st_mode) and info.st_uid == info.st_gid == 65534,
                "Invalid private output directory")
        # Inspect by unique name, then act only on the returned immutable ID.
        # Missing container is an unresolved operational case, not approval.
        items = json.loads(docker("container", "inspect", name))
        require(isinstance(items, list) and len(items) == 1, "Ambiguous container identity")
        item = items[0]
        cid = item["Id"]
        require(CONTAINER_ID.fullmatch(cid) and item["Name"] == "/" + name
                and item["Image"] == run["image"]
                and item["Config"]["Labels"].get("rmarchiv.rar.run") == token,
                "Container is not the recorded worker")
        mounts = item["Mounts"]
        # Docker versions may report the fixed /tmp tmpfs separately in
        # HostConfig.Tmpfs or also in Mounts. No other mount is acceptable.
        binds = [m for m in mounts if m["Type"] == "bind"]
        other = [m for m in mounts if m["Type"] != "bind"]
        require(len(binds) == 2 and
                {(m["Source"], m["Destination"], m["RW"]) for m in binds}
                == {(run["source"], "/input/source.rar", False),
                    (str(output), "/output", True)}
                and len(other) <= 1
                and all(m["Type"] == "tmpfs" and m["Destination"] == "/tmp" for m in other),
                "Container mounts do not match private run")
        docker("rm", "--force", cid)
        require(not docker("ps", "-aq", "--no-trunc", "--filter",
                           "name=^/" + name + "$"), "Worker removal not confirmed")
        write_marker(job / "aborted.json", {"schema": 1, "container": cid,
                                              "image": run["image"]})
        return job
    finally:
        os.close(fd)


def interrupt(signum, frame):
    raise Refused("Interrupted by operator")


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--image")
    parser.add_argument("--source", type=Path)
    parser.add_argument("--solid-candidate", action="store_true",
                        help="Explicit experimental worker profile; requires separately approved image")
    parser.add_argument("--scratch", required=True, type=Path)
    parser.add_argument("--abort-run", help="Explicitly discard an existing verified orphan; never approve output")
    args = parser.parse_args()
    if args.abort_run:
        if args.image is not None or args.source is not None or args.solid_candidate:
            parser.error("--abort-run cannot be combined with conversion options")
    elif args.image is None or args.source is None:
        parser.error("--image and --source are required for conversion")
    signal.signal(signal.SIGTERM, interrupt)
    signal.signal(signal.SIGINT, interrupt)
    os.umask(0o077)
    try:
        if args.abort_run:
            job = abort_run(args.scratch, args.abort_run)
        else:
            job = supervise(args.image, args.source, args.scratch, solid_candidate=args.solid_candidate)
    except Exception:
        # Never print archive-controlled names, JSON, Docker stderr or host paths.
        print("Worker run not approved. Inspect private run directory and reconcile container.", flush=True)
        return 1
    print(json.dumps({"aborted" if args.abort_run else "candidate": job.name}, sort_keys=True))
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
