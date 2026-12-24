# Serveur en ligne : PHP, Laravel et la lecture des bordereaux (Tesseract en français)
FROM dunglas/frankenphp:1-php8.4

RUN apt-get update \
    && apt-get install -y --no-install-recommends tesseract-ocr tesseract-ocr-fra unzip \
    && rm -rf /var/lib/apt/lists/* \
    && install-php-extensions pdo_mysql gd zip opcache
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY docker/php.ini /usr/local/etc/php/conf.d/gestion.ini

WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction
COPY . .
RUN composer dump-autoload --optimize --no-dev && chmod +x docker/demarrer.sh

# Les secrets (APP_KEY, DB_*, ADMIN_*) se règlent chez l'hébergeur, jamais ici
ENV APP_ENV=production APP_DEBUG=false DB_CONNECTION=mysql LOG_CHANNEL=stderr SERVER_NAME=:8000
EXPOSE 8000
CMD ["docker/demarrer.sh"]
