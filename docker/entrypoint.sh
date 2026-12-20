#!/usr/bin/env bash
set -euo pipefail

cd /var/www/html

PORT="${PORT:-8080}"
printf "Listen %s\n" "${PORT}" > /etc/apache2/ports.conf
sed -i -E "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

# Ensure runtime directories exist and are writable by Apache (www-data)
mkdir -p \
    storage/app/public \
    storage/app/mpdf-temp \
    storage/app/erp-exports \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache \
    database

# Generate an ephemeral APP_KEY if none was injected via environment variables
if [ -z "${APP_KEY:-}" ]; then
    export APP_KEY="base64:$(php -r 'echo base64_encode(random_bytes(32));')"
fi

export DB_CONNECTION="${DB_CONNECTION:-sqlite}"
export APP_LOCALE="${APP_LOCALE:-ckb}"
export APP_TIMEZONE="${APP_TIMEZONE:-Asia/Baghdad}"
export QUEUE_CONNECTION="${QUEUE_CONNECTION:-sync}"

# Automatically detect public HTTPS URL on Render or Koyeb when APP_URL is unset
if [ -z "${APP_URL:-}" ] && [ -n "${RENDER_EXTERNAL_URL:-}" ]; then
    export APP_URL="${RENDER_EXTERNAL_URL}"
elif [ -z "${APP_URL:-}" ] && [ -n "${KOYEB_PUBLIC_DOMAIN:-}" ]; then
    export APP_URL="https://${KOYEB_PUBLIC_DOMAIN}"
fi

# Initialize SQLite database file cleanly when using SQLite preview mode
if [ "${DB_CONNECTION}" = "sqlite" ]; then
    export DB_DATABASE="${DB_DATABASE:-/var/www/html/database/database.sqlite}"
    mkdir -p "$(dirname "${DB_DATABASE}")"
    touch "${DB_DATABASE}"
fi

# Public storage symlink (best-effort)
php artisan storage:link --force || true

# Run schema migrations (idempotent)
php artisan migrate --force

# Seed initial demo catalog, roles, accounts, and admin user (idempotent seeders)
if [ "${AUTO_SEED:-true}" = "true" ]; then
    php artisan db:seed --force
fi

# Fetch initial DinarLive USD/IQD rate without failing container boot if offline
if [ "${AUTO_REFRESH_EXCHANGE_RATE:-true}" = "true" ]; then
    php artisan exchange-rates:refresh || true
fi

# Cache framework configuration, routes, views, and Filament components
php artisan optimize
php artisan filament:optimize || true

# Set permissions so SQLite WAL/journal, logs, cache, and mPDF temp files are writable
chown -R www-data:www-data storage bootstrap/cache database
chmod -R 775 storage bootstrap/cache database

exec apache2-foreground
