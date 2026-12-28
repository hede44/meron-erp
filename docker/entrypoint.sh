#!/usr/bin/env bash
set -euo pipefail

cd /var/www/html

PORT="${PORT:-8080}"
printf "Listen %s\n" "${PORT}" > /etc/apache2/ports.conf
cat <<EOF > /etc/apache2/sites-available/000-default.conf
<VirtualHost *:${PORT}>
    ServerName localhost
    DocumentRoot /var/www/html/public

    <Directory /var/www/html/public>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>

    <IfModule mod_deflate.c>
        AddOutputFilterByType DEFLATE text/html text/plain text/xml text/css application/javascript application/json image/svg+xml
    </IfModule>

    <IfModule mod_expires.c>
        ExpiresActive On
        ExpiresByType image/jpeg "access plus 7 days"
        ExpiresByType image/png "access plus 7 days"
        ExpiresByType image/svg+xml "access plus 7 days"
        ExpiresByType text/css "access plus 7 days"
        ExpiresByType application/javascript "access plus 7 days"
        ExpiresByType font/woff2 "access plus 30 days"
    </IfModule>

    ErrorLog \${APACHE_LOG_DIR}/error.log
    CustomLog \${APACHE_LOG_DIR}/access.log combined
</VirtualHost>
EOF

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

export APP_NAME="${APP_NAME:-MERON ERP}"
export APP_ENV="${APP_ENV:-production}"
export APP_DEBUG="${APP_DEBUG:-false}"
export DB_CONNECTION="${DB_CONNECTION:-sqlite}"
export APP_LOCALE="${APP_LOCALE:-ckb}"
export APP_FALLBACK_LOCALE="${APP_FALLBACK_LOCALE:-en}"
export APP_TIMEZONE="${APP_TIMEZONE:-Asia/Baghdad}"
export SESSION_DRIVER="${SESSION_DRIVER:-database}"
export CACHE_STORE="${CACHE_STORE:-file}"
export QUEUE_CONNECTION="${QUEUE_CONNECTION:-sync}"
export BROADCAST_CONNECTION="${BROADCAST_CONNECTION:-log}"

# Automatically detect public HTTPS URL on Railway, Render, or Koyeb when APP_URL is unset
if [ -z "${APP_URL:-}" ] && [ -n "${RAILWAY_PUBLIC_DOMAIN:-}" ]; then
    export APP_URL="https://${RAILWAY_PUBLIC_DOMAIN}"
elif [ -z "${APP_URL:-}" ] && [ -n "${RENDER_EXTERNAL_URL:-}" ]; then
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

# Public storage symlink & copy seeded product images to public storage disk
php artisan storage:link --force || true
mkdir -p storage/app/public/products
cp -f public/images/products/*.jpg storage/app/public/products/ 2>/dev/null || true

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

chown -R www-data:www-data storage bootstrap/cache database
chmod -R 775 storage bootstrap/cache database

if [ "${DB_CONNECTION}" = "sqlite" ]; then
    SQLITE_DIR="$(dirname "${DB_DATABASE}")"
    chown -R www-data:www-data "${SQLITE_DIR}"
    chmod -R 775 "${SQLITE_DIR}"
fi

rm -f /etc/apache2/mods-enabled/mpm_event.* /etc/apache2/mods-enabled/mpm_worker.*
exec apache2-foreground
