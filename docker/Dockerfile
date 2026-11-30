# =============================================================================
#  TALVIS — production image, built from source
#
#    docker build -f docker/Dockerfile -t talvis:latest .
#
#  Published multi-arch (amd64 + arm64) as ghcr.io/at2software/talvis.
# =============================================================================

FROM --platform=$BUILDPLATFORM node:22-alpine AS frontend

WORKDIR /app

COPY frontend/package.json frontend/package-lock.json ./
RUN npm ci --legacy-peer-deps --no-audit --no-fund

COPY frontend/ .

RUN node scripts/generate-model-registry.js \
    && npx ng build --configuration=production,en \
    && mv dist/talvis/browser/en /tmp/en \
    && npx ng build --configuration=production,de \
    && mv /tmp/en dist/talvis/browser/en


FROM --platform=$BUILDPLATFORM composer:2 AS vendor

WORKDIR /app

COPY backend/ .

RUN composer install --no-dev --optimize-autoloader --no-interaction --no-scripts \
        --ignore-platform-reqs --no-progress --quiet


FROM php:8.4-fpm-alpine

ARG VERSION=dev

RUN apk add --no-cache \
        nginx supervisor \
        ca-certificates curl openssl \
        mariadb-client \
        libzip libpng libxml2 oniguruma icu-libs libwebp \
    && apk add --no-cache --virtual .build-deps \
        libzip-dev libpng-dev libxml2-dev oniguruma-dev icu-dev curl-dev libwebp-dev \
    && docker-php-ext-configure gd --with-webp \
    && docker-php-ext-install -j"$(nproc)" \
        pdo_mysql zip gd xml mbstring bcmath intl opcache curl pcntl \
    && apk del .build-deps \
    && printf '[www]\nuser = nginx\ngroup = nginx\n' > /usr/local/etc/php-fpm.d/zzz-talvis.conf \
    && mkdir -p /var/log/supervisor

WORKDIR /var/www/backend

COPY --chown=nginx:nginx --from=vendor /app .

RUN mkdir -p \
        storage/app/public \
        storage/framework/cache \
        storage/framework/sessions \
        storage/framework/views \
        storage/framework/testing \
        storage/logs \
        bootstrap/cache \
    && chown -R nginx:nginx storage bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache

COPY --from=frontend /app/dist/talvis/browser /var/www/frontend

COPY docker/nginx.conf        /etc/nginx/nginx.conf
COPY docker/supervisord.conf  /etc/supervisor/conf.d/supervisord.conf
COPY docker/entrypoint.sh     /entrypoint.sh
RUN sed -i 's/\r$//' /entrypoint.sh && chmod +x /entrypoint.sh

ENV TALVIS_VERSION=$VERSION

EXPOSE 3200 8000

VOLUME ["/var/www/backend/storage"]

HEALTHCHECK --interval=30s --timeout=5s --start-period=120s --retries=3 \
    CMD curl -fsS -o /dev/null http://127.0.0.1:3200/en/ || exit 1

ENTRYPOINT ["/entrypoint.sh"]
