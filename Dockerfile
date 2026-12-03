# Образ WordPress + PHP-расширение mongodb + WP-CLI.
# Базовый образ — официальный wordpress (Debian-based, apache).

FROM wordpress:php8.3-apache

ARG DEBIAN_FRONTEND=noninteractive

# 1. PECL-расширение mongodb для PHP (низкоуровневый драйвер)
RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends \
        autoconf gcc g++ make pkg-config re2c file \
        zlib1g-dev libssl-dev curl; \
    pecl install mongodb; \
    docker-php-ext-enable mongodb; \
    apt-get purge -y --auto-remove \
        autoconf gcc g++ make pkg-config re2c file \
        zlib1g-dev libssl-dev; \
    rm -rf /var/lib/apt/lists/*

# 2. Высокоуровневая PHP-библиотека mongodb/mongodb (класс MongoDB\Client).
#    ВАЖНО: библиотека должна быть той же мажорной линии, что и расширение:
#      библиотека 2.x (сейчас 2.5.2) требует ext-mongodb ^2.5,
#      библиотека 1.x (сейчас 1.21.6) требует ext-mongodb ^1.21.
#    pecl ставит последнюю линию (2.x) — поэтому библиотека тоже ^2.5.
#    Если при сборке composer пишет «ext-mongodb has the wrong version» —
#    значит, линии разъехались: зафиксируйте расширение (pecl install
#    mongodb-<версия нужной линии>) и поднимите MONGODB_PHPLIB_VERSION.
ARG MONGODB_PHPLIB_VERSION=^2.5
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
RUN set -eux; \
    mkdir -p /opt/mongodb-phplib; \
    cd /opt/mongodb-phplib; \
    composer require "mongodb/mongodb:${MONGODB_PHPLIB_VERSION}" --no-interaction --no-progress --no-scripts; \
    composer clear-cache

# 3. WP-CLI — нужен скрипту scripts/wp-setup.sh
RUN set -eux; \
    curl -fsSL https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar -o /usr/local/bin/wp; \
    chmod +x /usr/local/bin/wp; \
    wp --allow-root --version
