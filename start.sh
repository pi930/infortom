#!/bin/bash

chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache

php artisan migrate --force || true
if [ "${BOOTSTRAP_ADMIN:-false}" = "true" ]; then
    php artisan db:seed --class=AdminUserSeeder --force || exit 1
fi

php-fpm -D
exec caddy run --config /etc/caddy/Caddyfile --adapter caddyfile