ARG PHP_VERSION=8.5.13
ARG PHP_DIGEST=sha256:b339335d5afbf13a15433bfb93fc3030942c7f922b512fe4dd2341854c825daa
ARG COMPOSER_VERSION=2.10.2
ARG COMPOSER_DIGEST=sha256:5946476338742b200bb9ff88f8be56275ddae4b3949c72305cb0dbf10cfcb760

FROM composer:${COMPOSER_VERSION}@${COMPOSER_DIGEST} AS composer

FROM php:${PHP_VERSION}-fpm-bookworm@${PHP_DIGEST} AS php-base

ARG REDIS_EXTENSION_VERSION=6.3.0

ENV COMPOSER_ALLOW_SUPERUSER=1 \
    COMPOSER_HOME=/tmp/composer \
    PATH="/var/www/backend/vendor/bin:${PATH}"

RUN apt-get update \
    && DEBIAN_FRONTEND=noninteractive apt-get upgrade -y \
    && apt-get install -y --no-install-recommends \
        $PHPIZE_DEPS \
        ca-certificates \
        curl \
        git \
        libfcgi-bin \
        libfreetype6-dev \
        libicu-dev \
        libjpeg62-turbo-dev \
        libpng-dev \
        libpq-dev \
        libzip-dev \
        unzip \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" \
        bcmath \
        gd \
        intl \
        pcntl \
        pdo_pgsql \
        sockets \
        zip \
    && pecl install "redis-${REDIS_EXTENSION_VERSION}" \
    && docker-php-ext-enable redis \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/* /tmp/pear

# The pinned PHP image ships SQLite statically; fail the build if that contract changes.
RUN php -r "exit(extension_loaded('pdo_sqlite') && extension_loaded('sqlite3') ? 0 : 1);"

COPY --from=composer /usr/bin/composer /usr/local/bin/composer
COPY docker/php/php.ini /usr/local/etc/php/conf.d/99-delo-hub.ini
COPY docker/php/zz-delo-hub.conf /usr/local/etc/php-fpm.d/zz-delo-hub.conf

WORKDIR /var/www/backend

RUN mkdir -p /var/www/backend/vendor \
    && chown -R www-data:www-data /var/www/backend

FROM php-base AS development

COPY --chmod=755 docker/php/entrypoint.sh /usr/local/bin/delo-hub-entrypoint

STOPSIGNAL SIGQUIT

ENTRYPOINT ["delo-hub-entrypoint"]
CMD ["php-fpm", "-F"]

FROM php-base AS production-build

ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    RUN_MIGRATIONS=0 \
    RUN_SEEDERS=0

COPY docker/php/php.production.ini /usr/local/etc/php/conf.d/zz-delo-hub-production.ini

COPY backend/ ./

RUN composer install \
        --no-dev \
        --no-interaction \
        --prefer-dist \
        --no-progress \
        --classmap-authoritative \
        --no-scripts \
    && php artisan package:discover --ansi \
    && install -d -m 0775 \
        storage/app/private \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/testing \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

FROM php:${PHP_VERSION}-fpm-bookworm@${PHP_DIGEST} AS production

ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    RUN_MIGRATIONS=0 \
    RUN_SEEDERS=0

RUN apt-get update \
    && DEBIAN_FRONTEND=noninteractive apt-get upgrade -y \
    && apt-get install -y --no-install-recommends \
        ca-certificates \
        libfcgi-bin \
        libfreetype6 \
        libicu72 \
        libjpeg62-turbo \
        libpng16-16 \
        libpq5 \
        libzip4 \
    && apt-get purge -y --auto-remove $PHPIZE_DEPS curl linux-libc-dev \
    && apt-get clean \
    && rm -rf /var/lib/apt/lists/* \
    && rm -f \
        /usr/local/bin/pear \
        /usr/local/bin/peardev \
        /usr/local/bin/pecl \
        /usr/local/bin/php-config \
        /usr/local/bin/phpize \
        /usr/local/bin/docker-php-ext-configure \
        /usr/local/bin/docker-php-ext-enable \
        /usr/local/bin/docker-php-ext-install \
        /usr/local/bin/docker-php-source

COPY --from=production-build /usr/local/lib/php/extensions/ /usr/local/lib/php/extensions/
COPY --from=production-build /usr/local/etc/php/conf.d/ /usr/local/etc/php/conf.d/
COPY docker/php/zz-delo-hub.conf /usr/local/etc/php-fpm.d/zz-delo-hub.conf

WORKDIR /var/www/backend

COPY --from=production-build --chown=www-data:www-data /var/www/backend/ ./

RUN php -r "foreach (['bcmath', 'gd', 'intl', 'pcntl', 'pdo_pgsql', 'redis', 'sockets', 'zip'] as \$extension) { if (! extension_loaded(\$extension)) { fwrite(STDERR, \"Missing PHP extension: {\$extension}\\n\"); exit(1); } }" \
    && install -d -o www-data -g www-data -m 0775 \
        storage/app/private \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/testing \
        storage/framework/views \
        storage/logs \
        bootstrap/cache

COPY --chmod=755 docker/php/production-entrypoint.sh /usr/local/bin/delo-hub-production-entrypoint

USER www-data

STOPSIGNAL SIGQUIT

ENTRYPOINT ["delo-hub-production-entrypoint"]
CMD ["php-fpm", "-F"]
