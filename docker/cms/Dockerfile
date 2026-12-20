FROM composer:2 AS vendor
WORKDIR /app
COPY packages /packages
COPY apps/cms/ .
COPY shared/php /shared/php
RUN composer install --no-interaction --prefer-dist --no-dev --no-scripts \
    && composer dump-autoload --optimize --classmap-authoritative

FROM node:22-alpine AS assets
WORKDIR /work
COPY apps/cms ./apps/cms
COPY packages ./packages
WORKDIR /work/apps/cms
RUN npm ci && npm run build

FROM php:8.2-fpm-alpine
RUN apk add --no-cache --virtual .php-ext-deps $PHPIZE_DEPS \
    icu-dev libpq-dev freetype-dev libjpeg-turbo-dev libpng-dev libwebp-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install intl opcache pdo_pgsql gd exif \
    && pecl install redis \
    && docker-php-ext-enable redis \
    && apk del .php-ext-deps \
    && apk add --no-cache icu-libs libpq freetype libjpeg-turbo libpng libwebp git bash openssh-client curl

WORKDIR /var/www/cms
COPY --from=vendor /app/vendor ./vendor
COPY apps/cms/ .
COPY --from=assets /work/apps/cms/public/build ./public/build
COPY shared/php /var/www/shared/php
RUN mkdir -p var/cache var/log var/starter var/connector var/ui && chown -R www-data:www-data var \
    && echo "error_log=/var/www/cms/var/log/php.log" > /usr/local/etc/php/conf.d/cms-error-log.ini \
    && printf '%s\n' 'upload_max_filesize=26M' 'post_max_size=100M' 'max_file_uploads=20' > /usr/local/etc/php/conf.d/cms-uploads.ini

COPY docker/cms/docker-entrypoint.sh /usr/local/bin/cms-entrypoint.sh
RUN chmod +x /usr/local/bin/cms-entrypoint.sh

EXPOSE 9000
ENTRYPOINT ["/usr/local/bin/cms-entrypoint.sh"]
CMD ["php-fpm"]
