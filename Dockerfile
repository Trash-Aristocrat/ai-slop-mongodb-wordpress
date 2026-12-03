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

# 2. Высокоуровневая PHP-библиотека mongodb/mongodb (класс MongoDB\Client)
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
RUN set -eux; \
    mkdir -p /opt/mongodb-phplib; \
    cd /opt/mongodb-phplib; \
    composer require mongodb/mongodb:^1.20 --no-interaction --no-progress --no-scripts; \
    composer clear-cache

# 3. WP-CLI — нужен скрипту scripts/wp-setup.sh
RUN set -eux; \
    curl -fsSL https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar -o /usr/local/bin/wp; \
    chmod +x /usr/local/bin/wp; \
    wp --allow-root --version
