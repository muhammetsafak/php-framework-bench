#!/bin/sh
# Fetch each candidate's official skeleton at its latest stable release, on the
# shared PHP 8.4 image, so version resolution sees the real platform.
set -e
cd /work/apps
export COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_NO_INTERACTION=1 COMPOSER_MEMORY_LIMIT=-1

try() {
  name="$1"; shift
  echo "=== $name ==="
  if "$@" > "/work/apps/.scaffold-$name.log" 2>&1; then
    echo "OK $name"
  else
    echo "FAIL $name — tail:"
    tail -20 "/work/apps/.scaffold-$name.log"
  fi
}

try laravel     composer create-project laravel/laravel laravel --no-progress
try symfony     composer create-project symfony/skeleton symfony --no-progress
try codeigniter composer create-project codeigniter4/appstarter codeigniter --no-progress
try yii2        composer create-project yiisoft/yii2-app-basic yii2 --no-progress
try laminas     composer create-project laminas/laminas-mvc-skeleton laminas --no-progress
