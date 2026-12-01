FROM ubuntu:24.04@sha256:562111b88caa79c71391c0c4d3c2114a7d5c35915c20561fd893cb1e07929e6b AS worker
# Use the official DE country mirror for all signed Noble suites, including security.
# Retain the distribution keyring and APT's normal freshness/signature checks.
RUN sed -i -e 's|http://archive.ubuntu.com/ubuntu/|http://de.archive.ubuntu.com/ubuntu/|' \
           -e 's|http://security.ubuntu.com/ubuntu/|http://de.archive.ubuntu.com/ubuntu/|' \
           /etc/apt/sources.list.d/ubuntu.sources \
    && apt-get -o Acquire::Retries=3 -o Acquire::http::Timeout=20 -o APT::Update::Error-Mode=any update \
    && apt-get -o Acquire::Retries=3 -o Acquire::http::Timeout=20 install -y --no-install-recommends python3 python3-libarchive-c \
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

# Default build remains the actual worker with no runtime test input.
FROM worker AS production
