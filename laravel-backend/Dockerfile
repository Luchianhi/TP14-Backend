FROM php:8.3-cli

RUN apt-get update \
 && apt-get install -y --no-install-recommends git unzip libsqlite3-dev \
 && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www

# Squelette Laravel 12 (SQLite par défaut, migrations exécutées automatiquement)
RUN composer create-project laravel/laravel:^12.0 app --prefer-dist --no-interaction

WORKDIR /var/www/app

# Fichiers d'instrumentation du LAB14 (service, middleware, routes, bootstrap)
COPY overlay/ ./

RUN touch database/database.sqlite \
 && php artisan migrate --force \
 && chmod -R 777 storage bootstrap/cache database

# Sessions/cache en fichiers (évite des requêtes SQL parasites) et logs JSON sur stderr
ENV SESSION_DRIVER=file \
    CACHE_STORE=file \
    LOG_CHANNEL=stderr \
    LOG_LEVEL=info \
    LOG_STDERR_FORMATTER="Monolog\\Formatter\\JsonFormatter" \
    PHP_CLI_SERVER_WORKERS=4

EXPOSE 8000
CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]
