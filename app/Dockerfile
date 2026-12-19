# syntax=docker/dockerfile:1
# Base images are pinned by digest in milestone 2 (Dependabot keeps them current).

ARG PHP_VERSION=8.6

# ---- base: PHP-FPM with only the extensions the app needs ----------------
# OPcache is built into PHP since 8.5. The 8.6 image no longer bundles
# mbstring, which the validator needs (character-accurate length checks).
FROM php:${PHP_VERSION}-fpm-alpine AS base
RUN apk add --no-cache libpq oniguruma \
 && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS postgresql-dev oniguruma-dev \
 && docker-php-ext-install -j"$(nproc)" pdo_pgsql mbstring \
 && apk del .build-deps
COPY docker/php/conf.d/zz-app.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/php/fpm/zz-app.conf /usr/local/etc/php-fpm.d/zz-app.conf
WORKDIR /var/www/app

FROM composer:2 AS composer

# ---- deps: production dependencies only ---------------------------------
FROM base AS deps
COPY --from=composer /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress
COPY bin/ bin/
COPY migrations/ migrations/
COPY public/ public/
COPY src/ src/
RUN composer dump-autoload --no-dev --classmap-authoritative --no-interaction

# ---- dev: adds dev dependencies and tests (used by `make test`) ----------
FROM base AS dev
RUN echo "opcache.validate_timestamps = 1" > /usr/local/etc/php/conf.d/zz-dev.ini
COPY --from=composer /usr/bin/composer /usr/bin/composer
COPY composer.json composer.lock ./
RUN composer install --prefer-dist --no-interaction --no-progress --no-scripts
COPY . .
RUN composer dump-autoload --no-interaction \
 && chown -R www-data:www-data /var/www/app
ENV COMPOSER_HOME=/tmp/composer
USER www-data
CMD ["composer", "test"]

# ---- runtime: what ships -------------------------------------------------
FROM base AS runtime
COPY --from=deps --chown=root:root /var/www/app /var/www/app
USER www-data
EXPOSE 9000
CMD ["php-fpm", "--nodaemonize"]
