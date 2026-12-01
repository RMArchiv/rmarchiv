FROM ubuntu:26.04@sha256:d66b366dac61b575bee2aef07e9c26e8070096fbe84a3d4d3eb0da069b5d76db AS worker
# Use the official DE country mirror for all signed Resolute suites, including security.
# Retain the distribution keyring and APT's normal freshness/signature checks.
RUN sed -i -e 's|http://archive.ubuntu.com/ubuntu/|http://de.archive.ubuntu.com/ubuntu/|' \
           -e 's|http://security.ubuntu.com/ubuntu/|http://de.archive.ubuntu.com/ubuntu/|' \
           /etc/apt/sources.list.d/ubuntu.sources \
    && apt-get -o Acquire::Retries=3 -o Acquire::http::Timeout=20 -o APT::Update::Error-Mode=any update \
    && DEBIAN_FRONTEND=noninteractive apt-get -o Acquire::Retries=3 -o Acquire::http::Timeout=20 -o APT::Get::Always-Include-Phased-Updates=true dist-upgrade -y --no-remove --no-install-recommends \
    && DEBIAN_FRONTEND=noninteractive apt-get -o Acquire::Retries=3 -o Acquire::http::Timeout=20 install -y --no-install-recommends python3 python3-libarchive-c \
    && remaining="$(LC_ALL=C apt-get -o APT::Get::Always-Include-Phased-Updates=true -s dist-upgrade)" \
    && printf '%s\n' "$remaining" \
    && printf '%s\n' "$remaining" | grep -Fx '0 upgraded, 0 newly installed, 0 to remove and 0 not upgraded.' \
    && dpkg-query -W -f='${binary:Package}\t${Version}\n' > /worker-packages.tsv \
    && chmod 0444 /worker-packages.tsv \
    && dpkg-query -W python3 python3-libarchive-c libarchive13t64 \
    && rm -rf /var/lib/apt/lists/*
ENV PYTHONDONTWRITEBYTECODE=1 PYTHONUNBUFFERED=1 LANG=C.UTF-8
WORKDIR /worker
COPY convert.py test_convert.py /worker/
USER 65534:65534
ENTRYPOINT ["/usr/bin/python3", "/worker/convert.py"]

# Test-only target: immutable generated input, never used for real archives.
FROM worker AS runtime-test
USER root
COPY test_runtime.py test_reference.py /worker/
RUN /usr/bin/python3 /worker/test_runtime.py prepare
USER 65534:65534
ENTRYPOINT ["/usr/bin/python3", "/worker/test_runtime.py"]

# Test-only deliberately failing worker for host supervisor acceptance.
FROM worker AS supervisor-test
COPY test_supervisor_worker.py /worker/convert.py

# Experimental Solid candidate: independently pinned source and toolchain.
# Not the default, not an approved supervisor image.
FROM ubuntu:26.04@sha256:d66b366dac61b575bee2aef07e9c26e8070096fbe84a3d4d3eb0da069b5d76db AS solid-build
RUN apt-get -o Acquire::Retries=3 -o Acquire::http::Timeout=20 -o APT::Update::Error-Mode=any update \
    && DEBIAN_FRONTEND=noninteractive apt-get install -y --no-install-recommends golang-1.26-go ca-certificates \
    && dpkg-query -W golang-1.26-go golang-1.26-src > /solid-toolchain.tsv \
    && rm -rf /var/lib/apt/lists/*
WORKDIR /solid
ENV PATH=/usr/lib/go-1.26/bin:$PATH CGO_ENABLED=0 GOTOOLCHAIN=local
COPY solid/go.mod solid/go.sum ./
RUN go mod download && go mod verify
COPY solid/main.go ./
RUN GOPROXY=off go build -mod=readonly -trimpath -o /solid-reader . \
    && go version -m /solid-reader > /solid-buildinfo.txt \
    && cp /root/go/pkg/mod/github.com/nwaples/rardecode/v2@v2.4.6/LICENSE /solid-license.txt

FROM worker AS solid-candidate
COPY --from=solid-build /solid-reader /usr/local/bin/rmarchiv-solid-reader
COPY --from=solid-build /solid-toolchain.tsv /solid-buildinfo.txt /solid-license.txt /
COPY --from=solid-build /usr/share/doc/golang-1.26-src/copyright /solid-go-copyright.txt
COPY solid_reader.py /worker/
ENV GOMAXPROCS=1 GOMEMLIMIT=128MiB
ENTRYPOINT ["/usr/bin/python3", "/worker/solid_reader.py"]

FROM solid-candidate AS solid-runtime-test
COPY test_solid.py test_reference.py /worker/

# Test-only blocked subprocess, real Python adapter/entrypoint unchanged.
FROM solid-candidate AS solid-supervisor-test
COPY --chmod=0555 test_solid_blocking_helper.py /usr/local/bin/rmarchiv-solid-reader
COPY test_solid_lifecycle.py /worker/

# Default build remains the actual worker with no runtime test input.
FROM worker AS production
