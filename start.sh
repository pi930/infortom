#!/bin/bash
set -e

chown -R www-data:www-data /var/www/html/storage /var/www/html/bootstrap/cache

php artisan migrate --force


php-fpm -D
exec caddy run --config /etc/caddy/Caddyfile --adapter caddyfile
