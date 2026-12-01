#!/usr/bin/python3
"""Synthetic stalled subprocess, ONLY in solid-supervisor-test."""
import hashlib
import os
from pathlib import Path
import sys
import time

# Only the fixed public reference is accepted by this test stub.
raw = sys.stdin.buffer.read(222)
if len(raw) != 221 or hashlib.sha256(raw).hexdigest() != (
        "0944932546b994f282cdb3ac724112c312d406b4c1aecfe1eaf9e734e8f96aa2"):
    raise SystemExit(1)
marker = Path("/output/solid-child.started")
pending = marker.with_suffix(".pending")
pending.write_text(str(os.getpid()), encoding="ascii")
pending.rename(marker)
time.sleep(30)
raise SystemExit(1)
