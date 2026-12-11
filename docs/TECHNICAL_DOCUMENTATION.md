# SplitMate — Technical Documentation

**Application:** SplitMate — Group Deposit, Expense, Individual Charge & Fund Management System  
**PHP Target:** PHP 8.0+ (verified on XAMPP PHP 8.x CLI)  
**Database:** MySQL 8.0+ / MariaDB 10.4+ (`InnoDB`, `utf8mb4_unicode_ci`)  
**Version:** 2.0 (Upgraded Architecture — 2026-12-10)

---

## 1. Technology Stack

| Layer | Technology / Library | Purpose in SplitMate |
|---|---|---|
| **Server Runtime** | PHP 8+ (strict types, framework-free OOP) | Custom MVC + Service application engine |
| **Database** | MySQL 8+ / MariaDB (`InnoDB`, `PDO`) | 12 normalized tables, ACID transactions, row-level `FOR UPDATE` locks |
| **Web Server** | Apache (XAMPP) with `mod_rewrite` | Front controller rewriting and internal folder blocking |
| **Serverless Entry** | Vercel PHP runtime (`vercel-php@0.7.4`) | Optional cloud deployment via [api/index.php](file:///c:/xampp/htdocs/SplitMate/api/index.php) & PDO `sessions` |
| **CSS / UI** | Tailwind CSS (Play CDN) + [app.css](file:///c:/xampp/htdocs/SplitMate/public/assets/css/app.css) + Inter font | Responsive admin/member layout and reduced-motion accessibility |
| **Charts** | Chart.js `4.4.7` UMD (jsDelivr CDN) | Monthly bar chart & group spending doughnut chart |
| **Client Scripting** | Vanilla ES6 JavaScript + Fetch API | Live split preview, late-joiner eligibility checks, notification bell, dashboard charts |
| **Automated Tests** | Standalone PHP CLI runners + SQLite (`pdo_sqlite`) | 13 self-contained test suites (92 test cases total) |

---

## 2. Project Architecture

SplitMate uses a **framework-free MVC + Service Layer** architecture separating public web files (`public/`) from application code (`app/`, `config/`, `database/`, `routes/`, `storage/`, `views/`).

### 2.1 Directory Layout

```text
SplitMate/
├── api/                         # Vercel serverless entrypoint (index.php)
├── .env.example                 # Template environment configuration (copy to .env)
├── .htaccess                    # Blocks internal folders/dotfiles/AI_LOG.md; routes to public/
├── AI_LOG.md                    # AI usage & phase log
├── README.md                    # Quick start and project overview
├── vercel.json                  # Vercel PHP deployment routing configuration
├── app/
│   ├── Controllers/             # BaseController + 13 domain controllers (Audit, Auth, Dashboard, Deposit, Expense, Export, FinancialPeriod, GoogleAuth, Group, Home, IndividualExpense, Notification, Profile)
│   ├── Core/                    # App, Auth, Autoloader, Config, Csrf, Database, DbSessionHandler, Env, ErrorHandler, HttpException, Logger, Request, Router, Session, Url, View
│   ├── Helpers/                 # Csv, Html, JsonResponse, Money, Validator
│   ├── Middleware/              # Middleware interface, CsrfMiddleware, AuthMiddleware, GuestMiddleware
│   ├── Models/                  # AuditLog, Expense, ExpenseSplit, FinancialPeriod, Group, GroupDeposit, GroupMember, IndividualExpense, MembershipHistory, Notification, OAuthAccount, User
│   └── Services/                # AuditService, AuthService, BalanceService, DashboardService, DepositService, ExpenseService, ExportService, FinancialPeriodService, GoogleApiClientAdapter, GoogleOAuthService, GroupService, IndividualExpenseService, NotificationService, SplitService
├── config/                      # app.php, database.php
├── database/
│   ├── schema.sql               # Full 13-table MySQL/MariaDB InnoDB DDL
│   ├── seed.sql                 # Initial demo dataset
│   ├── schema.dbml              # DBML schema specification
│   ├── migrate.php              # Idempotent INFORMATION_SCHEMA upgrade runner
│   └── migrations/              # SQL migration scripts (group_deposits, major_upgrade, remove_settlements & google_oauth)
├── docs/                        # Proposal, requirements, auth, design docs, audit report, user guide, code walkthrough
├── public/                      # Apache / PHP-S document root (index.php, .htaccess, assets/css, assets/js)
├── routes/                      # web.php, api.php
├── storage/logs/                # Daily redacted runtime logs (app-YYYY-MM-DD.log)
├── tests/                       # 14 PHP CLI test suites (102 test cases total)
└── views/                       # Layouts, partials, pages, monthly reports, notifications, error views
```

### 2.2 Complete Registered Routes (`routes/web.php` & `routes/api.php`)

| Method & URI | Middleware | Handler | Authorization Scope |
|---|---|---|---|
| `GET /` | — | `HomeController@index` | Public |
| `GET /signup`, `POST /signup` | `GuestMiddleware` | `AuthController@showSignup` / `@signup` | Guest only |
| `GET /login`, `POST /login` | `GuestMiddleware` | `AuthController@showLogin` / `@login` | Guest only |
| `GET /auth/google` | `GuestMiddleware` | `GoogleAuthController@redirectToGoogle` | Guest only |
| `GET /auth/google/callback` | — | `GoogleAuthController@callback` | One-time OAuth `state` verified (auth or profile link) |
| `POST /logout` | `AuthMiddleware` | `AuthController@logout` | Authenticated |
| `GET /dashboard` | `AuthMiddleware` | `DashboardController@index` | Authenticated |
| `GET /profile`, `POST /profile`, `POST /profile/password` | `AuthMiddleware` | `ProfileController@show` / `@update` / `@updatePassword` | Authenticated self |
| `POST /profile/google/connect`, `.../disconnect` | `AuthMiddleware` | `GoogleAuthController@connect` / `@disconnect` | Authenticated self (CSRF + lockout-guarded) |
| `GET /notifications`, `POST /notifications/read-all`, `POST /notifications/{id}/read` | `AuthMiddleware` | `NotificationController@index` / `@markAllRead` / `@markRead` | Authenticated recipient |
| `GET /groups`, `GET /groups/create`, `POST /groups` | `AuthMiddleware` | `GroupController@index` / `@create` / `@store` | Authenticated |
| `GET /groups/{id}` | `AuthMiddleware` | `GroupController@show` | Active group member |
| `GET /groups/{id}/edit`, `POST /groups/{id}`, `POST /groups/{id}/delete` | `AuthMiddleware` | `GroupController@edit` / `@update` / `@destroy` | Group Admin (`update` blocked when closed) |
| `POST /groups/{id}/close`, `POST /groups/{id}/reopen` | `AuthMiddleware` | `GroupController@close` / `@reopen` | Group Admin |
| `POST /groups/{id}/leave` | `AuthMiddleware` | `GroupController@leave` | Active member (last-admin protected) |
| `POST /groups/{id}/members`, `.../remove`, `.../role` | `AuthMiddleware` | `GroupController@addMember` / `@removeMember` / `@changeRole` | Group Admin (blocked when closed) |
| `POST /groups/{id}/periods`, `GET .../periods/{periodId}` | `AuthMiddleware` | `FinancialPeriodController@store` / `@show` | Create: Admin; View report: Member |
| `POST /groups/{id}/periods/{periodId}/publish` / `/close` / `/reopen` | `AuthMiddleware` | `FinancialPeriodController@publish` / `@close` / `@reopen` | Group Admin |
| `POST /groups/{id}/deposits`, `.../{depositId}`, `.../{depositId}/reverse` / `/delete` | `AuthMiddleware` | `DepositController@store` / `@update` / `@reverse` / `@destroy` | Group Admin (`403` for members, `409` if closed) |
| `POST /groups/{id}/individual-expenses`, `.../{itemId}`, `.../{itemId}/reverse` | `AuthMiddleware` | `IndividualExpenseController@store` / `@update` / `@reverse` | Group Admin (`403` for members, `409` if closed) |
| `GET /groups/{id}/expenses/create`, `POST /groups/{id}/expenses` | `AuthMiddleware` | `ExpenseController@create` / `@store` | Group Admin (`403` for members, `409` if closed) |
| `GET /groups/{id}/expenses/{expenseId}/edit`, `POST .../{expenseId}`, `.../reverse`, `.../delete` | `AuthMiddleware` | `ExpenseController@edit` / `@update` / `@reverse` / `@destroy` | Group Admin (`403` for members, `409` if closed) |
| `GET /groups/{id}/export` | `AuthMiddleware` | `ExportController@groupCsv` | Active member (private fines masked for members) |
| `GET /api/health` | — | `HomeController@health` | Public health check |
| `GET /api/dashboard` | `AuthMiddleware` | `DashboardController@apiSummary` | Authenticated self |
| `GET /api/groups/{id}/dashboard` | `AuthMiddleware` | `DashboardController@apiGroupDashboard` | Active member (`individual_charges` privacy-scoped) |
| `GET /api/groups/{id}/audit-logs` | `AuthMiddleware` | `AuditController@apiIndex` | Active member (`individual_expense` logs privacy-scoped) |
| `GET /api/groups/{id}/expenses` | `AuthMiddleware` | `ExpenseController@apiList` | Active member |
| `GET /api/groups/{id}/eligible-members` | `AuthMiddleware` | `ExpenseController@apiEligibleMembers` | Active member (eligibility for `?date=YYYY-MM-DD`) |
| `GET /api/groups/{id}/individual-expenses` | `AuthMiddleware` | `IndividualExpenseController@apiList` | Admin: all; Member: self only |
| `GET /api/groups/{id}/periods` | `AuthMiddleware` | `FinancialPeriodController@apiIndex` | Active member |
| `GET /api/notifications`, `POST .../read-all`, `POST .../{id}/read` | `AuthMiddleware` | `NotificationController@apiIndex` / `@markAllRead` / `@markRead` | Authenticated recipient |

---

## 3. Complete Database Schema (13 InnoDB Tables)

Defined identically in [database/schema.sql](file:///c:/xampp/htdocs/SplitMate/database/schema.sql) and [database/schema.dbml](file:///c:/xampp/htdocs/SplitMate/database/schema.dbml).

### 3.1 `users` & `oauth_accounts`
- `users`: `id` (`INT UNSIGNED` PK), `full_name` (`VARCHAR(100)`), `email` (`VARCHAR(255)` UK `uk_users_email`), `password_hash` (`VARCHAR(255)` NULL for OAuth-only accounts), `created_at` (`TIMESTAMP`), `updated_at` (`TIMESTAMP` auto-update).
- `oauth_accounts`: `id` (`INT UNSIGNED` PK), `user_id` (FK `users.id` CASCADE), `provider` (`VARCHAR(32)` default `'google'`), `provider_user_id` (`VARCHAR(255)`), `provider_email` (`VARCHAR(255)`), `created_at`, `updated_at`. Unique: `uk_oauth_provider_user (provider, provider_user_id)`, `uk_oauth_user_provider (user_id, provider)`. Index: `idx_oauth_user_id`.

### 3.2 `groups` *(always backticked in SQL)*
- `id` (`INT UNSIGNED` PK), `name` (`VARCHAR(100)`), `description` (`VARCHAR(500)` NULL), `created_by` (FK `users.id` RESTRICT), `currency_code` (`CHAR(3)` default `'USD'`), `group_type` (`ENUM('one_time','monthly')` default `'one_time'`), `start_date` (`DATE`), `end_date` (`DATE` NULL, CHECK `end_date IS NULL OR end_date >= start_date`), `status` (`ENUM('active','closed')` default `'active'`), `closed_at` (`DATETIME` NULL), `closed_by` (FK `users.id` NULL RESTRICT), `created_at` (`TIMESTAMP`). Index: `idx_groups_type_status`.

### 3.3 `group_members`
- `id` (`INT UNSIGNED` PK), `group_id` (FK `groups.id` CASCADE), `user_id` (FK `users.id` RESTRICT), `role` (`ENUM('admin','member')`), `status` (`ENUM('active','inactive')`), `joined_at` (`TIMESTAMP`). Unique: `uk_group_members_group_user (group_id, user_id)`. Index: `idx_group_members_user`.

### 3.4 `membership_history`
- `id` (`INT UNSIGNED` PK), `group_id` (FK `groups.id` CASCADE), `user_id` (FK `users.id` RESTRICT), `role` (`ENUM('admin','member')`), `effective_from` (`DATE`), `effective_to` (`DATE` NULL, CHECK `effective_to IS NULL OR effective_to >= effective_from`), `added_by` (FK `users.id` NULL RESTRICT), `removed_by` (FK `users.id` NULL RESTRICT), `note` (`VARCHAR(255)` NULL), `created_at` (`TIMESTAMP`). Indexes: `idx_membership_history_eligibility`, `idx_membership_history_group_user`.

### 3.5 `financial_periods`
- `id` (`INT UNSIGNED` PK), `group_id` (FK `groups.id` CASCADE), `period_key` (`CHAR(7)` `YYYY-MM`), `label` (`VARCHAR(100)`), `start_date` (`DATE`), `end_date` (`DATE`, CHECK `end_date >= start_date`), `status` (`ENUM('open','closed')`), `published_at` (`DATETIME` NULL), `published_by` (FK `users.id` NULL RESTRICT), `closed_at` (`DATETIME` NULL), `closed_by` (FK `users.id` NULL RESTRICT), `created_by` (FK `users.id` RESTRICT), `created_at` (`TIMESTAMP`). Unique: `uk_financial_periods_group_key`.

### 3.6 `group_deposits`
- `id` (`INT UNSIGNED` PK), `group_id` (FK `groups.id` CASCADE), `user_id` (FK `users.id` RESTRICT), `financial_period_id` (FK `financial_periods.id` NULL `SET NULL`), `amount` (`DECIMAL(10,2)` CHECK `amount > 0`), `payment_method` (`VARCHAR(50)` NULL), `note` (`VARCHAR(255)` NULL), `deposit_date` (`DATE`), `status` (`ENUM('active','reversed')`), `created_by`, `updated_by`, `updated_at`, `reversed_by`, `reversed_at`, `reversal_reason` (`VARCHAR(255)` NULL), `created_at`.

### 3.7 `expenses`
- `id` (`INT UNSIGNED` PK), `group_id` (FK `groups.id` CASCADE), `paid_by` (FK `users.id` NULL RESTRICT — `NULL` denotes paid from shared Group Balance), `financial_period_id` (FK `financial_periods.id` NULL `SET NULL`), `category` (`VARCHAR(50)` default `'other'`), `description` (`VARCHAR(255)`), `amount` (`DECIMAL(10,2)` CHECK `amount > 0`), `expense_date` (`DATE`), `status` (`ENUM('active','reversed')`), `created_by`, `updated_by`, `updated_at`, `reversed_by`, `reversed_at`, `reversal_reason`, `created_at`. Indexes include `idx_expenses_group_status_date`, `idx_expenses_category`.

### 3.8 `expense_splits`
- `id` (`INT UNSIGNED` PK), `expense_id` (FK `expenses.id` CASCADE), `user_id` (FK `users.id` RESTRICT), `amount` (`DECIMAL(10,2)` CHECK `amount > 0`). Unique: `uk_expense_splits_expense_user (expense_id, user_id)`.

### 3.9 `individual_expenses`
- `id` (`INT UNSIGNED` PK), `group_id` (FK `groups.id` CASCADE), `user_id` (FK `users.id` RESTRICT), `financial_period_id` (FK `financial_periods.id` NULL `SET NULL`), `expense_type` (`ENUM('fine','penalty','extra_bill','custom')`), `description` (`VARCHAR(255)`), `amount` (`DECIMAL(10,2)` CHECK `amount > 0`), `expense_date` (`DATE`), `status` (`ENUM('active','reversed')`), `created_by`, `updated_by`, `updated_at`, `reversed_by`, `reversed_at`, `reversal_reason`, `created_at`.

### 3.10 `audit_logs`
- `id` (`INT UNSIGNED` PK), `group_id` (FK `groups.id` CASCADE), `actor_user_id` (FK `users.id` RESTRICT), `entity_type` (`VARCHAR(40)`), `entity_id` (`INT UNSIGNED`), `action` (`VARCHAR(40)`), `target_user_id` (FK `users.id` NULL RESTRICT), `before_state` (`MEDIUMTEXT` JSON), `after_state` (`MEDIUMTEXT` JSON), `reason` (`VARCHAR(255)` NULL), `created_at` (`TIMESTAMP`).

### 3.11 `notifications`
- `id` (`INT UNSIGNED` PK), `user_id` (FK `users.id` CASCADE), `group_id` (FK `groups.id` CASCADE), `notification_type` (`VARCHAR(50)`), `title` (`VARCHAR(140)`), `message` (`VARCHAR(500)`), `related_entity_type` (`VARCHAR(40)` NULL), `related_entity_id` (`INT UNSIGNED` NULL), `is_read` (`TINYINT(1)` default `0`), `read_at` (`DATETIME` NULL), `created_at` (`TIMESTAMP`).

### 3.12 `sessions`
- `id` (`VARCHAR(128)` PK), `payload` (`MEDIUMTEXT`), `last_activity` (`INT UNSIGNED`), index `idx_sessions_last_activity`.

---

## 4. Relationships & Upgrade Migration

```mermaid
erDiagram
    users ||--o{ groups : "creates/closes"
    groups ||--o{ group_members : "contains"
    groups ||--o{ membership_history : "eligibility stints"
    groups ||--o{ financial_periods : "monthly cycles"
    groups ||--o{ group_deposits : "shared deposits"
    groups ||--o{ expenses : "shared expenses"
    expenses ||--o{ expense_splits : "equal shares"
    groups ||--o{ individual_expenses : "member fines/bills"
    groups ||--o{ audit_logs : "audit snapshots"
    groups ||--o{ notifications : "member alerts"
    financial_periods ||--o{ group_deposits : "period"
    financial_periods ||--o{ expenses : "period"
    financial_periods ||--o{ individual_expenses : "period"
```

### Non-Destructive Database Migration (`database/migrate.php`)
When upgrading an existing SplitMate installation, [database/migrate.php](file:///c:/xampp/htdocs/SplitMate/database/migrate.php) checks `INFORMATION_SCHEMA`, runs idempotent DDL additions from `database/migrations/2026_12_10_major_upgrade.sql`, backfills `groups.start_date`, seeds `membership_history` stints from historical activity, creates matching `financial_periods` for legacy records, links existing deposits and expenses to their period IDs without overwriting historical data, and ensures `0` unlinked rows remain.

---

## 5. Security & Financial Design Highlights

1. **Strict Backend Admin Enforcement:** Every financial mutation (`DepositService`, `ExpenseService`, `IndividualExpenseService`, `FinancialPeriodService`, `GroupService` lifecycle/member actions) enforces `GroupService::requireAdmin()` server-side (`403 Forbidden`) and rejects writes on closed groups or closed periods (`409 Conflict`).
2. **Privacy Isolation:** Regular group members see shared deposits, expenses, balances, and monthly reports, while other members' individual fines/extra bills are masked in `DashboardService::groupDashboard()`, `IndividualExpenseService::forGroup()`, `ExportService::buildGroupCsv()`, `AuditService::groupFeed()`, `FinancialPeriodService::report()`, and UI templates.
3. **Late-Joiner Protection:** Server-side verification in `ExpenseService::validateAndVerifyMembers()` calls `GroupService::isUserEligibleOnDate($groupId, $participantId, $expenseDate)` against `membership_history` and rejects backdated inclusion of late joiners.
4. **Transactional Atomicity:** Financial inserts/edits/reversals wrap row locking (`Group::lockRow()`), ledger writes, `AuditService` logs, and `NotificationService` alerts inside `Database::transaction()`.
5. **Web Hardening:** PDO prepared statements (`ATTR_EMULATE_PREPARES => false`), global CSRF token checking (`hash_equals`), `Cache-Control: no-store` on authenticated responses, `Html::e()` escaping, CSV formula neutralization, Apache `.htaccess` protection, and redacted logging.

---

## 6. Running the Project & Automated Tests

- **Local PHP CLI Dev Server:** `C:\xampp\php\php.exe -S 127.0.0.1:8000 -t public`
- **All Automated Suites (13 suites, 92 tests):**
  ```powershell
  Get-ChildItem tests\*Test.php | Sort-Object Name | ForEach-Object { C:\xampp\php\php.exe $_.FullName }
  ```
