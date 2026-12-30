FROM php:8.4-cli

# Dependencies aur PHP extensions install karein
RUN apt-get update && apt-get install -y git unzip libzip-dev libonig-dev libxml2-dev libsqlite3-dev \
    && docker-php-ext-install pdo pdo_mysql pdo_sqlite mbstring zip

# Composer install karein
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

WORKDIR /app
COPY . .

RUN composer install --no-dev --optimize-autoloader

# SQLite database file ready karein (free hosting ke liye sabse easy)
RUN touch database/database.sqlite

EXPOSE 10000
CMD php artisan migrate --force && php artisan serve --host=0.0.0.0 --port=10000
