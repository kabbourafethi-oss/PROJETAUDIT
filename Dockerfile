# Image de démonstration pour Railway (ou tout hébergeur Docker) : un seul service qui sert
# l'interface React et l'API Laravel sur le même domaine (cookie Sanctum), base SQLite sur /data.
# Production complète (MySQL, Redis, Nginx, file d'attente) : voir docs/DEPLOIEMENT.md.

# --- 1. Interface React --------------------------------------------------------------
FROM node:22-alpine AS front
WORKDIR /app/frontend
COPY frontend/package.json frontend/package-lock.json ./
RUN npm ci
COPY frontend/ ./
RUN npm run build

# --- 2. API Laravel ------------------------------------------------------------------
FROM php:8.4-cli-alpine

RUN apk add --no-cache icu-dev libzip-dev libpng-dev freetype-dev libjpeg-turbo-dev sqlite-dev $PHPIZE_DEPS \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install pdo_sqlite bcmath intl zip gd pcntl opcache \
    && apk del $PHPIZE_DEPS \
    && apk add --no-cache icu-libs libzip libpng freetype libjpeg-turbo sqlite-libs poppler-utils

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app/backend
COPY backend/composer.json backend/composer.lock ./
# Dépendances de dev incluses : les seeders de démonstration utilisent les factories (Faker)
RUN composer install --no-scripts --no-autoloader --no-interaction --prefer-dist
COPY backend/ ./
RUN composer dump-autoload --optimize \
    && php artisan package:discover --ansi

# L'interface construite est servie par Laravel (fichiers de public/ + repli SPA dans routes/web.php)
COPY --from=front /app/frontend/dist/ ./public/
COPY docker/railway/start.sh /usr/local/bin/start.sh
RUN chmod +x /usr/local/bin/start.sh

ENV APP_ENV=production \
    APP_DEBUG=false \
    LOG_CHANNEL=stderr \
    DB_CONNECTION=sqlite \
    SESSION_DRIVER=database \
    SESSION_SECURE_COOKIE=true \
    CACHE_STORE=database \
    QUEUE_CONNECTION=sync \
    MAIL_MAILER=log \
    DOCUMENTS_PDFTOTEXT=/usr/bin/pdftotext \
    PHP_CLI_SERVER_WORKERS=4

EXPOSE 8080
CMD ["/usr/local/bin/start.sh"]
