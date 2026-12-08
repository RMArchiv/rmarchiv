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
COPY test_runtime.py test_reference.py runtime_security_review.py test_runtime_security_review.py /worker/
RUN /usr/bin/python3 /worker/test_runtime.py prepare
USER 65534:65534
ENTRYPOINT ["/usr/bin/python3", "/worker/test_runtime.py"]

# Test-only deliberately failing worker for host supervisor acceptance.
FROM worker AS supervisor-test
COPY test_supervisor_worker.py /worker/convert.py

# Experimental Solid candidate: independently pinned source and toolchain.
# Not the default, not an approved supervisor image.
FROM ubuntu:26.04@sha256:d66b366dac61b575bee2aef07e9c26e8070096fbe84a3d4d3eb0da069b5d76db AS solid-build
# Match the worker's signed suite mirror policy (also inherited by solid-security-review).
RUN sed -i -e 's|http://archive.ubuntu.com/ubuntu/|http://de.archive.ubuntu.com/ubuntu/|' \
           -e 's|http://security.ubuntu.com/ubuntu/|http://de.archive.ubuntu.com/ubuntu/|' \
           /etc/apt/sources.list.d/ubuntu.sources \
    && apt-get -o Acquire::Retries=3 -o Acquire::http::Timeout=20 -o APT::Update::Error-Mode=any update \
    && DEBIAN_FRONTEND=noninteractive apt-get -o APT::Get::Always-Include-Phased-Updates=true dist-upgrade -y --no-remove --no-install-recommends \
    && DEBIAN_FRONTEND=noninteractive apt-get install -y --no-install-recommends ca-certificates curl \
    && remaining="$(LC_ALL=C apt-get -o APT::Get::Always-Include-Phased-Updates=true -s dist-upgrade)" \
    && printf '%s\n' "$remaining" \
    && printf '%s\n' "$remaining" | grep -Fx '0 upgraded, 0 newly installed, 0 to remove and 0 not upgraded.' \
    && dpkg-query -W -f='${binary:Package}\t${Version}\n' > /solid-build-packages.tsv \
    && rm -rf /var/lib/apt/lists/*
# Ubuntu's current 1.26.8 package trails upstream security fixes.
# Pin the official release archive AND its published SHA256, fail closed on
# other architectures. This toolchain is build-only, not installed on the host.
RUN arch="$(dpkg --print-architecture)" \
    && case "$arch" in \
       amd64) sha=9849f4e04ee35303714e34fbc3ac8ab44ea3e448a95aa182f91e3b9b79c710ec ;; \
       arm64) sha=6c2f29b458b5add0835f18b776f69c8881a6d88428f1484a6da55755e620757e ;; \
       *) exit 1 ;; \
       esac \
    && curl --fail --silent --show-error --location --proto '=https' --proto-redir '=https' \
        --max-time 120 --max-filesize 100000000 --output /tmp/go.tar.gz "https://go.dev/dl/go1.26.11.linux-$arch.tar.gz" \
    && printf '%s  /tmp/go.tar.gz\n' "$sha" | sha256sum -c - \
    && tar -C /usr/local -xzf /tmp/go.tar.gz \
    && rm /tmp/go.tar.gz \
    && /usr/local/go/bin/go version \
    && printf 'go1.26.11\t%s\t%s\n' "$arch" "$sha" > /solid-toolchain.tsv
WORKDIR /solid
ENV PATH=/usr/local/go/bin:$PATH CGO_ENABLED=0 GOTOOLCHAIN=local
COPY solid/go.mod solid/go.sum ./
RUN go mod download && go mod verify
COPY solid/main.go ./
RUN GOPROXY=off go build -mod=readonly -trimpath -o /solid-reader . \
    && go version -m /solid-reader > /solid-buildinfo.txt \
    && cp /root/go/pkg/mod/github.com/nwaples/rardecode/v2@v2.4.6/LICENSE /solid-license.txt

FROM worker AS solid-candidate
COPY --from=solid-build /solid-reader /usr/local/bin/rmarchiv-solid-reader
COPY --from=solid-build /solid-toolchain.tsv /solid-build-packages.tsv /solid-buildinfo.txt /solid-license.txt /
COPY --from=solid-build /usr/local/go/LICENSE /solid-go-copyright.txt
COPY --from=solid-build /usr/local/go/PATENTS /solid-go-patents.txt
COPY solid_reader.py /worker/
ENV GOMAXPROCS=1 GOMEMLIMIT=128MiB
ENTRYPOINT ["/usr/bin/python3", "/worker/solid_reader.py"]

FROM solid-candidate AS solid-runtime-test
COPY test_solid.py test_reference.py /worker/

# Test-only blocked subprocess, real Python adapter/entrypoint unchanged.
FROM solid-candidate AS solid-supervisor-test
COPY --chmod=0555 test_solid_blocking_helper.py /usr/local/bin/rmarchiv-solid-reader
COPY test_solid_lifecycle.py /worker/

# Networked dependency review only; never included in the conversion image.
FROM solid-build AS solid-security-review
RUN apt-get -o Acquire::Retries=3 -o Acquire::http::Timeout=20 -o APT::Update::Error-Mode=any update \
    && DEBIAN_FRONTEND=noninteractive apt-get install -y --no-install-recommends govulncheck \
    && rm -rf /var/lib/apt/lists/*
ENTRYPOINT ["/usr/bin/govulncheck", "-mode=binary", "/solid-reader"]

# Default build remains the actual worker with no runtime test input.
FROM worker AS production
