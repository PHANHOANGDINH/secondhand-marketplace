#!/bin/sh
# Container entry: cache config from the runtime environment, then start nginx, PHP-FPM, Reverb and the scheduler.
# Migrations are not run here: the manual "migrate" job runs `php artisan migrate --force`.
set -e
cd /var/www/backend

if [ -z "$APP_KEY" ]; then
    echo "APP_KEY is not set; refusing to start." >&2
    exit 1
fi

# A mounted volume may arrive empty or owned by root.
mkdir -p storage/app/public storage/app/private storage/framework/cache/data storage/framework/sessions \
    storage/framework/views storage/logs bootstrap/cache

php artisan optimize
chown -R www-data:www-data storage bootstrap/cache

exec /usr/bin/supervisord -c /etc/supervisor/passdi.conf
