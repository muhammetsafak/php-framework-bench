#!/bin/sh
set -e
cd /app
composer install --no-dev --optimize-autoloader --classmap-authoritative --no-progress
# Laravel's documented production warm-up, verbatim.
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan optimize
chmod -R 777 storage bootstrap/cache
