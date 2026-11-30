# SplitMate — Technical Documentation

**Application:** SplitMate — Shared Expense and Debt Tracker  
**PHP Target:** PHP 8.0+ (verified on XAMPP PHP 8.0.30 CLI)  
**Database:** MySQL 8.0+ (`InnoDB`, `utf8mb4_unicode_ci`)  
**Version:** 1.0 (Final Project Documentation — 2026-11-30)

---

## 1. Technology Stack

| Layer | Technology / Library | Purpose in SplitMate |
|---|---|---|
| **Server Runtime** | PHP 8+ (strict types, framework-free OOP) | Custom MVC + Service application engine |
| **Database** | MySQL 8+ (`InnoDB`, `PDO`) | Normalized relational ledger, ACID transactions, row locks |
| **Web Server** | Apache (XAMPP) with `mod_rewrite` | Front controller rewriting and directory access protection |
| **CSS / UI** | Tailwind CSS (Play CDN) + [app.css](file:///c:/xampp/htdocs/SplitMate/public/assets/css/app.css) + Inter font | Responsive fintech layout and reduced-motion accessibility |
| **Charts** | Chart.js `4.4.7` UMD (jsDelivr CDN) | Monthly expense bar chart & group-wise spending doughnut chart |
| **Client Scripting** | Vanilla ES6 JavaScript + Fetch API | Live split previews, async dashboard loading, form validation, modals |
| **Automated Tests** | Standalone PHP CLI runners + SQLite (`pdo_sqlite`) | 7 self-contained test suites (60 test cases total) |

---

## 2. Project Architecture

SplitMate uses a **framework-free MVC + Service Layer** architecture with strict separation between public web assets (`public/`) and application source files (`app/`, `config/`, `database/`, `routes/`, `storage/`, `views/`).

### 2.1 Directory Layout

```text
SplitMate/
├── .env.example                 # Template environment configuration (copy to .env)
├── .htaccess                    # Blocks internal folders/dotfiles/AI_LOG.md; routes to public/
├── AI_LOG.md                    # AI usage & phase audit log
├── README.md                    # Quick start and project overview
├── app/
│   ├── Controllers/             # HTTP request handlers (BaseController + 8 domain controllers)
│   ├── Core/                    # Autoloader, App bootstrap, Router, Request, Env, Config, Database, Auth, Session, Csrf, Url, View, Logger, ErrorHandler, HttpException
│   ├── Helpers/                 # Csv, Html, JsonResponse, Money, Validator
│   ├── Middleware/              # Middleware interface, CsrfMiddleware, AuthMiddleware, GuestMiddleware
│   ├── Models/                  # User, Group, GroupMember, Expense, ExpenseSplit, Settlement
│   └── Services/                # AuthService, GroupService, SplitService, ExpenseService, BalanceService, SettlementService, DashboardService, ExportService
├── config/
│   ├── app.php                  # Application name, env, debug flag, timezone
│   └── database.php             # PDO connection parameters (utf8mb4)
├── database/
│   ├── schema.sql               # MySQL 8+ DDL (tables, constraints, indexes)
│   ├── seed.sql                 # Realistic 4-user, 2-group demo dataset
│   └── schema.dbml              # DBML schema specification
├── docs/                        # Proposal, requirements, design docs, audit report, user guide, code walkthrough
├── public/
│   ├── .htaccess                # Rewrites non-file requests under public/ to index.php
│   ├── index.php                # Single entry point (sets BASE_PATH, registers Autoloader, runs App)
│   └── assets/
│       ├── css/app.css          # Prefers-reduced-motion styles
│       └── js/                  # app.js, auth.js, groups.js, expenses.js, settlements.js, dashboard.js
├── routes/
│   ├── web.php                  # HTML form & page routes
│   └── api.php                  # JSON Fetch API routes & /api/health
├── storage/
│   └── logs/                    # Daily redacted runtime logs (app-YYYY-MM-DD.log)
├── tests/                       # 7 PHP CLI test suites (60 assertions suites total)
└── views/                       # Escaped PHP templates, partials/, errors/, layouts/main.php
```

### 2.2 Request Lifecycle

```text
Browser / Fetch Request
   │
   ▼
public/index.php
   │  defines BASE_PATH, registers PSR-4 App\Core\Autoloader
   ▼
App\Core\App::run()
   ├─ Env::load('.env') & Config::load()
   ├─ ErrorHandler::register(app.debug, storage/logs)
   ├─ Sends baseline headers (X-Content-Type-Options, X-Frame-Options, Referrer-Policy)
   ├─ Session::start() (HttpOnly, strict_mode, SameSite, Secure on HTTPS)
   ├─ App::detectBasePath() & Url::setBasePath() (supports localhost/SplitMate & vhosts)
   ├─ CsrfMiddleware::handle() (validates _csrf / X-CSRF-Token on all POST/PUT/PATCH/DELETE)
   └─ Router::dispatch(Request)
         ├─ Route Middleware (GuestMiddleware or AuthMiddleware + Cache-Control: no-store)
         ├─ Controller action (thin adapter: parse IDs/inputs, call Service, render HTML or JSON)
         ├─ Service layer (authorization checks, validation, integer-cent math, DB transactions)
         └─ Model layer (PDO prepared statements with ATTR_EMULATE_PREPARES => false)
```

### 2.3 Registered Routes (`routes/web.php` & `routes/api.php`)

| Method & URI | Middleware | Handler | Purpose |
|---|---|---|---|
| `GET /` | — | `HomeController@index` | Public landing page |
| `GET /signup`, `POST /signup` | `GuestMiddleware` | `AuthController@showSignup` / `@signup` | Account registration |
| `GET /login`, `POST /login` | `GuestMiddleware` | `AuthController@showLogin` / `@login` | User authentication |
| `POST /logout` | `AuthMiddleware` | `AuthController@logout` | Session termination |
| `GET /dashboard` | `AuthMiddleware` | `DashboardController@index` | Analytics dashboard view |
| `GET /profile` | `AuthMiddleware` | `ProfileController@show` | Profile & password page |
| `POST /profile` | `AuthMiddleware` | `ProfileController@update` | Update display name |
| `POST /profile/password` | `AuthMiddleware` | `ProfileController@updatePassword` | Change password |
| `GET /groups`, `GET /groups/create`, `POST /groups` | `AuthMiddleware` | `GroupController@index` / `@create` / `@store` | List & create groups |
| `GET /groups/{id}` | `AuthMiddleware` | `GroupController@show` | Group overview, expenses, balances, settlements, members |
| `GET /groups/{id}/edit`, `POST /groups/{id}` | `AuthMiddleware` | `GroupController@edit` / `@update` | Edit group (Admin only) |
| `POST /groups/{id}/delete` | `AuthMiddleware` | `GroupController@destroy` | Delete group (Admin only) |
| `POST /groups/{id}/leave` | `AuthMiddleware` | `GroupController@leave` | Leave group (`status = inactive`) |
| `POST /groups/{id}/members` | `AuthMiddleware` | `GroupController@addMember` | Add registered user by email (Admin) |
| `POST /groups/{id}/members/{userId}/remove` | `AuthMiddleware` | `GroupController@removeMember` | Deactivate member (Admin) |
| `POST /groups/{id}/members/{userId}/role` | `AuthMiddleware` | `GroupController@changeRole` | Toggle `admin`/`member` role (Admin) |
| `GET /groups/{id}/expenses/create`, `POST /groups/{id}/expenses` | `AuthMiddleware` | `ExpenseController@create` / `@store` | Add & split expense |
| `GET /groups/{id}/expenses/{expenseId}/edit`, `POST /groups/{id}/expenses/{expenseId}` | `AuthMiddleware` | `ExpenseController@edit` / `@update` | Edit expense (Admin or creator) |
| `POST /groups/{id}/expenses/{expenseId}/delete` | `AuthMiddleware` | `ExpenseController@destroy` | Delete expense (Admin or creator) |
| `GET /groups/{id}/export` | `AuthMiddleware` | `ExportController@groupCsv` | Download group CSV archive |
| `GET /settlements` | `AuthMiddleware` | `SettlementController@index` | Global filtered settlement history |
| `POST /groups/{id}/settlements` | `AuthMiddleware` | `SettlementController@store` | Record confirmed settlement |
| `GET /api/health` | — | Closure in `routes/api.php` | Health check (`app`, `db` status) |
| `GET /api/dashboard` | `AuthMiddleware` | `DashboardController@apiSummary` | Dashboard KPIs, charts & activity JSON |
| `GET /api/groups/{id}/expenses` | `AuthMiddleware` | `ExpenseController@apiList` | Paginated JSON expense list |
| `GET /api/groups/{id}/balances` | `AuthMiddleware` | `SettlementController@apiBalances` | Group balances JSON summary |

---

## 3. Database Schema (All Tables & Columns)

The schema in [database/schema.sql](file:///c:/xampp/htdocs/SplitMate/database/schema.sql) and [database/schema.dbml](file:///c:/xampp/htdocs/SplitMate/database/schema.dbml) defines **6 InnoDB tables** (`utf8mb4_unicode_ci`).

> **Note on User Preferences:** No `dark_mode` / `theme` preference column exists in `users` yet in the current codebase; Dark Mode is reserved for the developer's independent implementation.

### 3.1 `users`

| Column | Type | Constraints / Default | Purpose |
|---|---|---|---|
| `id` | `INT` | `PRIMARY KEY`, `AUTO_INCREMENT` | Surrogate user ID |
| `full_name` | `VARCHAR(100)` | `NOT NULL` | Display name |
| `email` | `VARCHAR(255)` | `NOT NULL`, `UNIQUE KEY` | Normalized lowercase login identifier |
| `password_hash` | `VARCHAR(255)` | `NOT NULL` | `password_hash(..., PASSWORD_DEFAULT)` digest |
| `created_at` | `TIMESTAMP` | `NOT NULL`, `DEFAULT CURRENT_TIMESTAMP` | Registration timestamp |
| `updated_at` | `TIMESTAMP` | `NOT NULL`, `DEFAULT CURRENT_TIMESTAMP` | Last profile/password update timestamp |

### 3.2 `groups` *(always backticked in SQL)*

| Column | Type | Constraints / Default | Purpose |
|---|---|---|---|
| `id` | `INT` | `PRIMARY KEY`, `AUTO_INCREMENT` | Surrogate group ID |
| `name` | `VARCHAR(100)` | `NOT NULL` | Group title |
| `description` | `VARCHAR(500)` | `NULL` | Optional group purpose/notes |
| `created_by` | `INT` | `NOT NULL`, `FK -> users(id)` `ON DELETE RESTRICT` | Creator user ID |
| `currency_code` | `CHAR(3)` | `NOT NULL`, `DEFAULT 'USD'` | Fixed display currency (`USD`, `EUR`, `GBP`, `BDT`, `INR`, `CAD`, `AUD`) |
| `created_at` | `TIMESTAMP` | `NOT NULL`, `DEFAULT CURRENT_TIMESTAMP` | Creation timestamp |

### 3.3 `group_members`

| Column | Type | Constraints / Default | Purpose |
|---|---|---|---|
| `id` | `INT` | `PRIMARY KEY`, `AUTO_INCREMENT` | Membership record ID |
| `group_id` | `INT` | `NOT NULL`, `FK -> groups(id)` `ON DELETE CASCADE` | Target group ID |
| `user_id` | `INT` | `NOT NULL`, `FK -> users(id)` `ON DELETE RESTRICT` | Target user ID |
| `role` | `ENUM('admin','member')` | `NOT NULL`, `DEFAULT 'member'` | Group permission tier |
| `status` | `ENUM('active','inactive')` | `NOT NULL`, `DEFAULT 'active'` | Soft-deactivation status preserving ledger history |
| `joined_at` | `TIMESTAMP` | `NOT NULL`, `DEFAULT CURRENT_TIMESTAMP` | Latest join/reactivation timestamp |

- **Unique Key:** `uk_group_members_group_user (group_id, user_id)` — prevents duplicate memberships while allowing reactivation.
- **Index:** `idx_group_members_user (user_id)`.

### 3.4 `expenses`

| Column | Type | Constraints / Default | Purpose |
|---|---|---|---|
| `id` | `INT` | `PRIMARY KEY`, `AUTO_INCREMENT` | Expense record ID |
| `group_id` | `INT` | `NOT NULL`, `FK -> groups(id)` `ON DELETE CASCADE` | Owning group |
| `paid_by` | `INT` | `NOT NULL`, `FK -> users(id)` `ON DELETE RESTRICT` | Active member who paid the bill |
| `description` | `VARCHAR(255)` | `NOT NULL` | Expense label |
| `amount` | `DECIMAL(10,2)` | `NOT NULL`, `CHECK (amount > 0)` | Exact positive monetary total |
| `expense_date` | `DATE` | `NOT NULL` | Date expense occurred (`YYYY-MM-DD`) |
| `created_by` | `INT` | `NOT NULL`, `FK -> users(id)` `ON DELETE RESTRICT` | Member who recorded it (used for edit/delete authz) |
| `created_at` | `TIMESTAMP` | `NOT NULL`, `DEFAULT CURRENT_TIMESTAMP` | Record creation time |

- **Indexes:** `idx_expenses_group (group_id)`, `idx_expenses_paid_by (paid_by)`.

### 3.5 `expense_splits`

| Column | Type | Constraints / Default | Purpose |
|---|---|---|---|
| `id` | `INT` | `PRIMARY KEY`, `AUTO_INCREMENT` | Split row ID |
| `expense_id` | `INT` | `NOT NULL`, `FK -> expenses(id)` `ON DELETE CASCADE` | Parent expense |
| `user_id` | `INT` | `NOT NULL`, `FK -> users(id)` `ON DELETE RESTRICT` | Participating group member |
| `amount` | `DECIMAL(10,2)` | `NOT NULL`, `CHECK (amount > 0)` | Participant's exact equal share |

- **Unique Key:** `uk_expense_splits_expense_user (expense_id, user_id)`.
- **Index:** `idx_expense_splits_user (user_id)`.

### 3.6 `settlements`

| Column | Type | Constraints / Default | Purpose |
|---|---|---|---|
| `id` | `INT` | `PRIMARY KEY`, `AUTO_INCREMENT` | Settlement record ID |
| `group_id` | `INT` | `NOT NULL`, `FK -> groups(id)` `ON DELETE CASCADE` | Group where payment occurred |
| `paid_by` | `INT` | `NOT NULL`, `FK -> users(id)` `ON DELETE RESTRICT` | Debtor sending payment |
| `paid_to` | `INT` | `NOT NULL`, `FK -> users(id)` `ON DELETE RESTRICT` | Creditor receiving payment |
| `amount` | `DECIMAL(10,2)` | `NOT NULL`, `CHECK (amount > 0)` | Positive payment amount |
| `settlement_date` | `DATE` | `NOT NULL` | Date of repayment (`YYYY-MM-DD`) |
| `created_by` | `INT` | `NOT NULL`, `FK -> users(id)` `ON DELETE RESTRICT` | Recording user ID |
| `status` | `ENUM('confirmed','pending')` | `NOT NULL`, `DEFAULT 'confirmed'` | Only `'confirmed'` settlements offset debt |
| `created_at` | `TIMESTAMP` | `NOT NULL`, `DEFAULT CURRENT_TIMESTAMP` | Record creation time |

- **Check Constraint:** `paid_by != paid_to` (blocks self-settlements at database level).
- **Indexes:** `idx_settlements_group (group_id)`, `idx_settlements_group_users (group_id, paid_by, paid_to)`.

---

## 4. Relationships and Entity Relationship Diagram (ERD)

### 4.1 Referential Integrity Rules

- **User protection (`ON DELETE RESTRICT`):** Every foreign key referencing `users.id` uses `RESTRICT` so financial audit trails (`paid_by`, `created_by`, `user_id`) cannot be orphaned accidentally.
- **Group lifecycle (`ON DELETE CASCADE`):** Deleting a `groups` row cascades cleanly to `group_members`, `expenses` (which cascades to `expense_splits`), and `settlements`.
- **Soft-leave preservation:** Leaving or removing a member flips `group_members.status` to `'inactive'` so historical splits and settlements remain auditable and zero-sum balances stay intact.

### 4.2 Mermaid ERD

```mermaid
erDiagram
    users ||--o{ groups : "creates (RESTRICT)"
    users ||--o{ group_members : "joins (RESTRICT)"
    groups ||--o{ group_members : "contains (CASCADE)"
    groups ||--o{ expenses : "tracks (CASCADE)"
    users ||--o{ expenses : "pays / creates (RESTRICT)"
    expenses ||--o{ expense_splits : "splits into (CASCADE)"
    users ||--o{ expense_splits : "owes share (RESTRICT)"
    groups ||--o{ settlements : "records (CASCADE)"
    users ||--o{ settlements : "pays / receives / creates (RESTRICT)"

    users {
        int id PK
        varchar full_name
        varchar email UK
        varchar password_hash
        timestamp created_at
        timestamp updated_at
    }
    groups {
        int id PK
        varchar name
        varchar description
        int created_by FK
        char currency_code
        timestamp created_at
    }
    group_members {
        int id PK
        int group_id FK
        int user_id FK
        enum role
        enum status
        timestamp joined_at
    }
    expenses {
        int id PK
        int group_id FK
        int paid_by FK
        varchar description
        decimal amount
        date expense_date
        int created_by FK
        timestamp created_at
    }
    expense_splits {
        int id PK
        int expense_id FK
        int user_id FK
        decimal amount
    }
    settlements {
        int id PK
        int group_id FK
        int paid_by FK
        int paid_to FK
        decimal amount
        date settlement_date
        int created_by FK
        enum status
        timestamp created_at
    }
```

### 4.3 ASCII Relationship Overview

```text
+--------+ 1     * +---------------+ *     1 +--------+
| users  |-------->| group_members |<--------| groups |
+--------+         +---------------+         +--------+
  |  |  |                                      |    |
  |  |  | 1    * (paid_by, created_by)   1   * |    |
  |  |  +---------------> expenses <-----------+    |
  |  |                       | 1                    |
  |  |                       v *                    |
  |  +--------------> expense_splits                |
  |    1    * (user_id)                             |
  |                                                 |
  +--------------> settlements <--------------------+
       1    * (paid_by, paid_to, created_by)  1   *
```

---

## 5. Installation, XAMPP Setup & MySQL Import

### 5.1 Prerequisites
- **XAMPP** for Windows (or equivalent AMP stack) with **PHP 8.0+**, **Apache** (`mod_rewrite` enabled), and **MySQL 8.0+**.
- Required PHP extensions: `pdo_mysql`, `mbstring`, `json`, `openssl`, `session`, and `pdo_sqlite` (required to execute the automated test suites).

### 5.2 Installation Steps

1. Place or clone the repository inside XAMPP's `htdocs` directory:
   ```powershell
   cd C:\xampp\htdocs
   git clone https://github.com/shahanmusthakim/splitmate.git SplitMate
   cd C:\xampp\htdocs\SplitMate
   ```
2. Verify that `storage/logs` is writable by PHP/Apache (the directory already exists and ignores logs via `.gitignore`).

### 5.3 XAMPP Apache Setup (Choose One Option)

#### Option A: Zero-Config Subfolder URL (`http://localhost/SplitMate/`)
- SplitMate's root [.htaccess](file:///c:/xampp/htdocs/SplitMate/.htaccess) blocks internal folders (`app`, `config`, `database`, `docs`, `routes`, `storage`, `tests`, `views`), dotfiles (including `.env` and `.git`), `README.md`, and `AI_LOG.md`, and forwards page requests to `public/`.
- `App::detectBasePath()` detects `/SplitMate` automatically so `Url::to()` generates `/SplitMate/login`, `/SplitMate/dashboard`, etc.
- Ensure Apache `httpd.conf` has `LoadModule rewrite_module modules/mod_rewrite.so` uncommented and `AllowOverride All` set on `C:/xampp/htdocs`.

#### Option B: Dedicated Apache VirtualHost (`http://splitmate.local/`) *(Recommended for clean root URLs)*
1. Ensure `Include conf/extra/httpd-vhosts.conf` is enabled in `C:\xampp\apache\conf\httpd.conf`.
2. Add a VirtualHost in `C:\xampp\apache\conf\extra\httpd-vhosts.conf`:
   ```apache
   <VirtualHost *:80>
       ServerName splitmate.local
       DocumentRoot "C:/xampp/htdocs/SplitMate/public"
       <Directory "C:/xampp/htdocs/SplitMate/public">
           AllowOverride All
           Require all granted
       </Directory>
   </VirtualHost>
   ```
3. Map `127.0.0.1 splitmate.local` in `C:\Windows\System32\drivers\etc\hosts` (as Administrator) and restart Apache.

### 5.4 MySQL Database Import

1. Start the MySQL service (e.g., `MySQL80` or XAMPP MySQL).
2. Create the database and least-privilege user (or use your local MySQL credentials):
   ```sql
   CREATE DATABASE IF NOT EXISTS `splitmate`
       CHARACTER SET utf8mb4
       COLLATE utf8mb4_unicode_ci;

   CREATE USER IF NOT EXISTS 'splitmate_app'@'127.0.0.1' IDENTIFIED BY 'your_strong_password';
   GRANT SELECT, INSERT, UPDATE, DELETE ON `splitmate`.* TO 'splitmate_app'@'127.0.0.1';
   FLUSH PRIVILEGES;
   ```
3. Import the schema and (optionally) realistic demo seed data via CLI or phpMyAdmin:
   ```powershell
   # Using XAMPP MySQL CLI (replace username/port if using system MySQL80 on 3306)
   mysql -u root -p splitmate < C:\xampp\htdocs\SplitMate\database\schema.sql
   mysql -u root -p splitmate < C:\xampp\htdocs\SplitMate\database\seed.sql
   ```
   **Seeded Demo Accounts ([database/seed.sql](file:///c:/xampp/htdocs/SplitMate/database/seed.sql)):** All demo users share password `Password123`:
   - `alice@example.com` (Alice Johnson — Admin of *Apartment 4B*, Member of *Weekend Trip*)
   - `bob@example.com` (Bob Smith — Member of *Apartment 4B*, Admin of *Weekend Trip*)
   - `charlie@example.com` (Charlie Davis — Member of *Apartment 4B*)
   - `diana@example.com` (Diana Wilson — Member of *Weekend Trip*)

---

## 6. Configuration (`.env`)

Copy `.env.example` to `.env` in the project root (never commit `.env`):

```powershell
Copy-Item .env.example .env
```

| Key | Example Value | Description |
|---|---|---|
| `APP_NAME` | `SplitMate` | Brand name displayed in titles, header, and footer |
| `APP_ENV` | `local` | Environment label (`local`, `production`) |
| `APP_DEBUG` | `false` | Shows stack traces on error page when `true`; **keep `false`** outside active debugging |
| `APP_TIMEZONE` | `Asia/Dhaka` | Default PHP timezone configured during bootstrap |
| `DB_HOST` | `127.0.0.1` | MySQL host |
| `DB_PORT` | `3306` | MySQL port |
| `DB_DATABASE` | `splitmate` | Target MySQL database name |
| `DB_USERNAME` | `splitmate_app` | MySQL user (or local dev username) |
| `DB_PASSWORD` | `""` | MySQL password (set your actual password in `.env`) |
| `SESSION_NAME` | `splitmate_session` | Session cookie identifier |
| `SESSION_SAMESITE` | `Strict` | `Strict` or `Lax` SameSite cookie attribute |

> `App\Core\Env::get()` checks real server environment variables via `getenv()` before falling back to `.env`. Missing `.env` falls back cleanly to defaults in `config/app.php` and `config/database.php`.

---

## 7. Running the Project & Automated Tests

### 7.1 Starting the Application
1. Start **Apache** and **MySQL** (XAMPP Control Panel / Windows Services).
2. Verify health endpoint:
   - Subfolder: `http://localhost/SplitMate/api/health`
   - VirtualHost: `http://splitmate.local/api/health`
   - Or PHP built-in server (CLI testing from project root):
     ```powershell
     C:\xampp\php\php.exe -S 127.0.0.1:8000 -t public
     ```
     Then visit `http://127.0.0.1:8000`.

### 7.2 Running PHP Lint & Automated Test Suites
All 7 test suites live in `tests/` and run directly with PHP CLI against isolated SQLite databases (no destructive changes to your MySQL database):

```powershell
# Run every automated test suite
Get-ChildItem tests\*Test.php | ForEach-Object { C:\xampp\php\php.exe $_.FullName }

# Or run individual suites
C:\xampp\php\php.exe tests/AuthTest.php                   # 12 tests
C:\xampp\php\php.exe tests/GroupTest.php                  # 10 tests
C:\xampp\php\php.exe tests/ExpenseTest.php                # 10 tests
C:\xampp\php\php.exe tests/BalanceAndSettlementTest.php   # 10 tests
C:\xampp\php\php.exe tests/DashboardTest.php              # 6 tests
C:\xampp\php\php.exe tests/ExportTest.php                 # 6 tests
C:\xampp\php\php.exe tests/SecurityAuditTest.php          # 6 tests
```

---

## 8. Security Design

SplitMate implements layered server-side security controls verified during the Phase 10 audit ([docs/TEST_REPORT.md](file:///c:/xampp/htdocs/SplitMate/docs/TEST_REPORT.md)):

1. **SQL Injection Defense:** `App\Core\Database` configures `PDO::ATTR_EMULATE_PREPARES => false` and `PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION`. All Model and Service queries use prepared statements with named/positional placeholders; `Expense::paginateForGroup()` also escapes SQL `LIKE` wildcards (`%`, `_`, `\`).
2. **Password Security:** `AuthService` hashes credentials with `password_hash($password, PASSWORD_DEFAULT)`, verifies via `password_verify()`, and upgrades hashes via `password_needs_rehash()`. Never exposes `password_hash` in views, JSON responses, or CSV exports.
3. **Session Hardening & Cache Control:** `Session::start()` enforces `session.use_strict_mode=1`, `session.use_only_cookies=1`, `session.use_trans_sid=0`, `httponly=true`, `SameSite=Strict`, and `secure` on HTTPS. `Auth::login()` regenerates both the session ID and CSRF token (`Session::regenerate()`, `Csrf::regenerate()`). `AuthMiddleware` emits `Cache-Control: no-store, no-cache, must-revalidate` and `Pragma: no-cache` on authenticated routes.
4. **Global CSRF Protection:** `CsrfMiddleware` runs before every route in `App::run()` and requires a valid `_csrf` body field or `X-CSRF-Token` header checked with constant-time `hash_equals()`.
5. **Server-Side Authorization & IDOR Prevention:** Every group, expense, settlement, dashboard, and export operation invokes `GroupService::requireMember()` or `requireAdmin()` inside the Service layer (`403` for non-members/non-admins, `404` for nonexistent IDs or cross-group resource mismatches). `SettlementService` rejects spoofed `paid_by` inputs (`403`).
6. **XSS Escaping:** Server templates escape output with `Html::e()` (`htmlspecialchars(..., ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`), and vanilla JS modules build dynamic DOM nodes with `createElement` and `textContent`.
7. **Input & Date Validation:** `Validator` enforces lengths, formats, password strength, positive two-decimal money bounds (`Money::parsePositiveCents()`), and strict `Y-m-d` calendar validation (`Validator::sanitizeDateFilter()` preventing MySQL strict Error `1525`).
8. **Financial Precision & Concurrency Safety:** Money uses integer cents (`App\Helpers\Money`) with deterministic remainder assignment in `SplitService`. Multi-table writes run in `Database::transaction()`. `SettlementService::record()` locks the group row (`FOR UPDATE` on MySQL), recalculates pairwise debt inside the transaction, and validates a single-use `submission_token`.
9. **CSV Formula Injection Neutralization:** `Csv::sanitizeCell()` prefixes untrusted text values matching `/^(?:[\t\r]| *[=+\-@])/` with `'`, while validated decimal numbers in column index `3` remain numeric.
10. **Secrets, Configuration & Error Redaction:** `.env` lives outside `public/` and is blocked by Apache `.htaccess` along with internal code directories, dotfiles, and `AI_LOG.md`. `ErrorHandler` disables `display_errors` and `zend.exception_ignore_args`, writing full traces cleanly via `Logger::redact()` (masking keys like `password`, `password_hash`, `token`, `_csrf`, `secret`) while displaying generic error pages when `APP_DEBUG=false`.
