FROM php:8.4-fpm-alpine

RUN apk add --no-cache icu-dev libzip-dev libpng-dev freetype-dev libjpeg-turbo-dev oniguruma-dev $PHPIZE_DEPS \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install pdo_mysql bcmath intl zip gd mbstring opcache pcntl \
    && pecl install redis && docker-php-ext-enable redis \
    && apk del $PHPIZE_DEPS

# Lecture OCR locale des documents (phase 10) : pdftotext (PDF numériques) et Tesseract (images)
RUN apk add --no-cache poppler-utils tesseract-ocr tesseract-ocr-data-fra tesseract-ocr-data-ara

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/backend
