# 1. Base Image
# NOTE: Contact Form 7 6.2.6 (pinned in compose.yaml) requires WordPress 7.1+.
# Do not downgrade this tag below 7.1 without also downgrading CONTACT_FORM_7_VERSION.
FROM wordpress:7.1.5-php8.3-apache AS php-base

# 2. Builder stage for MongoDB driver
FROM php-base AS mongodb-driver
ARG MONGODB_EXTENSION_VERSION=1.20.1
RUN set -eux; \
    apt-get update; \
    apt-get install -y --no-install-recommends $PHPIZE_DEPS libssl-dev; \
    pecl channel-update pecl.php.net; \
    pecl install mongodb-${MONGODB_EXTENSION_VERSION}; \
    docker-php-ext-enable mongodb; \
    php --ri mongodb; \
    rm -rf /var/lib/apt/lists/*

# 3. Pull WP-CLI
FROM wordpress:cli-php8.3 AS cli

# 4. Final Application Image
FROM php-base

# Copy compiled PHP extensions from builder
COPY --from=mongodb-driver /usr/local/lib/php/extensions/ /usr/local/lib/php/extensions/
RUN docker-php-ext-enable mongodb && php --ri mongodb

# Copy WP-CLI binary
COPY --from=cli /usr/local/bin/wp /usr/local/bin/wp

# Configuration files
COPY docker/php.ini /usr/local/etc/php/conf.d/portfolio.ini
COPY docker/apache.conf /etc/apache2/conf-enabled/portfolio.conf
COPY docker/wp-cli.yml /opt/portfolio/wp-cli.yml
ENV WP_CLI_CONFIG_PATH=/opt/portfolio/wp-cli.yml

# Scripts and assets (with executable permissions)
COPY --chmod=0755 scripts/bootstrap.sh scripts/seed.php /opt/portfolio/
COPY tests/assert-site.php /opt/portfolio/assert-site.php
COPY assets/ /opt/portfolio/assets/

WORKDIR /var/www/html