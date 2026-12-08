# DEV-only additive image extension. Preserve the existing DEV PHP runtime.
# CI explicitly substitutes the matching official PHP/Bookworm test base.
ARG BASE_IMAGE=rmarchiv_dev:latest
FROM ${BASE_IMAGE}
RUN test "$(id -u www-data)" = 33 && test "$(id -g www-data)" = 33 \
    && apt-get -o Acquire::Retries=3 -o APT::Update::Error-Mode=any update \
    && apt-get -o Acquire::Retries=3 install -y --no-install-recommends mariadb-client gzip \
    && rm -rf /var/lib/apt/lists/* \
    && install -d -m 0700 -o 33 -g 33 /var/lib/rmarchiv/db-backups \
    && test -x /usr/bin/mariadb-dump && test -x /usr/bin/mariadb \
    && /usr/bin/mariadb-dump --version
