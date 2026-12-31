# syntax=docker/dockerfile:1.7

FROM dunglas/frankenphp:1.14.2-php8.6-alpine@sha256:8be76794609355e3f36a7774f602c4d5098d8e0a21da5c10c02bcd3987ba334d AS frankenphp-base

FROM php:8.6.1-cli-trixie@sha256:f147b01a2bd734fd4e08e17dc2d94af736910522e9e6f7a7e36b404bbfc8859a AS php-base

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_HOME=/tmp/composer \
    PATH="/var/www/html/vendor/bin:${PATH}"

WORKDIR /var/www/html

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        $PHPIZE_DEPS \
        apt \
        ca-certificates \
        curl \
        git \
        libapt-pkg7.0 \
        libbrotli1 \
        libicu-dev \
        libonig-dev \
        libpq-dev \
        libzip-dev \
        linux-libc-dev \
        unzip \
        zip \
    && dpkg --compare-versions "$(dpkg-query -W -f='${Version}' apt)" ge 3.0.4 \
    && dpkg --compare-versions "$(dpkg-query -W -f='${Version}' libbrotli1)" ge 1.1.0-2+deb13u1 \
    && dpkg --compare-versions "$(dpkg-query -W -f='${Version}' linux-libc-dev)" ge 6.12.117-1 \
    && docker-php-ext-install -j"$(nproc)" \
        bcmath \
        intl \
        mbstring \
        pcntl \
        pdo_pgsql \
        sockets \
        zip \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2.11.4@sha256:d301f89c4b4af25be5c735b80cac42e3caaa06c638006b10fa81ab39c4d92646 /usr/bin/composer /usr/local/bin/composer
COPY docker/php/conf.d/90-security.ini /usr/local/etc/php/conf.d/90-security.ini

FROM php-base AS production-vendor

ENV APP_ENV=build

COPY composer.* artisan ./
COPY app ./app
COPY bootstrap ./bootstrap
COPY config ./config
COPY database ./database
COPY routes ./routes

RUN mkdir -p \
        bootstrap/cache \
        storage/framework/cache \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs

RUN composer install \
        --no-dev \
        --prefer-dist \
        --optimize-autoloader \
        --no-interaction \
        --no-progress

# Keep this digest synchronized with the Compose vite service and XLSX parser
# so the supported upstream Node image is consistent across those builds.
FROM node:26-alpine@sha256:6bd9ab43c0ec0190ca7b2d193906cb8b7edf6e7f4afa43ddeccd6452710bffb5 AS frontend-build

WORKDIR /app

COPY package*.json vite.config.js ./
COPY resources ./resources
COPY scripts/editor-submission.test.mjs ./scripts/

RUN if [ -f package-lock.json ]; then \
      npm ci --no-audit --no-fund; \
    else \
      npm install --no-audit --no-fund; \
    fi
RUN npm run build

FROM php-base AS runtime-base

ARG APP_UID=1000
ARG APP_GID=1000

RUN if ! getent group "${APP_GID}" >/dev/null; then \
      groupadd --gid "${APP_GID}" app; \
    fi \
    && useradd --uid "${APP_UID}" --gid "${APP_GID}" --shell /bin/bash --create-home app \
    && mkdir -p /home/app/.composer/cache \
    && chown -R "${APP_UID}:${APP_GID}" /home/app/.composer

FROM runtime-base AS dev

ARG INSTALL_PCOV=0
ARG INSTALL_XDEBUG=0

RUN --mount=type=bind,source=docker/php,target=/tmp/php-config \
    --mount=type=tmpfs,target=/tmp/php-extension \
    apt-get update \
    && apt-get install -y --no-install-recommends \
        libjpeg62-turbo-dev \
        libpng-dev \
        libwebp-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" exif gd \
    && if [ "${INSTALL_PCOV}" = "1" ]; then \
      sh /tmp/php-config/install-dev-extension.sh pcov \
      && cp /tmp/php-config/conf.d/95-pcov.ini /usr/local/etc/php/conf.d/95-pcov.ini; \
    fi \
    && if [ "${INSTALL_XDEBUG}" = "1" ]; then \
      sh /tmp/php-config/install-dev-extension.sh xdebug \
      && cp /tmp/php-config/conf.d/99-xdebug.ini /usr/local/etc/php/conf.d/99-xdebug.ini; \
    fi \
    && rm -rf /var/lib/apt/lists/*

COPY --chown=app:app . /var/www/html

USER app

EXPOSE 8000

CMD ["sh", "/var/www/html/docker/start-local.sh"]

# Native raster decoding lives in a separate minimal image. It receives no
# application source, database client, credentials, or artifact storage.
FROM php:8.6.1-cli-alpine3.24@sha256:0c19c9d866d8e69bb4c5190bf48bea651487fba8bb0366d0b493a7e338e532f9 AS image-parser

# Patch the pinned base's Alpine packages with targeted minimums. Use the same
# OpenSSL, BusyBox, libxml2, and SQLite security floors as the production app.
RUN apk add --no-cache --virtual .image-parser-build-deps \
        $PHPIZE_DEPS \
        libjpeg-turbo-dev \
        libpng-dev \
    && docker-php-ext-configure gd --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" exif gd \
    && apk add --no-cache \
        "brotli-libs>=1.2.1-r0" \
        "busybox>=1.37.0-r35" \
        ca-certificates \
        "c-ares>=1.34.8-r0" \
        "curl>=8.23.0-r0" \
        "libcurl>=8.23.0-r0" \
        "libxml2>=2.13.9-r5" \
        libjpeg-turbo \
        libpng \
        "libcrypto3>=3.5.10-r0" \
        "libssl3>=3.5.10-r0" \
        "musl>=1.2.6-r3" \
        "musl-utils>=1.2.6-r3" \
        "openssl>=3.5.10-r0" \
        socat=1.8.1.3-r0 \
        "sqlite-libs>=3.54.1-r2" \
        "ssl_client>=1.37.0-r35" \
    && apk del .image-parser-build-deps

COPY image-parser /srv/image-parser

RUN addgroup -S -g 10001 image-parser \
    && adduser -S -D -H -u 10001 -G image-parser -s /sbin/nologin image-parser \
    && mkdir -p /run/artifactflow/image-parser \
    && chown image-parser:image-parser /run/artifactflow/image-parser \
    && chmod 0755 /run/artifactflow/image-parser \
    && chmod 0555 /srv/image-parser/start.sh

WORKDIR /srv/image-parser

USER image-parser

# Keep one normalization process inside the 512 MiB service cgroup. A prefork
# pool multiplies native GD decode/rotate/encode memory, and a killed child can
# leave the parent listener deceptively healthy. The healthcheck performs its
# tiny decode/re-encode in a separate CLI process, so a long normalization cannot
# starve it. Scale with separate parser containers and memory limits instead.
HEALTHCHECK --interval=10s --timeout=3s --start-period=5s --retries=3 \
    CMD ["php", "/srv/image-parser/healthcheck.php"]

CMD ["/srv/image-parser/start.sh"]

# Verify the shipped binary and exercise internal TLS in an isolated build stage.
FROM golang:1.27.5-alpine3.24@sha256:73ccbb50bd7aee45389a12248d61e76f144a841429551fd6208201b535b09868 AS go-toolchain
FROM frankenphp-base AS frankenphp-security-check
RUN --network=none --mount=type=bind,from=go-toolchain,source=/usr/local/go,target=/opt/go \
    --mount=type=bind,source=docx-processor/frankenphp-security,target=/opt/artifactflow-frankenphp-security \
    --mount=type=tmpfs,target=/tmp \
    PATH="/opt/go/bin:$PATH" GOTOOLCHAIN=local sh /opt/artifactflow-frankenphp-security/verify.sh

FROM frankenphp-base AS production

COPY --from=frankenphp-security-check /frankenphp-build-info.txt /usr/local/share/licenses/artifactflow-frankenphp/build-info.txt

# The base image is pinned by digest, which freezes the OS packages it shipped.
# Rather than a blanket `apk upgrade`, patch only packages Trivy flags. The
# minimum-version constraint below intentionally permits a later patched Alpine
# revision, so this layer is not byte-for-byte reproducible from the base digest
# alone; the release image digest, SBOM, and provenance identify the exact output.
# Current apk minimums: c-ares CVE-2026-33630 is fixed in 1.34.8-r0;
# OpenSSL CVE-2026-124709 and CVE-2026-107494 are fixed by 3.5.10-r0;
# BusyBox CVE-2026-124747 is fixed in 1.38.0-r12 on Alpine 3.25;
# PostgreSQL client library findings against 18.4-r0 are fixed in 18.5-r0;
# Brotli CVE-2026-111497 is fixed in 1.2.1-r0;
# curl/libcurl CVE-2026-92392 is fixed in 8.23.0-r0;
# libxml2 CVE-2026-11979 is fixed in 2.13.9-r5;
# SQLite CVE-2026-154739 and CVE-2026-154740 are fixed in 3.54.1-r2.
RUN setcap cap_net_bind_service=+ep /usr/local/bin/frankenphp \
    && apk add --no-cache \
        "brotli-libs>=1.2.1-r0" \
        "busybox>=1.38.0-r12" \
        "c-ares>=1.34.8-r0" \
        "curl>=8.23.0-r0" \
        "libcrypto3>=3.5.10-r0" \
        "libcurl>=8.23.0-r0" \
        "libecpg>=18.5-r0" \
        "libpq>=18.5-r0" \
        "libssl3>=3.5.10-r0" \
        "libxml2>=2.13.9-r5" \
        "musl>=1.2.6-r3" \
        "musl-utils>=1.2.6-r3" \
        "openssl>=3.5.10-r0" \
        "sqlite-libs>=3.54.1-r2" \
        "ssl_client>=1.38.0-r12"

RUN install-php-extensions \
    bcmath \
    intl \
    mbstring \
    pcntl \
    pdo_pgsql \
    sockets \
    zip

ENV APP_ENV=production \
    APP_DEBUG=false

WORKDIR /var/www/html

COPY artisan composer.json ./
COPY LICENSE THIRD_PARTY_NOTICES.md ./
COPY app ./app
COPY bootstrap ./bootstrap
COPY config ./config
COPY database ./database
COPY docker/Caddyfile docker/Caddyfile.security-errors docker/healthcheck-app.sh docker/start-production.sh docker/start-worker.sh docker/start-scheduler.sh ./docker/
COPY public ./public
COPY resources/views ./resources/views
COPY resources/js/artifact-preview-guard.js ./resources/js/artifact-preview-guard.js
COPY routes ./routes
COPY --from=production-vendor /var/www/html/vendor /var/www/html/vendor
COPY --from=frontend-build /app/public/build /var/www/html/public/build
COPY docker/php/conf.d/90-security.ini /usr/local/etc/php/conf.d/90-security.ini

RUN mkdir -p \
        /var/www/html/bootstrap/cache \
        /var/www/html/storage/app/private_artifacts \
        /var/www/html/storage/app/public \
        /var/www/html/storage/framework/cache \
        /var/www/html/storage/framework/sessions \
        /var/www/html/storage/framework/testing \
        /var/www/html/storage/framework/views \
        /var/www/html/storage/logs \
    && ln -sfn /var/www/html/storage/app/public /var/www/html/public/storage \
    && chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache

VOLUME ["/var/www/html/storage/app"]

USER www-data

EXPOSE 8080

HEALTHCHECK --interval=30s --timeout=5s --start-period=25s --retries=3 \
    CMD /bin/sh -c 'PORT="${PORT:-8080}" /var/www/html/docker/healthcheck-app.sh'

CMD ["sh", "/var/www/html/docker/start-production.sh"]
