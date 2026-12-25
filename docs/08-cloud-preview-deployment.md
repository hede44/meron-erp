# MERON ERP — Free Cloud Preview Deployment (No Credit Card Required)

This guide deploys the `erp/` Laravel 13 + Filament 5 application as a free HTTPS preview without keeping your local Mac running and without buying a domain name.

## Option A: Hugging Face Spaces (Recommended — $0, No Credit Card, 16 GB RAM)

Hugging Face Spaces supports Docker containers for free (`CPU Basic`: 2 vCPU, 16 GB RAM) with **no credit card required**.

1. Sign up or log in at <https://huggingface.co> (free, no credit card).
2. Open <https://huggingface.co/new-space>:
   - **Space name**: `meron-erp`
   - **License**: `mit` (or `apache-2.0`)
   - **Select the Space SDK**: **Docker** → **Blank**
   - **Visibility**: **Public** (free CPU Basic tier)
3. Click **Create Space**.
4. Push this `erp/` repository to your new Space's Git URL:
   ```bash
   cd "/Users/hedi/Desktop/Younis ERP System/erp"
   git remote add hf https://huggingface.co/spaces/<YOUR_HF_USERNAME>/meron-erp
   git push hf main
   ```
   *(When prompted for Password, paste a Hugging Face Access Token with `write` permission from <https://huggingface.co/settings/tokens>.)*
5. Wait ~3–5 minutes for the Docker build to finish.
6. Open your live HTTPS preview URL directly:
   - `https://<YOUR_HF_USERNAME>-meron-erp.hf.space/admin`
   - `https://<YOUR_HF_USERNAME>-meron-erp.hf.space/pos`

All preview defaults (`DB_CONNECTION=sqlite`, Kurdish `ckb` locale, auto-seeded catalog, `APP_URL`, iframe HTTPS cookies, and port `7860`) are configured automatically by `README.md`, `Dockerfile`, and `docker/entrypoint.sh`.

---

## Option B: Render / Koyeb (When Billing Verification Is Available)

- `render.yaml` and `Dockerfile` also support Render (`PORT=10000`) and Koyeb (`PORT=8000`) if your account supports cardless free instances or has billing verified.

---

## Demo Login Credentials (Seeded Preview)

- **Admin Panel**: `/admin` — `admin@meron.com` / `123456`
- **Cashier Only (POS)**: `/pos` — `cashier@meron.com` / `123456`

---

## Preview Limitations vs Persistent Database

- **Sleep on inactivity**: Free containers sleep when inactive and wake automatically on the next visit.
- **SQLite resets on restart/sleep**: Ephemeral container storage resets SQLite back to freshly seeded demo data whenever the container rebuilds or wakes from sleep.
- **Keeping changes saved (optional)**: Set `DB_CONNECTION=mysql` and connect a free external MySQL database (TiDB Cloud Serverless or Aiven MySQL) in the Space's **Settings → Variables and secrets**.
