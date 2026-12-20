# MERON ERP — Free Cloud Preview Deployment (GitHub + Render / Koyeb)

This guide deploys the `erp/` Laravel 13 + Filament 5 application as a standalone HTTPS cloud preview without keeping your local Mac running and without buying a domain name.

## Included Deployment Files

- `Dockerfile`: PHP 8.4 + Apache (`mod_rewrite`, `bcmath`, `intl`, `pdo_mysql`, `pdo_sqlite`, `gd`, `mbstring`, `xml`, `zip`, `opcache`), Composer `--no-dev`, Filament assets (`php artisan filament:assets`), and Vite 8 production build on Node 22.
- `.dockerignore`: Keeps local `vendor/`, `node_modules/`, `.env`, SQLite files, logs, and tests out of the container image.
- `docker/vhost.conf`: Apache VirtualHost pointing to `/var/www/html/public` with `.htaccess` support (`AllowOverride All`).
- `docker/entrypoint.sh`: Dynamically binds `$PORT`, initializes SQLite if selected, links storage, runs `migrate --force` and idempotent `db:seed --force`, best-effort fetches the DinarLive exchange rate, caches config/routes/views/Filament, and starts Apache.
- `render.yaml`: One-click Render Blueprint (`plan: free`, `runtime: docker`, `DB_CONNECTION=sqlite`, Kurdish `ckb` default, auto-generated `APP_KEY`, `/up` healthcheck).

---

## Step 1: Push `erp/` to a GitHub Repository

The workspace root contains unrelated Filament framework source files, while the MERON ERP app lives inside `erp/`. Initialize a dedicated Git repository inside `erp/` and push it to GitHub:

```bash
cd "/Users/hedi/Desktop/Younis ERP System/erp"
git init
git add .
git commit -m "Initial commit: MERON Meat Market ERP & POS"
git branch -M main
git remote add origin https://github.com/<YOUR_GITHUB_USERNAME>/meron-erp.git
git push -u origin main
```

---

## Step 2: Deploy Free Preview on Render (Recommended)

1. Sign in at <https://render.com> using your GitHub account.
2. Click **New +** -> **Blueprint** (or **Web Service**) and select your `meron-erp` GitHub repository.
   - If using **Blueprint**, Render reads `render.yaml` automatically and configures every environment variable for you.
   - If using **Web Service** manually:
     - **Runtime**: `Docker`
     - **Instance Type**: `Free`
     - **Health Check Path**: `/up`
     - **Environment Variables**:
       - `APP_ENV=production`
       - `APP_DEBUG=false`
       - `APP_KEY=` *(click Generate)*
       - `APP_LOCALE=ckb`
       - `DB_CONNECTION=sqlite`
       - `DB_DATABASE=/var/www/html/database/database.sqlite`
       - `SESSION_DRIVER=database`
       - `SESSION_SECURE_COOKIE=true`
       - `CACHE_STORE=database`
       - `QUEUE_CONNECTION=sync`
3. Wait for the first Docker build to finish (~3–5 minutes).
4. Open your free HTTPS URL, e.g. `https://meron-erp-preview.onrender.com/admin`.

### Alternative: Koyeb Free Tier

1. Sign in at <https://app.koyeb.com> with GitHub.
2. **Create Service** -> **GitHub** -> select `meron-erp` -> **Builder: Dockerfile** -> **Free** instance.
3. Add the same environment variables listed above (`APP_KEY`, `DB_CONNECTION=sqlite`, `DB_DATABASE=/var/www/html/database/database.sqlite`, `SESSION_SECURE_COOKIE=true`, `APP_LOCALE=ckb`).
4. Open `https://<your-app>.koyeb.app/admin`.

---

## Demo Login Credentials (Seeded Preview)

- **Admin Panel**: `/admin`
- **POS Screen**: `/pos`
- **Email**: `admin@younis-meat.local`
- **Password**: `ChangeMe123!`

---

## Preview Limitations vs Persistent Database

- **Sleep on inactivity**: Free Render/Koyeb services spin down after ~15 minutes with no visitors and take ~30–45 seconds to wake on the first visit.
- **SQLite resets on sleep/redeploy**: Because free containers have ephemeral storage, any test sales or purchases entered during a SQLite preview reset cleanly to fresh seeded demo data whenever the container restarts.
- **Keeping changes saved (optional)**: Create a free managed database on **TiDB Cloud Serverless** or **Aiven MySQL** and update `DB_CONNECTION=mysql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD` in the Render/Koyeb environment settings.
