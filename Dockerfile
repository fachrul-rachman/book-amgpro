# syntax=docker/dockerfile:1
# One image for app, queue and scheduler (target "app"); Nginx is a separate small image (target "web").
# Base images are pinned by digest. To upgrade: pull the new tag, copy the digest from `docker image inspect`, rebuild, re-run audits.
ARG PHP_CLI=php:8.4-cli-alpine@sha256:d64c04fbee7a93c48226fe40380b5e121856d90739dadb7c74574f9995338700
ARG PHP_FPM=php:8.4-fpm-alpine@sha256:c0e41e0c856bf97b2e749f40a804031ce938d0d496c4c7d91ad416d993172826
ARG COMPOSER=composer:2@sha256:5b2137f112f939a92788ceb5e55f54859d9dbf467a44037cf7760bdda949f365
ARG NGINX=nginx:stable-alpine@sha256:8eb04fe3b385090e9aa02961f77398ad09b6bf33ab07f6669a5bb7acce22c0d3

FROM ${COMPOSER} AS composer

# ---- build: PHP dependencies + compiled assets. Node exists only in this stage. ----
# (The Wayfinder Vite plugin runs `php artisan`, so PHP and Node live together here.)
FROM ${PHP_CLI} AS build
RUN apk add --no-cache nodejs npm unzip
COPY --from=composer /usr/bin/composer /usr/bin/composer
WORKDIR /app

COPY composer.json composer.lock ./
# gd and zip are installed in the runtime image below; this stage only copies vendor/ and compiles assets, so it does not need them.
RUN composer install --no-dev --prefer-dist --no-interaction --no-progress --no-scripts --no-autoloader \
    --ignore-platform-req=ext-gd --ignore-platform-req=ext-zip

COPY package.json package-lock.json ./
RUN npm ci

COPY . .
RUN composer dump-autoload --no-dev --optimize --no-interaction \
    && npm run build \
    && rm -rf node_modules

# ---- app: PHP-FPM runtime (also runs queue worker and scheduler) ----
FROM ${PHP_FPM} AS app
# apk upgrade: pick up Alpine security fixes released after the pinned base image was built.
RUN apk upgrade --no-cache \
    && apk add --no-cache libpq libjpeg-turbo libpng libwebp libzip \
    && apk add --no-cache --virtual .build-deps libpq-dev libjpeg-turbo-dev libpng-dev libwebp-dev libzip-dev $PHPIZE_DEPS \
    && docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install pdo_pgsql opcache pcntl gd exif zip \
    && apk del .build-deps \
    && cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY docker/php.ini "$PHP_INI_DIR/conf.d/99-app.ini"
COPY docker/php-fpm.conf /usr/local/etc/php-fpm.d/zz-app.conf
ENV PHP_FPM_MAX_CHILDREN=12

WORKDIR /var/www/html
COPY --from=build --chown=www-data:www-data /app /var/www/html
RUN mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

# ---- web: Nginx serving static files and passing PHP to the app container ----
FROM ${NGINX} AS web
RUN apk upgrade --no-cache
COPY docker/nginx.conf /etc/nginx/conf.d/default.conf
COPY docker/nginx-maintenance.conf /etc/nginx/snippets/amgpro-maintenance.conf
COPY docker/maintenance.html /var/www/book-amgpro-maintenance/maintenance.html
COPY --from=build /app/public /var/www/html/public
