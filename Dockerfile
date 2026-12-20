# syntax=docker/dockerfile:1.7

# ---------- Stage 1: Composer install ----------
# Run Composer on the same PHP 8.6 runtime as the final stage so the generated
# platform check and package discovery match the shipped PHP version.
FROM php:8.6.0-cli-alpine AS vendor
COPY --from=composer:2.11.4 /usr/bin/composer /usr/bin/composer

WORKDIR /app
COPY composer.json composer.lock* ./
RUN composer install \
        --no-dev \
        --no-scripts \
        --no-autoloader \
        --no-interaction \
        --prefer-dist \
        --no-security-blocking

# Copy the rest of the source so the autoloader can be generated
COPY . .

# Ensure Laravel's writable directories exist before any artisan command runs
# (they may be empty in git and stripped from the build context).
RUN mkdir -p \
        bootstrap/cache \
        storage/app/public \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/framework/testing \
        storage/logs \
    && chmod -R ug+rwX bootstrap/cache storage

RUN composer dump-autoload --optimize --no-dev


# ---------- Stage 2: Tailwind CSS build ----------
FROM node:26-alpine AS assets

WORKDIR /app
COPY package.json package-lock.json* ./
RUN npm ci --no-audit --no-fund
COPY resources/css ./resources/css
COPY resources/views ./resources/views
COPY app ./app
RUN npx @tailwindcss/cli -i ./resources/css/app.css -o ./public/css/app.css --minify


# ---------- Stage 3: Runtime ----------
# PHP 8.6.0 is the current stable release (and includes the fixes for
# CVE-2026-109618 / GHSA-w8hw-w9fx-j79w and CVE-2026-109619 /
# GHSA-6wmf-4rv5-p3rp landed in 8.5.12 and earlier supported branches).
# Fail the build if the resolved base image is older than this floor.
FROM php:8.6.0-fpm-alpine AS runtime

# Fail the build if the resolved base image is older than the patched release.
RUN php -r 'exit(version_compare(PHP_VERSION, "8.6.0", ">=") ? 0 : 1);'

ENV APP_ENV=production \
    APP_DEBUG=false \
    COMPOSER_ALLOW_SUPERUSER=1

# NOTE: OPcache is compiled statically into the PHP 8.6 binary (there is no
# modules/opcache.so), so it must NOT be passed to docker-php-ext-install.
# It is tuned through build/php/php.ini and can be checked with
# `php --ri 'Zend OPcache'`.
RUN set -eux; \
    apk add --no-cache \
        nginx \
        supervisor \
        mariadb-client \
        bash \
        tzdata \
        icu-dev \
        libzip-dev \
        oniguruma-dev \
        libpng-dev \
        libjpeg-turbo-dev \
        libwebp-dev \
        libavif-dev \
        freetype-dev; \
    apk add --no-cache --virtual .build-deps \
        $PHPIZE_DEPS \
        autoconf \
        g++ \
        make; \
    docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp --with-avif; \
    docker-php-ext-install -j"$(nproc)" \
        pdo_mysql \
        bcmath \
        intl \
        mbstring \
        zip \
        gd \
        exif; \
    apk del .build-deps; \
    mkdir -p /run/nginx /var/log/supervisor

# PHP / FPM / nginx / supervisord configs (baked from /build)
COPY build/php/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY build/php/www.conf /usr/local/etc/php-fpm.d/zz-www.conf
COPY build/nginx/default.conf /etc/nginx/http.d/default.conf
COPY build/supervisord.conf /etc/supervisord.conf
COPY build/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

# Application
WORKDIR /var/www/html
COPY --from=vendor /app /var/www/html
COPY --from=assets /app/public/css/app.css /var/www/html/public/css/app.css

RUN set -eux; \
    chown -R www-data:www-data /var/www/html; \
    find /var/www/html/storage -type d -exec chmod 775 {} +; \
    find /var/www/html/bootstrap/cache -type d -exec chmod 775 {} +

EXPOSE 80

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["/usr/bin/supervisord", "-c", "/etc/supervisord.conf"]

HEALTHCHECK --interval=30s --timeout=5s --start-period=20s --retries=3 \
    CMD wget -qO- http://127.0.0.1/healthz >/dev/null 2>&1 || exit 1
