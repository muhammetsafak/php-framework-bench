#!/bin/sh
set -e
cd /app
composer install --no-dev --optimize-autoloader --classmap-authoritative --no-progress
# Yii2's document root is `web/`; nginx points at /app/public for every
# candidate, so link the two rather than special-case the server config.
ln -sfn /app/web /app/public
mkdir -p runtime/cache web/assets && chmod -R 777 runtime web/assets
