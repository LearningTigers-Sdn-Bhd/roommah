FROM node:22-bookworm-slim AS node
FROM composer:2 AS composer
FROM php:8.5-fpm-bookworm

RUN apt-get update && apt-get install -y --no-install-recommends \
        ca-certificates git nginx supervisor unzip libpq-dev libicu-dev \
        libzip-dev libpng-dev libjpeg62-turbo-dev libfreetype6-dev libwebp-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j2 bcmath exif gd intl pcntl pdo_pgsql zip \
    && pecl install redis && docker-php-ext-enable redis \
    && rm /etc/nginx/sites-enabled/default \
    && apt-get clean

COPY --from=node /usr/local/bin/node /usr/local/bin/node
COPY --from=node /usr/local/lib/node_modules/npm /usr/local/lib/node_modules/npm
RUN ln -s ../lib/node_modules/npm/bin/npm-cli.js /usr/local/bin/npm
COPY --from=composer /usr/bin/composer /usr/local/bin/composer
COPY nginx.conf /etc/nginx/conf.d/roommah.conf
COPY php.ini /usr/local/etc/php/conf.d/roommah.ini
COPY pool.conf /usr/local/etc/php-fpm.d/zz-roommah.conf
COPY supervisor.conf /etc/roommah-supervisor.conf
WORKDIR /srv/roommah
ARG ROOMMAH_TRUSTED_PROXY
RUN php -r 'if (!filter_var(getenv("ROOMMAH_TRUSTED_PROXY"), FILTER_VALIDATE_IP)) exit(1);' \
    && sed -i "s/192.0.2.1/$ROOMMAH_TRUSTED_PROXY/" /etc/nginx/conf.d/roommah.conf \
    && useradd --create-home --groups www-data deploy \
    && nginx -t && php-fpm -t
EXPOSE 8080
STOPSIGNAL SIGTERM
CMD ["/usr/bin/supervisord", "-n", "-c", "/etc/roommah-supervisor.conf"]
