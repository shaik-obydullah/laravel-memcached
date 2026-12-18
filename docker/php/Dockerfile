FROM php:8.3-cli

# Laravel runtime dependencies + the Memcached PHP extension.
RUN apt-get update \
    && apt-get install -y --no-install-recommends \
        git \
        unzip \
        libmemcached-dev \
        libsasl2-dev \
        libssl-dev \
        zlib1g-dev \
        libsqlite3-dev \
        libonig-dev \
        $PHPIZE_DEPS \
    && docker-php-ext-install -j"$(nproc)" mbstring pdo_sqlite opcache \
    && yes '' | pecl install memcached \
    && docker-php-ext-enable memcached \
    && apt-get purge -y --auto-remove $PHPIZE_DEPS \
    && rm -rf /var/lib/apt/lists/* /tmp/pear

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY docker/php/entrypoint.sh /usr/local/bin/entrypoint
RUN chmod +x /usr/local/bin/entrypoint

ENTRYPOINT ["entrypoint"]
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]
