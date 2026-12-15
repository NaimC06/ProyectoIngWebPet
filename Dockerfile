FROM php:8.4-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip libicu-dev \
    && docker-php-ext-install -j2 intl \
    && a2enmod rewrite \
    && printf 'session.cookie_secure=1\nsession.cookie_httponly=1\nsession.cookie_samesite=Lax\n' > /usr/local/etc/php/conf.d/render-session.ini \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer
WORKDIR /app

COPY . /app
RUN mkdir -p var/cache var/log \
    && composer install --no-dev --no-interaction --no-progress --prefer-dist --no-scripts --optimize-autoloader \
    && APP_ENV=prod APP_DEBUG=0 APP_SECRET=asset-build-only CORE_DATA_MODE=real DATABASE_URL=sqlite:///:memory: php bin/console importmap:install --no-interaction \
    && APP_ENV=prod APP_DEBUG=0 APP_SECRET=asset-build-only CORE_DATA_MODE=real DATABASE_URL=sqlite:///:memory: php bin/console asset-map:compile --no-interaction \
    && chown -R www-data:www-data /app/var \
    && chmod +x /app/docker/render-start.sh

COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf

ENV APP_ENV=prod \
    APP_DEBUG=0 \
    CORE_DATA_MODE=demo \
    DATABASE_URL=sqlite:////app/var/core_demo.db \
    SYMFONY_TRUSTED_PROXIES=127.0.0.1,10.0.0.0/8,172.16.0.0/12,192.168.0.0/16 \
    SYMFONY_TRUSTED_HEADERS=x-forwarded-proto

EXPOSE 10000
CMD ["/app/docker/render-start.sh"]
