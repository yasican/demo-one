FROM php:8.2-cli-alpine

RUN apk add --no-cache postgresql-dev libpq unzip git oniguruma-dev libzip-dev \
    && docker-php-ext-install pdo_pgsql pgsql mysqli pdo_mysql mbstring zip

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress

COPY . .

COPY docker/php.ini /usr/local/etc/php/conf.d/zz-custom.ini

RUN chmod +x docker/entrypoint.sh

EXPOSE 8080 8081

CMD ["docker/entrypoint.sh"]
