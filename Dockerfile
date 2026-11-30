FROM wordpress:7.1.5-php8.3-apache AS php-base

FROM php-base AS mongodb-driver
ARG MONGODB_EXTENSION_VERSION=2.5.9
RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends $PHPIZE_DEPS libssl-dev; \
    pecl channel-update pecl.php.net; \
    pear clear-cache; \
    pecl install mongodb-2.5.9; \
    docker-php-ext-enable mongodb; \
    php --ri mongodb

FROM wordpress:cli-php8.3 AS cli
FROM php-base
# PHP 8.3 uses this extension ABI. Build dependencies stay in the builder stage.
COPY --from=mongodb-driver /usr/local/lib/php/extensions/no-debug-non-zts-20230831/mongodb.so /usr/local/lib/php/extensions/no-debug-non-zts-20230831/mongodb.so
RUN docker-php-ext-enable mongodb && php --ri mongodb
COPY --from=cli /usr/local/bin/wp /usr/local/bin/wp
COPY docker/php.ini /usr/local/etc/php/conf.d/portfolio.ini
COPY docker/apache.conf /etc/apache2/conf-enabled/portfolio.conf
COPY docker/wp-cli.yml /opt/portfolio/wp-cli.yml
ENV WP_CLI_CONFIG_PATH=/opt/portfolio/wp-cli.yml
COPY scripts/bootstrap.sh scripts/seed.php /opt/portfolio/
COPY tests/assert-site.php /opt/portfolio/assert-site.php
COPY assets/ /opt/portfolio/assets/
WORKDIR /var/www/html
