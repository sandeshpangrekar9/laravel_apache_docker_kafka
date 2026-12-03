# Start with PHP 8.4 and Apache already included.
FROM php:8.4-apache

# Install operating-system tools and PHP extensions used by Laravel.
RUN apt-get update && apt-get install -y \
    git \
    unzip \
    libzip-dev \
    libonig-dev \
    libicu-dev \
    libpng-dev \
    libjpeg62-turbo-dev \
    libfreetype6-dev \
    librdkafka-dev \
    $PHPIZE_DEPS \
    && pecl install rdkafka \
    && docker-php-ext-enable rdkafka \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) \
        pdo_mysql \
        mysqli \
        mbstring \
        bcmath \
        exif \
        pcntl \
        zip \
        intl \
        gd \
    && a2enmod rewrite \
    && rm -rf /var/lib/apt/lists/*

# Copy Composer into this image from the official Composer image.
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

# Add the custom PHP settings for this project.
COPY docker/php/php.ini /usr/local/etc/php/conf.d/custom.ini

# Copy the Apache configuration that serves Laravel from its public folder.
COPY docker/apache/000-default.conf /etc/apache2/sites-available/000-default.conf

# The project files are mounted into this folder by docker-compose.yml.
WORKDIR /var/www/html

# Apache listens on port 80 inside the container.
EXPOSE 80