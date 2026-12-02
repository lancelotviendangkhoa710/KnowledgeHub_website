FROM php:8.3-fpm-bookworm

RUN apt-get update \
    && apt-get install -y --no-install-recommends \
       git unzip libpq-dev libzip-dev libonig-dev \
    && docker-php-ext-install -j2 pcntl bcmath mbstring pdo_pgsql zip opcache \
    && rm -rf /var/lib/apt/lists/*

RUN printf '%s\n' \
    'upload_max_filesize=15M' \
    'post_max_size=16M' \
    'opcache.enable=1' \
    > /usr/local/etc/php/conf.d/production.ini

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

COPY backend/composer.json backend/composer.lock ./
RUN composer install --no-dev --no-interaction \
    --prefer-dist --no-progress --no-scripts --optimize-autoloader

COPY backend/ .
COPY database/ ./database/

RUN mkdir -p storage/app/private/notebooks \
    storage/framework/cache/data storage/framework/sessions \
    storage/framework/views storage/logs bootstrap/cache \
    && rm -f bootstrap/cache/config.php \
    && composer dump-autoload --no-dev --optimize --no-scripts \
    && chown -R www-data:www-data storage bootstrap/cache

USER www-data

CMD ["sh", "-c", "php artisan package:discover --ansi && php artisan config:cache && exec php-fpm -F"]
