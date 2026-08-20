#!/bin/sh
set -e
cd /app
composer install --no-dev --optimize-autoloader --classmap-authoritative --no-progress --ignore-platform-req=php
# Laminas's production caches: the merged config and module map caches are
# already enabled in config/application.config.php; they are written on the
# first request, which the harness's warm-up phase covers.
mkdir -p data/cache && chmod -R 777 data
