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
    && a2enmod rewrite headers \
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

RUN useradd -m -u 1000 -G www-data user \
    && sed -i 's/export APACHE_RUN_USER=www-data/export APACHE_RUN_USER=user/' /etc/apache2/envvars \
    && sed -i 's/export APACHE_RUN_GROUP=www-data/export APACHE_RUN_GROUP=user/' /etc/apache2/envvars \
    && mkdir -p /var/run/apache2 /var/lock/apache2 /var/log/apache2

COPY --from=composer_stage /var/www/html /var/www/html
COPY --from=vite_stage /var/www/html/public/build /var/www/html/public/build

COPY docker/entrypoint.sh /usr/local/bin/meron-entrypoint
RUN chmod +x /usr/local/bin/meron-entrypoint \
    && mkdir -p \
        storage/app/public \
        storage/app/mpdf-temp \
        storage/app/erp-exports \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
        database \
    && chown -Rh 1000:1000 \
        /var/www/html/storage \
        /var/www/html/bootstrap/cache \
        /var/www/html/database \
        /var/www/html/public \
        /etc/apache2/ports.conf \
        /etc/apache2/sites-available/000-default.conf \
        /var/run/apache2 \
        /var/lock/apache2 \
        /var/log/apache2 \
    && chmod -R 775 \
        /var/www/html/storage \
        /var/www/html/bootstrap/cache \
        /var/www/html/database \
        /var/www/html/public

USER 1000

EXPOSE 7860 8080

ENTRYPOINT ["meron-entrypoint"]
