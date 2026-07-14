#!/bin/sh
set -eu

umask 002
cd /var/www/backend

if [ ! -f composer.json ] || [ ! -f artisan ]; then
    echo "DeloHub backend files are missing from /var/www/backend." >&2
    exit 1
fi

if [ "${RUN_COMPOSER_INSTALL:-1}" = "1" ]; then
    composer install --no-interaction --prefer-dist --no-progress
elif [ ! -f vendor/autoload.php ]; then
    echo "Backend dependencies are missing; start the backend service before auxiliary workers." >&2
    exit 1
fi

if [ "${RUN_APP_PREPARE:-1}" = "1" ]; then
    install -d -m 0775 \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/testing \
        storage/framework/views \
        storage/logs \
        bootstrap/cache

    chown -R www-data:www-data storage bootstrap/cache vendor 2>/dev/null || true

    if [ ! -e public/storage ]; then
        php artisan storage:link --no-interaction >/dev/null 2>&1 || true
    fi
fi

if [ "${RUN_MIGRATIONS:-0}" = "1" ]; then
    php artisan migrate --force --no-interaction
fi

if [ "${RUN_SEEDERS:-0}" = "1" ]; then
    php artisan db:seed --class=DatabaseSeeder --force --no-interaction
fi

exec docker-php-entrypoint "$@"
