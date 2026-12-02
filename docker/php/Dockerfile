FROM php:8.2.28-fpm-alpine3.21

# Install system dependencies
RUN apk add --no-cache \
    bash \
    curl \
    libpng-dev \
    libxml2-dev \
    libzip-dev \
    oniguruma-dev \
    postgresql-dev \
    zip \
    unzip \
    git

# Install PHP extensions
RUN docker-php-ext-install \
    pcntl \
    bcmath \
    mbstring \
    pdo \
    pdo_pgsql \
    pgsql \
    xml \
    zip

RUN printf '%s\n' 'upload_max_filesize=15M' 'post_max_size=16M' > /usr/local/etc/php/conf.d/uploads.ini

# Install Composer
COPY --from=composer:2.7.9 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Create laravel project if not exists (handled by entrypoint)
COPY docker/php/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

EXPOSE 9000

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["php-fpm"]
