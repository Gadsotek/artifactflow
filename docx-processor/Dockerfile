# syntax=docker/dockerfile:1.7

FROM dunglas/frankenphp:1.14.2-php8.6-alpine@sha256:8be76794609355e3f36a7774f602c4d5098d8e0a21da5c10c02bcd3987ba334d AS frankenphp-base

# Verify the same FrankenPHP binary as the app image before packaging DOCX.
FROM golang:1.27.5-alpine3.24@sha256:73ccbb50bd7aee45389a12248d61e76f144a841429551fd6208201b535b09868 AS go-toolchain
FROM frankenphp-base AS frankenphp-security-check
RUN --network=none --mount=type=bind,from=go-toolchain,source=/usr/local/go,target=/opt/go \
    --mount=type=bind,source=frankenphp-security,target=/opt/artifactflow-frankenphp-security \
    --mount=type=tmpfs,target=/tmp \
    PATH="/opt/go/bin:$PATH" GOTOOLCHAIN=local sh /opt/artifactflow-frankenphp-security/verify.sh

FROM frankenphp-base AS production

ENV HOME=/tmp \
    LANG=C.UTF-8 \
    LC_ALL=C.UTF-8

COPY --from=frankenphp-security-check /frankenphp-build-info.txt /usr/local/share/licenses/artifactflow-frankenphp/build-info.txt

# The processor listens on a Unix socket and runs with all capabilities dropped.
RUN setcap -r /usr/local/bin/frankenphp \
    && apk add --no-cache \
        "brotli-libs>=1.2.1-r0" \
        "busybox>=1.38.0-r12" \
        ca-certificates=20261020-r0 \
        "c-ares>=1.34.8-r0" \
        "curl>=8.23.0-r0" \
        font-dejavu=2.37-r6 \
        font-liberation=2.1.5-r2 \
        "libcrypto3>=3.5.10-r0" \
        "libcurl>=8.23.0-r0" \
        libreoffice-writer=25.8.7.3-r5 \
        "libssl3>=3.5.10-r0" \
        "libxml2>=2.13.9-r5" \
        "musl>=1.2.6-r3" \
        "musl-utils>=1.2.6-r3" \
        "openssl>=3.5.10-r0" \
        "sqlite-libs>=3.54.1-r1" \
        "ssl_client>=1.38.0-r12" \
        tzdata=2026f-r0 \
        util-linux=2.42.4-r3 \
    && addgroup -S -g 10004 docx-processor \
    && adduser -S -D -H -u 10004 -G docx-processor -s /sbin/nologin docx-processor \
    && mkdir -p /srv/docx-processor /run/artifactflow/docx-processor \
    && chown docx-processor:docx-processor /run/artifactflow/docx-processor

RUN install-php-extensions \
    pcntl \
    zip

COPY src /srv/docx-processor/src
COPY public /srv/docx-processor/public
COPY start.sh healthcheck.php Caddyfile /srv/docx-processor/
COPY docx-processor.ini /usr/local/etc/php/conf.d/99-docx-processor.ini

RUN chmod 0444 /srv/docx-processor/src/DocxProcessor.php /srv/docx-processor/public/index.php \
    && chmod 0444 /srv/docx-processor/Caddyfile /usr/local/etc/php/conf.d/99-docx-processor.ini \
    && chmod 0555 /srv/docx-processor/start.sh /srv/docx-processor/healthcheck.php

USER docx-processor

HEALTHCHECK --interval=30s --timeout=15s --start-period=10s --retries=3 \
    CMD ["php", "/srv/docx-processor/healthcheck.php"]

CMD ["/srv/docx-processor/start.sh"]
