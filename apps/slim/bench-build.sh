#!/bin/sh
set -e
cd /app
composer install --no-dev --optimize-autoloader --classmap-authoritative --no-progress
mkdir -p var && chmod -R 777 var
