# syntax=docker/dockerfile:1

# builds core-api, insights-api and worker (--build-arg SERVICE=... and --target api or worker)

ARG PHP_VERSION=8.4

# stage 1: lint the php so syntax errors fail the build
FROM php:${PHP_VERSION}-cli-alpine AS builder
ARG SERVICE
WORKDIR /src
COPY shared/ ./shared/
COPY ${SERVICE}/ ./app/
RUN find . -name '*.php' | xargs -n1 php -l


# stage 2: php-fpm + extensions + the code
FROM php:${PHP_VERSION}-fpm-alpine AS base

LABEL org.opencontainers.image.authors="Riley Rushton" \
      org.opencontainers.image.source="https://github.com/rileyrushton05/housesplit"

# pdo_mysql for mariadb, phpredis for redis
RUN docker-php-ext-install pdo_mysql \
    && apk add --no-cache --virtual .build-deps $PHPIZE_DEPS \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && pecl clear-cache \
    && apk del .build-deps

# production php.ini so errors go to the log, not the response
RUN mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

# shown in /health so you can see a rolling update happen
ARG APP_VERSION=dev
ENV APP_VERSION=${APP_VERSION}

WORKDIR /var/www/html
COPY --from=builder /src/shared ./shared
COPY --from=builder /src/app ./


# core-api and insights-api
FROM base AS api

EXPOSE 9000
CMD ["php-fpm", "-F"]

# healthy if it can reach the db and redis
HEALTHCHECK --start-period=10s --interval=15s --timeout=5s --retries=3 \
    CMD php /var/www/html/shared/healthcheck.php


# worker
FROM base AS worker

USER www-data
CMD ["php", "/var/www/html/worker.php"]

# healthy if the worker loop is still running
HEALTHCHECK --start-period=10s --interval=30s --timeout=5s --retries=3 \
    CMD php /var/www/html/healthcheck.php
