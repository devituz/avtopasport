# syntax=docker/dockerfile:1.7
#
# AvtoPasport — multi-stage image (ARCHITECTURE §10).
#   target dev  : php-fpm 8.4 + composer, kod bind-mount qilinadi (docker-compose.yml)
#   target prod : composer --no-dev + vite build + opcache prod  -> ghcr.io/devituz/avtopasport:<sha>
#   target web  : nginx + public/ (statik fayllar prod image'dan)
# Rol entrypoint'da ROLE env bilan tanlanadi: app | web | queue | scheduler | migrate.

ARG PHP_VERSION=8.4
ARG NODE_VERSION=22
ARG NGINX_VERSION=1.27

# ---------------------------------------------------------------------------
# base: php-fpm + kengaytmalar + konfiguratsiya + entrypoint
# ---------------------------------------------------------------------------
FROM php:${PHP_VERSION}-fpm-alpine AS base

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/

RUN set -eux; \
    apk add --no-cache fcgi tini; \
    install-php-extensions pdo_pgsql pgsql redis intl gd zip exif pcntl opcache bcmath

WORKDIR /var/www/html

ENV PHP_OPCACHE_VALIDATE_TIMESTAMPS=0 \
    ROLE=app

COPY docker/php/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/php/opcache.ini /usr/local/etc/php/conf.d/zz-opcache.ini
COPY docker/php/fpm-pool.conf /usr/local/etc/php-fpm.d/zzz-app.conf
COPY --chmod=0755 docker/entrypoint.sh /usr/local/bin/entrypoint.sh
COPY --chmod=0755 docker/php/healthcheck.sh /usr/local/bin/healthcheck.sh

EXPOSE 9000
ENTRYPOINT ["/sbin/tini", "--", "/usr/local/bin/entrypoint.sh"]

# ---------------------------------------------------------------------------
# dev: composer + git/unzip, www-data UID/GID host'ga moslanadi, opcache kodni kuzatadi
# ---------------------------------------------------------------------------
FROM base AS dev

ARG UID=1000
ARG GID=1000

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

RUN set -eux; \
    apk add --no-cache git unzip shadow; \
    groupmod -o -g "${GID}" www-data; \
    usermod -o -u "${UID}" -g "${GID}" www-data; \
    apk del shadow

ENV PHP_OPCACHE_VALIDATE_TIMESTAMPS=1 \
    COMPOSER_HOME=/tmp/composer

USER www-data

# ---------------------------------------------------------------------------
# vendor: production composer dependency'lari (kod nusxasidan oldin — kesh uchun)
# ---------------------------------------------------------------------------
FROM base AS vendor

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV COMPOSER_HOME=/tmp/composer

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress

# ---------------------------------------------------------------------------
# assets: vite build (public/build)
# ---------------------------------------------------------------------------
FROM node:${NODE_VERSION}-alpine AS assets

WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund

COPY . .
# Ziggy / Filament theme manbalari vendor ichida bo'lishi mumkin
COPY --from=vendor /var/www/html/vendor ./vendor
RUN npm run build

# ---------------------------------------------------------------------------
# prod: to'liq ilova, opcache prod (validate_timestamps=0), www-data
# ---------------------------------------------------------------------------
FROM base AS prod

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
ENV APP_ENV=production \
    APP_DEBUG=false \
    COMPOSER_HOME=/tmp/composer

COPY --chown=www-data:www-data --from=vendor /var/www/html/vendor ./vendor
COPY --chown=www-data:www-data . .
COPY --chown=www-data:www-data --from=assets /app/public/build ./public/build

RUN set -eux; \
    rm -f public/hot .env; \
    mkdir -p storage/app/public storage/app/private/evidence storage/framework/cache/data storage/framework/sessions \
             storage/framework/views storage/logs bootstrap/cache; \
    composer dump-autoload --no-dev --optimize --no-interaction --no-scripts; \
    php artisan package:discover --ansi; \
    php artisan filament:assets --ansi; \
    rm -f bootstrap/cache/*.php.tmp; \
    chown -R www-data:www-data storage bootstrap/cache public; \
    rm /usr/bin/composer

USER www-data

HEALTHCHECK --interval=15s --timeout=5s --start-period=30s --retries=3 \
    CMD ["/usr/local/bin/healthcheck.sh"]

# ---------------------------------------------------------------------------
# web: nginx, statik fayllar shu image'dan; php so'rovlari app:9000 ga
# ---------------------------------------------------------------------------
FROM nginx:${NGINX_VERSION}-alpine AS web

ENV ROLE=web
RUN apk add --no-cache tini && rm -f /etc/nginx/conf.d/default.conf
COPY docker/nginx/default.conf /etc/nginx/conf.d/app.conf
COPY --chmod=0755 docker/entrypoint.sh /usr/local/bin/entrypoint.sh
COPY --from=prod /var/www/html/public /var/www/html/public

EXPOSE 80
HEALTHCHECK --interval=15s --timeout=5s --start-period=10s --retries=3 \
    CMD wget -q -O /dev/null http://127.0.0.1/nginx-health || exit 1
ENTRYPOINT ["/sbin/tini", "--", "/usr/local/bin/entrypoint.sh"]
