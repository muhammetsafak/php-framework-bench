#!/bin/sh
set -e
cd /app
composer install --no-dev --optimize-autoloader --classmap-authoritative --no-progress
# CodeIgniter's documented production steps: production environment (already in
# .env) plus the shipped opcache preload file is left alone — preloading is not
# enabled for any candidate.
php spark optimize || true
mkdir -p writable/cache writable/logs writable/session writable/uploads writable/debugbar
chmod -R 777 writable
