FROM php:8.3-fpm-bookworm
RUN apt-get update && apt-get install -y --no-install-recommends libicu-dev libzip-dev libpng-dev libjpeg62-turbo-dev libwebp-dev libonig-dev libsqlite3-dev supervisor \
 && docker-php-ext-configure gd --with-jpeg --with-webp && docker-php-ext-install -j2 intl mbstring pdo_sqlite pdo_mysql gd zip opcache && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /var/www/html
COPY apps/admin/ ./
COPY VERSION /etc/googol-version
RUN mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
 && composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader && php artisan filament:assets \
 && chown -R www-data:www-data storage bootstrap/cache
COPY docker/admin/entrypoint.sh /entrypoint.sh
COPY docker/admin/supervisord.conf /etc/supervisor/conf.d/blog.conf
RUN chmod +x /entrypoint.sh && printf 'upload_max_filesize=512M\npost_max_size=520M\nmemory_limit=256M\n' > /usr/local/etc/php/conf.d/blog.ini
ENTRYPOINT ["/entrypoint.sh"]
