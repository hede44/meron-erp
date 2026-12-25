# syntax=docker/dockerfile:1

FROM php:8.4-apache-bookworm AS php_base

RUN apt-get update && apt-get install -y --no-install-recommends \
    git \
    unzip \
    libpng-dev \
    libjpeg62-turbo-dev \
    libfreetype6-dev \
    libicu-dev \
    libonig-dev \
    libxml2-dev \
    libzip-dev \
    libsqlite3-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j"$(nproc)" \
        bcmath \
        gd \
        intl \
        mbstring \
        opcache \
        pdo_mysql \
        pdo_sqlite \
        xml \
        zip \
    && rm -f /etc/apache2/mods-enabled/mpm_event.* /etc/apache2/mods-enabled/mpm_worker.* \
    && a2enmod mpm_prefork rewrite headers deflate expires \
    && rm -rf /var/lib/apt/lists/*

COPY docker/vhost.conf /etc/apache2/sites-available/000-default.conf

RUN { \
    echo 'memory_limit = 256M'; \
    echo 'upload_max_filesize = 20M'; \
    echo 'post_max_size = 24M'; \
    echo 'date.timezone = Asia/Baghdad'; \
    echo 'opcache.enable = 1'; \
    echo 'opcache.memory_consumption = 128'; \
    echo 'opcache.validate_timestamps = 0'; \
} > /usr/local/etc/php/conf.d/meron.ini

WORKDIR /var/www/html

FROM php_base AS composer_stage

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

ENV COMPOSER_ALLOW_SUPERUSER=1

COPY . .

RUN mkdir -p \
    storage/app/public \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache \
    && composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader \
    && php artisan filament:assets

FROM node:22-bookworm-slim AS vite_stage

WORKDIR /var/www/html

COPY --from=composer_stage /var/www/html/package.json ./
COPY --from=composer_stage /var/www/html/vite.config.js ./
COPY --from=composer_stage /var/www/html/resources ./resources
COPY --from=composer_stage /var/www/html/vendor/laravel/framework/src/Illuminate/Pagination/resources/views ./vendor/laravel/framework/src/Illuminate/Pagination/resources/views

RUN npm install --no-audit --no-fund && npm run build

FROM php_base AS runtime

COPY --from=composer_stage /var/www/html /var/www/html
COPY --from=vite_stage /var/www/html/public/build /var/www/html/public/build

COPY docker/entrypoint.sh /usr/local/bin/meron-entrypoint
RUN chmod +x /usr/local/bin/meron-entrypoint

EXPOSE 8080

ENTRYPOINT ["meron-entrypoint"]
