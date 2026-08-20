# Shared runtime for the candidates that do NOT need Phalcon.
#
# ext-mysqli is here because CodeIgniter 4 has no PDO driver: its MySQL support
# is MySQLi only. Every candidate therefore carries both drivers, so the
# extension set stays identical.
#
# The original plan was one image with one extension set for all seven, so that
# "framework" stayed the single variable. That turned out to be impossible:
# Phalcon requires ext-psr, and ext-psr makes Symfony fatal on PHP 8.4
# (`Declaration of Symfony\Component\Cache\CacheItem::expiresAt() must be
# compatible with PsrExt\Cache\CacheItemInterface::expiresAt()`), because the C
# extension declares the PSR interfaces without the parameter types the
# userland packages use. So the extension set forks in exactly one place and it
# is written down here and in the report — see docker/phalcon.Dockerfile.
FROM php:8.4.24-fpm-bookworm

COPY --from=mlocati/php-extension-installer:latest /usr/bin/install-php-extensions /usr/local/bin/

RUN install-php-extensions \
      opcache \
      pdo_mysql \
      mysqli \
      intl \
      mbstring \
      zip \
      bcmath \
 && rm -rf /tmp/*

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

COPY docker/opcache.ini /usr/local/etc/php/conf.d/00-bench-opcache.ini
COPY docker/php.ini     /usr/local/etc/php/conf.d/01-bench-php.ini
COPY docker/www.conf    /usr/local/etc/php-fpm.d/zz-bench.conf

WORKDIR /app
