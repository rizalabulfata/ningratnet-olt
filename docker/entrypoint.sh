#!/usr/bin/env bash
set -euo pipefail

cd /var/www/html

mkdir -p storage/framework/cache storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache

wait_for_tcp() {
    local host="$1"
    local port="$2"
    local label="$3"
    echo "Waiting for ${label} (${host}:${port})..."
    for _ in $(seq 1 60); do
        if php -r "\$fp = @fsockopen('${host}', ${port}, \$e, \$s, 2); if (\$fp) { fclose(\$fp); exit(0); } exit(1);"; then
            echo "${label} is ready."
            return 0
        fi
        sleep 2
    done
    echo "Timed out waiting for ${label}." >&2
    exit 1
}

wait_for_tcp "${DB_HOST:-mysql}" "${DB_PORT:-3306}" "MySQL"
wait_for_tcp "${REDIS_HOST:-redis}" "${REDIS_PORT:-6379}" "Redis"

ROLE="${CONTAINER_ROLE:-app}"

if [ "$ROLE" = "app" ]; then
    if [ -d /var/www/html/public-dist ]; then
        cp -a /var/www/html/public-dist/. /var/www/html/public/
    fi
    php artisan migrate --force --no-interaction
    php artisan db:seed --force --no-interaction
    php artisan optimize:clear
    php artisan config:cache
    php artisan route:cache
    php artisan view:cache
    exec php-fpm
elif [ "$ROLE" = "horizon" ]; then
    php artisan optimize:clear
    php artisan config:cache
    exec php artisan horizon
elif [ "$ROLE" = "scheduler" ]; then
    php artisan optimize:clear
    php artisan config:cache
    exec php artisan schedule:work
else
    exec "$@"
fi
