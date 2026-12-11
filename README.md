# SplitMate — Group Deposit, Expense, Individual Charge & Fund Management System

**SplitMate** is a framework-free **PHP 8+ OOP**, **MySQL 8+ / MariaDB (InnoDB / PDO)**, **Tailwind CSS**, **Chart.js**, and **Vanilla JavaScript (Fetch API)** web application for shared households, student hostels/messes, trips, events, and small teams to manage member deposits, shared group expenses, individual fines/extra bills, monthly financial cycles, real-time balances, audit trails, in-app notifications, and spreadsheet-safe CSV exports.

---

## Features

- **Authentication & User Profile:** Registration with live password-strength feedback, secure login (`password_hash` / `password_verify`), **Google OAuth 2.0 Sign-In & Profile Account Linking** (`google/apiclient`, verified ID tokens, `sub`-based identity, no silent email merging), session fixation protection, `no-store` cache control on private routes, profile name updates, and password management (see [docs/AUTHENTICATION.md](file:///c:/xampp/htdocs/SplitMate/docs/AUTHENTICATION.md)).
- **Role-Based Financial Control (`Admin` vs Read-Only `Member`):** Strict backend authorization (`GroupService::requireAdmin`) ensures only Group Admins can record, edit, or reverse deposits, group expenses, individual fines/extra bills, financial periods, or group lifecycle transitions. Members have transparent read-only access to shared finances and privacy-scoped personal charges.
- **Group Types & Closed Lifecycle (`one_time` vs `monthly`):** Create **One-Time** groups (trips, tours, events with start/optional end dates) or **Monthly** groups (hostels, messes, shared apartments). Admins can close finished groups (making financial records and membership read-only) or reopen them with full audit logging and member notifications.
- **Member Deposit Management:** Admin-only deposits into the shared Group Balance with optional payment method, reference note, and automatic monthly period association. Supports editing and non-destructive soft-reversal (`status = 'reversed'`) with pool overdraft protection and transactional notifications.
- **Group Expenses, Categories & Deterministic Equal Splitting:** Supports paying from shared Group Balance (`paid_by = NULL`) or optional out-of-pocket member payers (`food`, `electricity`, `gas`, `internet`, `rent`, `transportation`, `maintenance`, `supplies`, `other`). Authoritative integer-cent equal splitting (`SplitService`) with live client preview, search, category/payer/period/date filtering, pagination (8 per page), edit, and soft-reversal.
- **Late-Joining Member Rule (`membership_history`):** Tracks effective join/leave date windows per member stint. Expenses recorded before a member's `effective_from` date cannot include them automatically on server or UI (`GET /api/groups/{id}/eligible-members`), and monthly reports flag partial-month participation clearly without assuming full-month liability.
- **Individual Expenses, Fines, Penalties & Extra Bills:** Assign targeted one-member charges (`fine`, `penalty`, `extra_bill`, `custom`) without splitting across other members or reducing shared Group Balance. Visible to admins for management and privacy-scoped to the affected user only for non-admin members.
- **Financial Dashboards (Global & Per-Group):**
  - **Per-Group Financial Dashboard** (`/groups/{id}`, `GET /api/groups/{id}/dashboard`): Period filter, Total Deposit, Total Group Expense, Individual Expenses, Current Group Balance (`Deposits - Group Expenses`), Total Members, category breakdown bars, and expandable member-wise deposit histories.
  - **Global Analytics Dashboard** (`/dashboard`, `GET /api/dashboard`): Total groups, paid/deposited totals, payables/receivables, personal fines & extra bills card, **Chart.js 4.4.7** 6/12-month bar chart, and group spending doughnut chart.
- **Monthly Financial Periods & Published Reports:** Track open/closed monthly cycles (`YYYY-MM`), inspect dedicated period reports (`/groups/{id}/periods/{periodId}`), and publish monthly statements that notify all active group members transactionally.
- **Transactional Audit Trail & In-App Notifications:** Every deposit, group expense, individual charge, period closure/publication, and group lifecycle change records an immutable `audit_logs` snapshot (`before_state` / `after_state`) and dispatches user-scoped notifications accessible via the header bell dropdown (Fetch API) and `/notifications` inbox.
- **Dynamic Balance Engine:** Integer-cent net/pairwise balance engine (`BalanceService`) unifying deposits, pool shares, and optional out-of-pocket expenses (`Current Balance = Total Deposits - Total Group Expenses`, keeping individual charges separate).
- **RFC 4180 CSV Export:** Group history export (`GET /groups/{id}/export`) covering active group expenses, deposits, and visible individual charges with UTF-8 BOM, sanitized filename, privacy masking of other members' fines for regular members, and CSV formula-injection neutralization.
- **Independent Feature *(Pending Merge)*:** User-specific **Dark Mode** is reserved for independent developer implementation without AI (not yet added to the repository; see [docs/TEST_REPORT.md](file:///c:/xampp/htdocs/SplitMate/docs/TEST_REPORT.md)).

---

## Technology Stack

- **Backend:** PHP 8.0+ (strict types, custom PSR-4 autoloader, MVC + Service architecture, PDO)
- **Database:** MySQL 8.0+ / MariaDB (`InnoDB`, `utf8mb4_unicode_ci`, 12 normalized tables)
- **Frontend:** Tailwind CSS (Play CDN), Chart.js `4.4.7` (jsDelivr CDN), Vanilla ES6 JavaScript (`Fetch API`)
- **Web Server:** Apache (XAMPP) with `mod_rewrite`
- **Automated Tests:** 13 self-contained PHP CLI test suites (`92` tests total using isolated SQLite PDO databases)

---

## Repository Structure

```text
SplitMate/
├── api/                 # Vercel serverless entrypoint (index.php)
├── app/
│   ├── Controllers/     # Audit, Auth, Base, Dashboard, Deposit, Expense, Export, FinancialPeriod, Group, Home, IndividualExpense, Notification, Profile
│   ├── Core/            # App, Auth, Autoloader, Config, Csrf, Database, DbSessionHandler, Env, ErrorHandler, HttpException, Logger, Request, Router, Session, Url, View
│   ├── Helpers/         # Csv, Html, JsonResponse, Money, Validator
│   ├── Middleware/      # AuthMiddleware, CsrfMiddleware, GuestMiddleware, Middleware
│   ├── Models/          # AuditLog, Expense, ExpenseSplit, FinancialPeriod, Group, GroupDeposit, GroupMember, IndividualExpense, MembershipHistory, Notification, User
│   └── Services/        # AuditService, AuthService, BalanceService, DashboardService, DepositService, ExpenseService, ExportService, FinancialPeriodService, GroupService, IndividualExpenseService, NotificationService, SplitService
├── config/              # app.php, database.php
├── database/
│   ├── schema.sql       # Full 12-table InnoDB schema
│   ├── seed.sql         # Initial demo dataset
│   ├── schema.dbml      # DBML specification
│   ├── migrate.php      # Idempotent schema upgrade runner
│   └── migrations/      # SQL upgrade scripts
├── docs/                # Complete project documentation & test report
├── public/              # Web root (index.php, .htaccess, assets/css, assets/js)
├── routes/              # web.php, api.php
├── storage/logs/        # Daily redacted application logs
├── tests/               # 13 PHP CLI test suites (98 tests)
└── views/               # Layouts, partials, pages, monthly reports, notifications, error views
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
- `SESSION_SAMESITE=Lax` (required for Google OAuth callback sessions)
- `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI` (see [docs/AUTHENTICATION.md](file:///c:/xampp/htdocs/SplitMate/docs/AUTHENTICATION.md) for Google Cloud Console setup)

Install PHP dependencies via Composer (`google/apiclient`):
```powershell
composer install
```

### 3. Import MySQL Schema or Upgrade an Existing Database
Create the `splitmate` database (`utf8mb4_unicode_ci`), then import `database/schema.sql` and optionally `database/seed.sql`:
```powershell
mysql -u root -p -e "CREATE DATABASE IF NOT EXISTS splitmate CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -u root -p splitmate < C:\xampp\htdocs\SplitMate\database\schema.sql
mysql -u root -p splitmate < C:\xampp\htdocs\SplitMate\database\seed.sql
```
If upgrading an older existing SplitMate database while preserving all historical data, run the idempotent migration runner:
```powershell
C:\xampp\php\php.exe C:\xampp\htdocs\SplitMate\database\migrate.php
```

### 4. Start Apache & Access SplitMate
Start **Apache** and **MySQL** in XAMPP Control Panel (or `MySQL80`), then open one of:
- **Subfolder URL (zero Apache config):** `http://localhost/SplitMate/`
- **VirtualHost URL (optional):** Configure `DocumentRoot "C:/xampp/htdocs/SplitMate/public"` in `httpd-vhosts.conf` with `AllowOverride All`, map `splitmate.local` in `hosts`, and open `http://splitmate.local/`
- **CLI Quick Server (without Apache):** `C:\xampp\php\php.exe -S 127.0.0.1:8000 -t public` and open `http://127.0.0.1:8000/`

Check `GET /api/health` to confirm application and database connectivity.

---

## Running Automated Tests

All 14 test suites run via PHP CLI using isolated SQLite databases (`pdo_sqlite` required):

```powershell
Get-ChildItem tests\*Test.php | ForEach-Object { C:\xampp\php\php.exe $_.FullName }
```

Test suites (`102` tests total):
- [tests/AuthTest.php](file:///c:/xampp/htdocs/SplitMate/tests/AuthTest.php) (`12` tests)
- [tests/BalanceCalculationTest.php](file:///c:/xampp/htdocs/SplitMate/tests/BalanceCalculationTest.php) (`4` tests)
- [tests/DashboardTest.php](file:///c:/xampp/htdocs/SplitMate/tests/DashboardTest.php) (`6` tests)
- [tests/ExpenseTest.php](file:///c:/xampp/htdocs/SplitMate/tests/ExpenseTest.php) (`10` tests)
- [tests/ExportTest.php](file:///c:/xampp/htdocs/SplitMate/tests/ExportTest.php) (`6` tests)
- [tests/FinancialSecurityAndOperationsTest.php](file:///c:/xampp/htdocs/SplitMate/tests/FinancialSecurityAndOperationsTest.php) (`6` tests)
- [tests/GoogleOAuthTest.php](file:///c:/xampp/htdocs/SplitMate/tests/GoogleOAuthTest.php) (`10` tests)
- [tests/GroupFinancialDashboardAndExportTest.php](file:///c:/xampp/htdocs/SplitMate/tests/GroupFinancialDashboardAndExportTest.php) (`4` tests)
- [tests/GroupLifecycleAndPeriodsTest.php](file:///c:/xampp/htdocs/SplitMate/tests/GroupLifecycleAndPeriodsTest.php) (`5` tests)
- [tests/GroupPoolDepositTest.php](file:///c:/xampp/htdocs/SplitMate/tests/GroupPoolDepositTest.php) (`6` tests)
- [tests/GroupTest.php](file:///c:/xampp/htdocs/SplitMate/tests/GroupTest.php) (`10` tests)
- [tests/MajorUpgradeModelsTest.php](file:///c:/xampp/htdocs/SplitMate/tests/MajorUpgradeModelsTest.php) (`8` tests)
- [tests/NotificationAndAuditTest.php](file:///c:/xampp/htdocs/SplitMate/tests/NotificationAndAuditTest.php) (`6` tests)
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
- [Authentication & Google OAuth Guide](file:///c:/xampp/htdocs/SplitMate/docs/AUTHENTICATION.md)
- [Vercel Deployment Guide](file:///c:/xampp/htdocs/SplitMate/docs/VERCEL_DEPLOYMENT.md)
- [User Guide](file:///c:/xampp/htdocs/SplitMate/docs/USER_GUIDE.md)
- [Code Walkthrough](file:///c:/xampp/htdocs/SplitMate/docs/CODE_WALKTHROUGH.md)
- [Security & Functional Audit Test Report](file:///c:/xampp/htdocs/SplitMate/docs/TEST_REPORT.md)
- [AI Usage Log](file:///c:/xampp/htdocs/SplitMate/AI_LOG.md)
