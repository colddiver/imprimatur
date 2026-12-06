# syntax=docker/dockerfile:1
#
# Imprimatur: one image for CI, development and the TrueNAS app.
#
#   assets  Node: tests the admin's WYSIWYG editor (Markdown round trips) and bundles it, with the
#           contact form's spam-check widget. Only the bundles are copied into `app`; no Node ships.
#   base    OS packages, PHP extensions and Composer. Shared by everything below.
#   test    base + dev dependencies + the code. CI runs `composer check` in it, so the tests run
#           on exactly the PHP that ships.
#   app     base + production dependencies + the code + the editor bundle + nginx/PHP-FPM/
#           supervisord config. This is what ships, and it stays last so a plain
#           `docker build .` produces it.
#
# The public theme needs no build: Bootstrap's precompiled CSS, customized with custom properties.

# ── The editor bundle ────────────────────────────────────────────────────────────────────────
FROM node:24.22.3-trixie-slim AS assets
WORKDIR /build/editor
COPY editor/package.json editor/package-lock.json ./
RUN --mount=type=cache,id=imprimatur-npm,target=/root/.npm npm ci --no-audit --no-fund
COPY editor/ ./
# The round-trip tests guard every page: a failing one fails the image.
RUN npm test && npm run build

FROM php:8.5.13-fpm-trixie AS base

# nginx and supervisord run the two processes; curl is for the HEALTHCHECK. The -dev packages
# are what the extensions build against. pdo_sqlite is built into the official image;
# pdo_mysql and pdo_pgsql are here so switching DATABASE_URL never needs a new image.
RUN apt-get update && apt-get install -y --no-install-recommends \
        nginx \
        supervisor \
        curl \
        unzip \
        libicu-dev \
        libpng-dev \
        libjpeg62-turbo-dev \
        libfreetype6-dev \
        libwebp-dev \
        libavif-dev \
        libpq-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp --with-avif \
    && docker-php-ext-install -j"$(nproc)" exif gd intl pcntl pdo_mysql pdo_pgsql \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV COMPOSER_CACHE_DIR=/tmp/composer-cache \
    COMPOSER_MAX_PARALLEL_HTTP=6 \
    COMPOSER_NO_INTERACTION=1 \
    COMPOSER_ALLOW_SUPERUSER=1

WORKDIR /app

# ── The image CI tests in ────────────────────────────────────────────────────────────────────
FROM base AS test
COPY composer.json composer.lock ./
RUN --mount=type=cache,id=imprimatur-composer,target=/tmp/composer-cache \
    composer install --no-scripts --no-autoloader --prefer-dist
COPY . .
RUN composer dump-autoload && chmod 0755 bin/cake
CMD ["composer", "check"]

# ── The image that ships ─────────────────────────────────────────────────────────────────────
FROM base AS app

# The release this image is, e.g. 0.1.0. Passed by the release workflow.
ARG APP_VERSION=dev

# Everything is configured by environment variables; these are the container's defaults.
# DATA_DIR is the one volume. TMP and logs live in /tmp, so the rest of the filesystem can be
# read-only. Logs go to stderr so TrueNAS shows them.
ENV APP_VERSION=${APP_VERSION} \
    DEBUG=false \
    DATA_DIR=/data \
    TMP_DIR=/tmp/imprimatur \
    LOGS_DIR=/tmp/imprimatur/logs \
    LOG_TO_STDERR=true

COPY docker/php.ini /usr/local/etc/php/conf.d/zz-imprimatur.ini
COPY docker/php-fpm.conf /usr/local/etc/php-fpm.d/zzz-imprimatur.conf
COPY docker/nginx.conf /etc/nginx/nginx.conf
COPY docker/nginx-door.conf /etc/nginx/imprimatur-door.conf
COPY docker/supervisord.conf /etc/supervisor/imprimatur.conf
COPY docker/entrypoint.sh /usr/local/bin/imprimatur-entrypoint

# Dependencies before the code, so a code change reuses this layer.
COPY composer.json composer.lock ./
RUN --mount=type=cache,id=imprimatur-composer,target=/tmp/composer-cache \
    composer install --no-dev --no-scripts --no-autoloader --prefer-dist

COPY . .

# Executable bits are set explicitly: a clean checkout doesn't guarantee them (an earlier app shipped
# an entrypoint that died on a non-executable bin/cake). The code is owned by root and already
# world-readable as copied, so the app can run as any UID and can't modify itself; no recursive
# chmod, which rewrote every file into a new layer and was the slowest step of the build. /data is
# world-writable only as a fallback when no volume is mounted; the entrypoint warns about that case.
COPY --from=assets /build/webroot/js/admin/editor/ webroot/js/admin/editor/
COPY --from=assets /build/webroot/js/site/ webroot/js/site/

RUN composer dump-autoload --no-dev --optimize \
    && rm -f config/app_local.php \
    && chmod 0755 bin/cake /usr/local/bin/imprimatur-entrypoint \
    && mkdir -p /data && chmod 0777 /data \
    && ln -sfn /data/cache/site webroot/_cache \
    && ln -sfn /data/media/public webroot/m \
    && ln -sfn /data/cache/maps webroot/_map \
    && rm -f /usr/bin/composer

# TrueNAS apps run as 568:568 ("apps"). Any other UID works too.
USER 568:568

EXPOSE 8080 8081
VOLUME ["/data"]

HEALTHCHECK --interval=30s --timeout=5s --start-period=30s --retries=3 \
    CMD curl -fsS http://127.0.0.1:8080/healthz >/dev/null || exit 1

ENTRYPOINT ["/usr/local/bin/imprimatur-entrypoint"]
CMD ["supervisord", "-c", "/etc/supervisor/imprimatur.conf"]
