# Offline RAR derivative worker (not approved for live use)

This is the isolated conversion candidate for #470. It does **not** modify the PHP application, the gamefile record, an original archive, the live player index, or the public download path. Do not mount the application's full storage, its environment, Docker socket or database. Do not execute archived code. No network during conversion. No automatic import. The existing `player:rar2zip` command intentionally remains disabled.

## Build and tests

```sh
docker build --no-cache --tag rmarchiv-rar-worker-ci tools/rar-worker
docker run --rm --init --network none --read-only --cap-drop ALL \
  --security-opt no-new-privileges --memory 384m --memory-swap 384m --cpus 1 --pids-limit 32 \
  --tmpfs /tmp:rw,noexec,nosuid,nodev,size=64m \
  --entrypoint /usr/bin/python3 rmarchiv-rar-worker-ci -m unittest -v test_convert
```

The build uses Ubuntu 24.04 distribution packages from the official German Ubuntu country mirror, including noble-security, updates the base packages as well as installing the decoder, fails on repository update errors or remaining distribution upgrades, and records the image ID and all installed package versions in CI and /worker-packages.tsv. This is a fresh, auditable rolling build, not a byte-reproducible snapshot. The distribution keyring and APT signature/freshness checks remain enabled. Mirror synchronization may lag the primary archive; verify current security package versions before operational approval. The core test suite creates real synthetic RAR4/RAR5 stored members. CI additionally downloads four pinned public libarchive regression fixtures from upstream (commit 6468cd1f5c9b76e2c3b10cdd6938faf6b82823b6, SHA-256 checked before decoding, no fixture bytes vendored) and mounts only the fixture directory read-only into the offline runtime-test target. The RAR5 compressed/solid tests compare generated expected bytes; the RAR4 single compressed member compares size and expected content plus independent CRC. RAR4 multi-LZSS currently fails in the native decoder and is explicitly tested for safe rejection, not successful conversion (#477). No test game archive or third-party executable is used. Build an approved, recorded/pinned image before using it with an untrusted source.

## Candidate run contract (only after acceptance)

The trusted operator selects exactly one eligible archive via its gamefile ID, resolves its canonical regular path within the original archive storage, and allocates an **empty, private, per-run** output directory outside any public storage. The source must be readable by the worker UID/GID 65534 without changing original permissions. The scratch directory must be writable only by the worker and trusted operator, with a bounded filesystem allocation. Do not create a writable mount for the source. Docker --init is mandatory (direct PID 1 entrypoint is rejected); run with an independent trusted host-side deadline/watchdog that stops and forcibly terminates the specific container if required, even if its own alarm fails. Disable restart and do not accept output from any nonzero exit, timeout, or killed container. --memory-swap equal to --memory disables swap; never set an unlimited swap or storage allocation. The persistent per-run scratch quota and external supervisor are still to be implemented/accepted for operational integration.

Example placeholders; not executed on Dev:

```sh
docker run --rm --init --network none --read-only --cap-drop ALL \
  --security-opt no-new-privileges --memory 384m --memory-swap 384m --cpus 1 --pids-limit 32 \
  --tmpfs /tmp:rw,noexec,nosuid,nodev,size=16m \
  --mount type=bind,src="$CANONICAL_SOURCE",dst=/input/source.rar,readonly \
  --mount type=bind,src="$PRIVATE_EMPTY_OUTPUT",dst=/output \
  "$APPROVED_WORKER_IMAGE_ID"
```

The worker checks format, header integrity and standalone archive flags, independently compares decoded member counts, sizes and CRC32 against the ordered RAR header manifest, rejects unsupported service blocks, checksum-less regular members, trailing data, unsafe names/links/special files/ambiguous paths, limits input to 2,147,483,647 bytes, 20,000 members, 20,000 implicit directories, path bytes/depth 1024/32, 64 MiB/member, 1 GiB expanded data. Streams regular bytes into ZIP, without recreating archive-controlled filesystem paths or permissions. Re-reads ZIP members and checks SHA-256, CRC via zipfile, and original SHA-256 plus stat before publication. CPU limit 120 s soft/125 s hard, 180 s wall alarm, 1100 MiB file limit, 64 open file descriptors. Stricter inherited soft/hard limits are preserved. Container and scratch quota must also be enforced; these limits are not a complete security guarantee.

Only exit code 0 **and** complete result directory with `derived.zip` and `receipt.json` are candidate success. Receipt contains format, source/derivative SHA-256 and sizes, count and expanded byte sum. No archive filenames or contents in stdout. ZIP is a derivative, not a byte-exact preservation copy of RAR metadata, directory entries, timestamps or permissions. Verify source association, hashes, engine-root/format and policy again independently in the application before accepting any derivative. Do not change original downloads or gamefile filename/extension. Do not treat successful decode as malware or playability approval. Interrupted runs can leave a private staging directory; never automatically remove unknown paths. No result overwrite/reuse. Never use `--privileged` or shared mounts.

Current status: local builds, stored/explicit directory tests, compressed RAR4 single-member and compressed/solid RAR5 references pass. Unsupported service headers remain fail-closed. The test-only runtime-test target invokes the real CLI with a read-only synthetic input in the image and a bounded private tmpfs; success, retry, forced scratch and file-size exhaustion, actual CPU/alarm (short test durations), FD, no-swap memory/OOM and PID ceilings are checked. Direct PID 1 startup is rejected; actual init-wrapped alarm termination is tested. See the rar-worker CI steps for the test commands. The strict main/file/end sequence remains an intentionally conservative subset. RAR4 multi-LZSS (#477), broader historical compatibility, primary security-source freshness/coverage, exact build snapshot and the persistent scratch/external supervisor integration remain open. No real game archive converted, no Player integration, no operational approval. See ADR-0005 and handoffs.
