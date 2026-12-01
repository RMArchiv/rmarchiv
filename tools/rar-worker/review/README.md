# RAR4 solid decoder review — test only (#493)

These two images are **not worker images**, must not be used by the supervisor or on game archives, and are not distributed as release artifacts. They compare a single public, hash-pinned regression fixture. The default worker still rejects RAR4 solid before native decoding.

Download the 221-byte fixture into a private temporary directory outside the webroot, using the existing HTTPS/size/time limits:

```sh
curl --fail --silent --show-error --proto '=https' --max-time 30 --max-filesize 1048576 \
  --output "$FIXTURE_DIR/rar3-solid.rar" \
  https://raw.githubusercontent.com/markokr/rarfile/d2f7df6fc843dae356fd6b0a85971dc36fd6e757/test/files/rar3-solid.rar
```

Both probes require the exact SHA256 0944932546b994f282cdb3ac724112c312d406b4c1aecfe1eaf9e734e8f96aa2 and fixed names/lengths. From this review directory:

```sh
docker build -f Dockerfile.unrar-review -t rmarchiv-unrar-review:local .
docker build -f Dockerfile.rardecode-review -t rmarchiv-rardecode-review:local .
docker run --rm --init --network none --read-only --cap-drop ALL \
  --security-opt no-new-privileges --memory 384m --memory-swap 384m --cpus 1 --pids-limit 32 \
  --tmpfs /tmp:rw,noexec,nosuid,nodev,size=16m \
  --mount "type=bind,src=$FIXTURE_DIR/rar3-solid.rar,dst=/fixtures/rar3-solid.rar,readonly" \
  --mount "type=bind,src=$PWD/probe-unrar.py,dst=/probe.py,readonly" \
  rmarchiv-unrar-review:local /probe.py
docker run --rm --init --network none --read-only --cap-drop ALL \
  --security-opt no-new-privileges --memory 384m --memory-swap 384m --cpus 1 --pids-limit 32 \
  --mount "type=bind,src=$FIXTURE_DIR/rar3-solid.rar,dst=/fixtures/rar3-solid.rar,readonly" \
  rmarchiv-rardecode-review:local
```

Package sources use normal signed Ubuntu APT metadata. Decoder package versions pinned for reproducible comparison, not a fully reproducible or security-approved image. The Go build uses the installed distribution source, local module replacement and GOPROXY=off, no module download. The fixed reference probes do not implement general archive validation, output publication, external supervision or hard CPU/wall limits. Never pass arbitrary input to them.

Observed: UnRAR 1:7.2.4-1 produces both 2048-byte members with CRC32 c5b7e6a2 and identical SHA256 2eaebb4c18cdef7f20089f8a2fa3475bc59c2a193f66e2f1513609a4bef13e22; deliberately corrupt compressed bytes cause exit 3 after 1213 stdout bytes. rardecode 2.2.2-1 with Go 1.26.8 reads both typed headers and all 4096 bytes matching that independent SHA256 and upstream CRC, then EOF; corrupted fixture rejected. No general decoder adapter has been integrated.

Prefer evaluating rardecode for a separate, bounded single-stream RAR4-solid adapter. Before any activation: review current maintained version and advisory coverage, licensing/notices, exact source/toolchain manifest, independent header/size/count/CRC/name/type checks, dictionary limit, strict no-volume/no-encryption/no-links contract, bounded stream framing, no partial approval, real supervisor/CI and application candidate checks. Do not select decoder by trial-and-error fallback. See ADR-0006 and #493.
