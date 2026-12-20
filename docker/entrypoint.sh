#!/usr/bin/env bash
set -euo pipefail

cd /var/www/html

# Hugging Face Spaces defaults to port 7860 and embeds apps in an HTTPS iframe;
# Render / standard container hosts default to PORT or 8080.
if [ -n "${SPACE_ID:-}" ] || [ -n "${SPACE_HOST:-}" ]; then
    PORT="${PORT:-7860}"
    export SESSION_SECURE_COOKIE="${SESSION_SECURE_COOKIE:-true}"
    export SESSION_SAME_SITE="${SESSION_SAME_SITE:-none}"
    export SESSION_PARTITIONED_COOKIE="${SESSION_PARTITIONED_COOKIE:-true}"
    if [ -z "${APP_URL:-}" ] && [ -n "${SPACE_HOST:-}" ]; then
        export APP_URL="https://${SPACE_HOST}"
    fi
else
    PORT="${PORT:-8080}"
fi

if [ -w /etc/apache2/ports.conf ]; then
    printf "Listen %s\n" "${PORT}" > /etc/apache2/ports.conf
fi

if [ -w /etc/apache2/sites-available/000-default.conf ]; then
    sed -i -E "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf
fi

# Ensure runtime directories exist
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

export APP_NAME="${APP_NAME:-MERON ERP}"
export APP_ENV="${APP_ENV:-production}"
export APP_DEBUG="${APP_DEBUG:-false}"
export DB_CONNECTION="${DB_CONNECTION:-sqlite}"
export APP_LOCALE="${APP_LOCALE:-ckb}"
export APP_FALLBACK_LOCALE="${APP_FALLBACK_LOCALE:-en}"
export APP_TIMEZONE="${APP_TIMEZONE:-Asia/Baghdad}"
export SESSION_DRIVER="${SESSION_DRIVER:-database}"
export CACHE_STORE="${CACHE_STORE:-database}"
export QUEUE_CONNECTION="${QUEUE_CONNECTION:-sync}"
export BROADCAST_CONNECTION="${BROADCAST_CONNECTION:-log}"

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

if [ "$(id -u)" = "0" ]; then
    chown -R user:www-data storage bootstrap/cache database
fi
chmod -R 775 storage bootstrap/cache database

exec apache2-foreground
