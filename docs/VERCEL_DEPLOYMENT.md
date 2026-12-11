# SplitMate — Vercel Deployment Guide

SplitMate can run on **Vercel** using the community PHP runtime (`vercel-php@0.7.4`, PHP 8.3) configured in [vercel.json](file:///c:/xampp/htdocs/SplitMate/vercel.json) and routed through [api/index.php](file:///c:/xampp/htdocs/SplitMate/api/index.php).

> **Important Requirement (External MySQL Database):**  
> Vercel provides serverless PHP execution, HTTPS, and CDN static hosting, **not** a built-in MySQL server or persistent writable disk. Before SplitMate's signup, login, dashboard, and ledger routes can work on Vercel, you must connect a **hosted MySQL 8+ database** (for example **Aiven for MySQL**, **TiDB Cloud Serverless**, **Railway MySQL**, or **AWS RDS**).

---

## 1. Files Included for Vercel Support

- [vercel.json](file:///c:/xampp/htdocs/SplitMate/vercel.json) — Configures `vercel-php@0.7.4` for `api/index.php`, serves `/assets/*` from `public/assets/*`, routes all app and `/api/*` requests to [api/index.php](file:///c:/xampp/htdocs/SplitMate/api/index.php), and blocks direct static downloads of `.php`/internal files.
- [api/index.php](file:///c:/xampp/htdocs/SplitMate/api/index.php) — Serverless entrypoint equivalent to `public/index.php`.
- [.vercelignore](file:///c:/xampp/htdocs/SplitMate/.vercelignore) — Excludes `tests/`, `docs/`, `database/`, `.env*`, `.htaccess`, and local dev files from deployment bundles.
- [app/Core/DbSessionHandler.php](file:///c:/xampp/htdocs/SplitMate/app/Core/DbSessionHandler.php) & `sessions` table in [database/schema.sql](file:///c:/xampp/htdocs/SplitMate/database/schema.sql) — Persists PHP sessions and CSRF tokens in MySQL across serverless invocations (`SESSION_DRIVER=database`, auto-enabled on Vercel when a remote `DB_HOST` is set).
- [app/Core/Request.php](file:///c:/xampp/htdocs/SplitMate/app/Core/Request.php) — Detects HTTPS via `X-Forwarded-Proto` for secure cookies and ignores `/api/index.php` as a subfolder mount so `/api/*` routes resolve properly.
- [app/Core/Database.php](file:///c:/xampp/htdocs/SplitMate/app/Core/Database.php) — Supports TLS/SSL connections (`DB_SSL_MODE`, `DB_SSL_CA`, `DB_SSL_VERIFY`) including inline PEM CA certificates pasted into Vercel Environment Variables.
- [app/Core/Logger.php](file:///c:/xampp/htdocs/SplitMate/app/Core/Logger.php) — Streams redacted error logs cleanly to Vercel Runtime Logs (`stderr`) when local `storage/logs` is read-only.

---

## 2. Step-by-Step Deployment

### Step 1: Set Up a Hosted MySQL 8 Database
1. Provision a MySQL 8 database (e.g., Aiven MySQL, TiDB Cloud, or Railway MySQL) and create a schema/database named `splitmate` (or note your provider's default database name).
2. Import [database/schema.sql](file:///c:/xampp/htdocs/SplitMate/database/schema.sql) into that database (this creates all `12` InnoDB tables including `users`, `groups`, `group_members`, `group_deposits`, `expenses`, `expense_splits`, `individual_expenses`, `financial_periods`, `membership_history`, `audit_logs`, `notifications`, and **`sessions`**).
3. *(Optional)* Import [database/seed.sql](file:///c:/xampp/htdocs/SplitMate/database/seed.sql) if you want the 4 demo users (`alice@example.com`..`diana@example.com` / `Password123`).

### Step 2: Import the GitHub Repository in Vercel
1. Open [Vercel Dashboard](https://vercel.com/new) and import `shahanmusthakim/splitmate`.
2. Under **Build & Development Settings**:
   - **Framework Preset:** `Other`
   - **Build Command:** *(leave empty)*
   - **Output Directory:** *(leave empty — do not override to `public`)*
   - **Root Directory:** `./`

### Step 3: Add Environment Variables in Vercel
In **Project Settings -> Environment Variables**, add:

| Variable | Value |
|---|---|
| `APP_NAME` | `SplitMate` |
| `APP_ENV` | `production` |
| `APP_DEBUG` | `false` |
| `APP_TIMEZONE` | `Asia/Dhaka` |
| `DB_HOST` | Your cloud MySQL hostname |
| `DB_PORT` | Your cloud MySQL port (e.g. `3306`, `4000`, or provider port) |
| `DB_DATABASE` | Your cloud MySQL database name (`splitmate` or provider default) |
| `DB_USERNAME` | Your cloud MySQL username |
| `DB_PASSWORD` | Your cloud MySQL password |
| `DB_SSL_MODE` | `required` *(set `disabled` only if your host does not use TLS)* |
| `DB_SSL_CA` | Optional: paste provider CA PEM text (e.g. Aiven `ca.pem`) if custom CA is required |
| `DB_SSL_VERIFY` | `true` *(or `false` only if using self-signed cert without CA)* |
| `SESSION_DRIVER` | `database` |
| `SESSION_NAME` | `splitmate_session` |
| `SESSION_SAMESITE` | `Strict` |

### Step 4: Deploy & Verify
1. Click **Deploy** (or redeploy after adding environment variables so the new env vars take effect).
2. Check:
   - `https://<your-app>.vercel.app/` -> SplitMate landing page loads with CSS styling (`public/assets/css/app.css`).
   - `https://<your-app>.vercel.app/api/health` -> Returns HTTP `200` JSON `{"success":true,"data":{"status":"ok","database":"connected"}}`.
   - Sign up or log in, create/view a group, verify Dashboard Chart.js graphs, and verify session persistence across refreshes.
