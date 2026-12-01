# SplitMate — Shared Expense & Debt Tracker

**SplitMate** is a framework-free **PHP 8+ OOP**, **MySQL 8+ (InnoDB / PDO)**, **Tailwind CSS**, **Chart.js**, and **Vanilla JavaScript (Fetch API)** web application that helps roommates, students, travel companions, and small teams track shared expenses, split costs down to the exact cent, view real-time balances, settle debts safely, analyze monthly spending, and export spreadsheet-ready CSV reports.

---

## Features

- **Authentication & User Profile:** Registration with live password-strength feedback, secure login (`password_hash` / `password_verify`), session fixation protection, `no-store` cache control on private routes, profile name updates, and current-password-verified password changes.
- **Group Management & Role Permissions:** Create groups in 7 selectable currencies (`USD`, `EUR`, `GBP`, `BDT`, `INR`, `CAD`, `AUD`), automatic creator `Admin` role, add registered members by email, promote/demote roles, remove members (with last-admin protection), soft-leave preserving ledger history, and cascading group deletion.
- **Expense Tracking & Deterministic Equal Splitting:** Integer-cent splitting (`SplitService`) with live client-side preview and deterministic `+1` cent remainder distribution, creator/admin edit & delete authorization, keyword search, payer/date-range filters, and pagination (8 per page).
- **Dynamic Balance Engine & Safe Settlements:** Single-source-of-truth zero-sum net and pairwise debt calculation (`BalanceService`), transactional settlement recording (`FOR UPDATE` MySQL row locks + overpayment checks + single-use submission tokens), and global `/settlements` history filters.
- **Interactive Dashboard & Analytics:** KPI summary cards (`Total groups`, `You paid`, `You owe`, `Owed to you`), **Chart.js 4.4.7** 6/12-month bar chart and group spending doughnut chart, recent expenses/settlements, skeleton loading states, and Fetch API refresh.
- **RFC 4180 CSV Export:** Group history export (`GET /groups/{id}/export`) with UTF-8 BOM, sanitized filename (`splitmate-{group-slug}-{date}.csv`), numeric decimal formatting, and CSV formula-injection neutralization.
- **Security Hardening:** Global CSRF middleware (`hash_equals`), strict PDO prepared statements (`ATTR_EMULATE_PREPARES => false`), server-side authorization & IDOR guards, `Html::e()` output escaping, redacted diagnostic logging, and `.htaccess` internal path protection.
- **Independent Feature *(Pending Merge)*:** User-specific **Dark Mode** is the designated developer-owned feature implemented independently without AI (currently pending addition/merge into the repository as noted in [docs/TEST_REPORT.md](file:///c:/xampp/htdocs/SplitMate/docs/TEST_REPORT.md)).

---

## Screenshots *(Placeholders — Capture From Live App)*

| View | Expected Capture |
|---|---|
| Dashboard | `docs/screenshots/03-dashboard.png` — KPI cards, Chart.js graphs & recent activity |
| Group Ledger & Balances | `docs/screenshots/04-groups.png` — Expenses list, Balances sidebar & Members panel |
| Expense Split Preview | `docs/screenshots/05-expenses.png` — Add/Edit Expense form with live equal-split preview |
| Settlement Modal | `docs/screenshots/06-settlements.png` — Record Settlement modal with live remaining debt |

---

## Technology Stack

- **Backend:** PHP 8.0+ (strict types, custom PSR-4 autoloader, MVC + Service architecture, PDO)
- **Database:** MySQL 8.0+ (`InnoDB`, `utf8mb4_unicode_ci`)
- **Frontend:** Tailwind CSS (Play CDN), Chart.js `4.4.7` (jsDelivr CDN), Vanilla ES6 JavaScript (`Fetch API`)
- **Web Server:** Apache (XAMPP) with `mod_rewrite`
- **Automated Tests:** 7 self-contained PHP CLI test suites (`60` tests total using isolated SQLite PDO databases)

---

## Repository Structure

```text
SplitMate/
├── app/
│   ├── Controllers/     # Auth, Dashboard, Expense, Export, Group, Home, Profile, Settlement
│   ├── Core/            # App, Auth, Autoloader, Config, Csrf, Database, Env, ErrorHandler, Logger, Request, Router, Session, Url, View
│   ├── Helpers/         # Csv, Html, JsonResponse, Money, Validator
│   ├── Middleware/      # CsrfMiddleware, AuthMiddleware, GuestMiddleware
│   ├── Models/          # User, Group, GroupMember, Expense, ExpenseSplit, Settlement
│   └── Services/        # AuthService, BalanceService, DashboardService, ExpenseService, ExportService, GroupService, SettlementService, SplitService
├── config/              # app.php, database.php
├── database/            # schema.sql, seed.sql, schema.dbml
├── docs/                # Complete project documentation & test report
├── public/              # Web root (index.php, .htaccess, assets/)
├── routes/              # web.php, api.php
├── storage/logs/        # Daily redacted application logs
├── tests/               # 7 PHP CLI test suites
└── views/               # Layouts, partials, pages, error views
```

---

## Installation & Usage (XAMPP / Local Windows Setup)

### 1. Clone into `htdocs`
```powershell
cd C:\xampp\htdocs
git clone https://github.com/shahanmusthakim/splitmate.git SplitMate
cd C:\xampp\htdocs\SplitMate
```

### 2. Configure `.env`
Copy `.env.example` to `.env` in the project root and set your MySQL credentials:
```powershell
Copy-Item .env.example .env
```
Review key settings in `.env`:
- `DB_HOST=127.0.0.1`, `DB_PORT=3306`, `DB_DATABASE=splitmate`
- `DB_USERNAME` and `DB_PASSWORD` matching your MySQL user
- `APP_DEBUG=false` (set `true` temporarily only while debugging locally)

### 3. Import MySQL Schema & Seed Data
Create the `splitmate` database (`utf8mb4_unicode_ci`), then import `database/schema.sql` and optionally `database/seed.sql` via phpMyAdmin or MySQL CLI:
```powershell
mysql -u root -p -e "CREATE DATABASE IF NOT EXISTS splitmate CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -u root -p splitmate < C:\xampp\htdocs\SplitMate\database\schema.sql
mysql -u root -p splitmate < C:\xampp\htdocs\SplitMate\database\seed.sql
```

### 4. Start Apache & Access SplitMate
Start **Apache** and **MySQL** in XAMPP Control Panel (or `MySQL80`), then open one of:
- **Subfolder URL (zero Apache config):** `http://localhost/SplitMate/`
- **VirtualHost URL (optional):** Configure `DocumentRoot "C:/xampp/htdocs/SplitMate/public"` in `httpd-vhosts.conf` with `AllowOverride All`, map `splitmate.local` in `hosts`, and open `http://splitmate.local/`
- **CLI Quick Server (without Apache):** `C:\xampp\php\php.exe -S 127.0.0.1:8000 -t public` and open `http://127.0.0.1:8000/`

Check `GET /api/health` to confirm application and database connectivity.

### 5. Seeded Demo Accounts (`database/seed.sql`)
All 4 demo users use password **`Password123`**:
- `alice@example.com` (Alice Johnson — Admin in *Apartment 4B*, Member in *Weekend Trip*)
- `bob@example.com` (Bob Smith — Member in *Apartment 4B*, Admin in *Weekend Trip*)
- `charlie@example.com` (Charlie Davis — Member in *Apartment 4B*)
- `diana@example.com` (Diana Wilson — Member in *Weekend Trip*)

---

## Running Automated Tests

All 7 test suites run via PHP CLI using isolated SQLite databases (`pdo_sqlite` required):

```powershell
Get-ChildItem tests\*Test.php | ForEach-Object { C:\xampp\php\php.exe $_.FullName }
```

Test suites:
- [tests/AuthTest.php](file:///c:/xampp/htdocs/SplitMate/tests/AuthTest.php) (`12` tests)
- [tests/GroupTest.php](file:///c:/xampp/htdocs/SplitMate/tests/GroupTest.php) (`10` tests)
- [tests/ExpenseTest.php](file:///c:/xampp/htdocs/SplitMate/tests/ExpenseTest.php) (`10` tests)
- [tests/BalanceAndSettlementTest.php](file:///c:/xampp/htdocs/SplitMate/tests/BalanceAndSettlementTest.php) (`10` tests)
- [tests/DashboardTest.php](file:///c:/xampp/htdocs/SplitMate/tests/DashboardTest.php) (`6` tests)
- [tests/ExportTest.php](file:///c:/xampp/htdocs/SplitMate/tests/ExportTest.php) (`6` tests)
- [tests/SecurityAuditTest.php](file:///c:/xampp/htdocs/SplitMate/tests/SecurityAuditTest.php) (`9` tests)

---

## Cloud Deployment (Vercel)

SplitMate includes [vercel.json](file:///c:/xampp/htdocs/SplitMate/vercel.json), [api/index.php](file:///c:/xampp/htdocs/SplitMate/api/index.php), [.vercelignore](file:///c:/xampp/htdocs/SplitMate/.vercelignore), PDO database-backed sessions ([DbSessionHandler.php](file:///c:/xampp/htdocs/SplitMate/app/Core/DbSessionHandler.php)), and TLS/SSL MySQL support ([Database.php](file:///c:/xampp/htdocs/SplitMate/app/Core/Database.php)) for deployment on Vercel paired with an external MySQL 8+ database. Follow the full walkthrough in [docs/VERCEL_DEPLOYMENT.md](file:///c:/xampp/htdocs/SplitMate/docs/VERCEL_DEPLOYMENT.md).

---

## Documentation Index

- [Project Proposal](file:///c:/xampp/htdocs/SplitMate/docs/PROPOSAL.md)
- [Requirements Specification](file:///c:/xampp/htdocs/SplitMate/docs/REQUIREMENTS.md)
- [Database Design](file:///c:/xampp/htdocs/SplitMate/docs/DATABASE_DESIGN.md)
- [UI/UX Design](file:///c:/xampp/htdocs/SplitMate/docs/UI_DESIGN.md)
- [Technical Documentation](file:///c:/xampp/htdocs/SplitMate/docs/TECHNICAL_DOCUMENTATION.md)
- [Vercel Deployment Guide](file:///c:/xampp/htdocs/SplitMate/docs/VERCEL_DEPLOYMENT.md)
- [User Guide](file:///c:/xampp/htdocs/SplitMate/docs/USER_GUIDE.md)
- [Code Walkthrough](file:///c:/xampp/htdocs/SplitMate/docs/CODE_WALKTHROUGH.md)
- [Security & Functional Audit Test Report](file:///c:/xampp/htdocs/SplitMate/docs/TEST_REPORT.md)
- [AI Usage Log](file:///c:/xampp/htdocs/SplitMate/AI_LOG.md)
