# syntax=docker/dockerfile:1
# Base images are pinned by tag AND digest: the tag documents intent, the
# digest makes builds reproducible. Dependabot proposes updates to both.

# ---- base: PHP-FPM with only the extensions the app needs ----------------
# OPcache is built into PHP since 8.5. The 8.6 image no longer bundles
# mbstring, which the validator needs (character-accurate length checks).
FROM php:8.6-fpm-alpine@sha256:c4b07d9447585a52c9a8436ef86b416be68c9ba69cc6cfc174ad5a274be76499 AS base
# $PHPIZE_DEPS is a space-separated package list: word splitting is intended.
# apk upgrade pulls Alpine security fixes published after the base image was
# built (Trivy gates on fixable HIGH/CRITICAL CVEs).
# hadolint ignore=SC2086
RUN apk upgrade --no-cache \
 && apk add --no-cache libpq oniguruma \
 && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS postgresql-dev oniguruma-dev \
 && docker-php-ext-install -j"$(nproc)" pdo_pgsql mbstring \
 && apk del .build-deps
COPY docker/php/conf.d/zz-app.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/php/fpm/zz-app.conf /usr/local/etc/php-fpm.d/zz-app.conf
WORKDIR /var/www/app

FROM composer:2@sha256:d301f89c4b4af25be5c735b80cac42e3caaa06c638006b10fa81ab39c4d92646 AS composer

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
# Numeric uid:gid (www-data in the Alpine PHP image) so runtimes can verify non-root.
USER 82:82
CMD ["composer", "test"]

# ---- runtime: what ships -------------------------------------------------
FROM base AS runtime
LABEL org.opencontainers.image.source="https://github.com/masa0520/azure-devops-platform-lab" \
      org.opencontainers.image.licenses="MIT" \
      org.opencontainers.image.title="adpl-api" \
      org.opencontainers.image.description="Azure DevOps Platform Lab sample API (php-fpm)"
COPY --from=deps --chown=root:root /var/www/app /var/www/app
# The project licence: MIT asks for its notice to travel with every copy.
# LICENSE sits at the repository root, outside this build context, so
# builds pass the root in as the named context "project-root" (Makefile,
# compose.yaml; the root .dockerignore lets only LICENSE through). Without
# it Docker looks for an image called project-root instead, which normally
# fails the build; `make scan-images` (CI and release) also checks that the
# shipped file is byte-identical to LICENSE, so a wrong source cannot ship.
# hadolint ignore=DL3022
COPY --from=project-root LICENSE /usr/share/licenses/adpl/LICENSE
# Numeric uid:gid (www-data in the Alpine PHP image) so runtimes can verify non-root.
USER 82:82
EXPOSE 9000
CMD ["php-fpm", "--nodaemonize"]
