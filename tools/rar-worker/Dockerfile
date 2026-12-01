FROM ubuntu:24.04
RUN apt-get -o Acquire::Retries=0 -o Acquire::http::Timeout=15 -o APT::Update::Error-Mode=any update \
    && apt-get -o Acquire::Retries=0 -o Acquire::http::Timeout=15 install -y --no-install-recommends python3 python3-libarchive-c \
    && dpkg-query -W python3 python3-libarchive-c libarchive13t64 \
    && rm -rf /var/lib/apt/lists/*
ENV PYTHONDONTWRITEBYTECODE=1 PYTHONUNBUFFERED=1 LANG=C.UTF-8
WORKDIR /worker
COPY convert.py test_convert.py /worker/
USER 65534:65534
ENTRYPOINT ["/usr/bin/python3", "/worker/convert.py"]
