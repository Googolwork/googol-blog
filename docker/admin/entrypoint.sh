#!/bin/sh
set -eu
mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs storage/app/private/media /exchange/requests /exchange/results
if [ ! -s storage/app/app-key ]; then php -r 'file_put_contents("storage/app/app-key","base64:".base64_encode(random_bytes(32)));'; fi
chmod 600 storage/app/app-key
export APP_KEY="$(cat storage/app/app-key)"
if [ "$DB_CONNECTION" = "sqlite" ]; then export DB_DATABASE=/var/www/html/storage/database.sqlite; touch "$DB_DATABASE"; fi
php artisan migrate --force --no-interaction
php artisan blog:initialize
mkdir -p /admin-public/.blog-gate
touch /exchange/activation.lock
chown www-data:www-data /admin-public/.blog-gate
cp -R public/. /admin-public/
chown -R www-data:www-data storage bootstrap/cache /exchange
exec /usr/bin/supervisord -n -c /etc/supervisor/conf.d/blog.conf
