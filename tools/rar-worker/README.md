# Offline RAR derivative worker (not approved for live use)

This is the isolated conversion candidate for #470. It does **not** modify the PHP application, the gamefile record, an original archive, the live player index, or the public download path. Do not mount the application's full storage, its environment, Docker socket or database. Do not execute archived code. No network during conversion. No automatic import. The existing `player:rar2zip` command intentionally remains disabled.

## Build and tests

```sh
docker build --tag rmarchiv-rar-worker-ci tools/rar-worker
docker run --rm --network none --read-only --cap-drop ALL \
  --security-opt no-new-privileges --memory 384m --cpus 1 --pids-limit 32 \
  --tmpfs /tmp:rw,noexec,nosuid,nodev,size=64m \
  --entrypoint /usr/bin/python3 rmarchiv-rar-worker-ci -m unittest -v test_convert
```

The build uses Ubuntu 24.04 distribution packages from the official German Ubuntu country mirror, including noble-security, records their versions in build output and fails on repository update errors. The distribution keyring and APT signature/freshness checks remain enabled. Mirror synchronization may lag the primary archive; verify current security package versions before operational approval. The test suite creates real synthetic RAR4/RAR5 **stored** members; no licensed external archives. It must not skip the decoder-dependent tests. Further acceptance is required for compressed/solid historical formats and real resource-limit enforcement. Build an approved, recorded/pinned image before using it with an untrusted source.

## Candidate run contract (only after acceptance)

The trusted operator selects exactly one eligible archive via its gamefile ID, resolves its canonical regular path within the original archive storage, and allocates an **empty, private, per-run** output directory outside any public storage. The source must be readable by the worker UID/GID 65534 without changing original permissions. The scratch directory must be writable only by the worker and trusted operator, with a bounded filesystem allocation. Do not create a writable mount for the source.

Example placeholders; not executed on Dev:

```sh
docker run --rm --network none --read-only --cap-drop ALL \
  --security-opt no-new-privileges --memory 384m --cpus 1 --pids-limit 32 \
  --tmpfs /tmp:rw,noexec,nosuid,nodev,size=16m \
  --mount type=bind,src="$CANONICAL_SOURCE",dst=/input/source.rar,readonly \
  --mount type=bind,src="$PRIVATE_EMPTY_OUTPUT",dst=/output \
  "$APPROVED_WORKER_IMAGE_ID"
```

The worker checks format, header integrity and standalone archive flags, independently compares decoded member counts, sizes and CRC32 against the ordered RAR header manifest, rejects unsupported service blocks, checksum-less regular members, trailing data, unsafe names/links/special files/ambiguous paths, limits input to 2,147,483,647 bytes, 20,000 members, 20,000 implicit directories, path bytes/depth 1024/32, 64 MiB/member, 1 GiB expanded data. Streams regular bytes into ZIP, without recreating archive-controlled filesystem paths or permissions. Re-reads ZIP members and checks SHA-256, CRC via zipfile, and original SHA-256 plus stat before publication. CPU limit 120 s soft/125 s hard, 180 s wall alarm, 1100 MiB file limit, 64 open file descriptors. Container and scratch quota must also be enforced; these limits are not a complete security guarantee.

Only exit code 0 **and** complete result directory with `derived.zip` and `receipt.json` are candidate success. Receipt contains format, source/derivative SHA-256 and sizes, count and expanded byte sum. No archive filenames or contents in stdout. ZIP is a derivative, not a byte-exact preservation copy of RAR metadata, directory entries, timestamps or permissions. Verify source association, hashes, engine-root/format and policy again independently in the application before accepting any derivative. Do not change original downloads or gamefile filename/extension. Do not treat successful decode as malware or playability approval. Interrupted runs can leave a private staging directory; never automatically remove unknown paths. No result overwrite/reuse. Never use `--privileged` or shared mounts.

Current status: the Dev image builds and the stored RAR4/RAR5 fixture suite passes with the real decoder in an isolated container. The strict main/file/end sequence is an intentionally conservative subset, not a general RAR compatibility claim. Compressed/solid archives, directories and service-header variants, actual CLI resource-limit enforcement, package security freshness and remote CI remain to be accepted. No real game archive converted, no Player integration, no operational approval. See ADR-0005 and handoff.
