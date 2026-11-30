# SplitMate — Project Proposal

**Project Title:** SplitMate — Shared Expense and Debt Tracker  
**Category:** University Final Project (Full-Stack Web Application)  
**Technology Stack:** Vanilla PHP 8+ (OOP MVC + Services), MySQL 8+ (InnoDB / PDO), Tailwind CSS (Play CDN), Chart.js 4.4.7, Vanilla JavaScript (Fetch API)  
**Author:** Shahan Musthakim  
**Date:** 2026-11-30  

---

## 1. Problem Statement

When groups of people — roommates, university students, travel companions, or small project teams — share everyday costs such as rent, utilities, groceries, meals, or travel bills, tracking who paid what and who owes whom quickly breaks down. Informal tracking via chat threads, spreadsheets, or memory is error-prone, lacks an audit trail, introduces rounding discrepancies, and frequently creates disputes.

**SplitMate** solves this problem by providing a transparent, auditable web application where group members record shared expenses, automatically split costs equally down to the exact cent, inspect dynamically derived net and pairwise balances, record verified partial or full debt settlements, analyze spending with interactive charts, and export spreadsheet-safe history.

---

## 2. Target Users

| User Segment | Typical Use Case | Key Need |
|---|---|---|
| **University Students** | Dorms, shared apartments, cafeteria runs, and group study supplies | Fast browser access with no app install and transparent math |
| **Roommates** | Monthly rent, electricity, Wi-Fi, groceries, and household supplies | Clear record of recurring bills and partial settlements over time |
| **Small Teams** | Shared workspace snacks, hackathon costs, or team subscriptions | Role-separated admin and member controls without clutter |
| **Friends on Trips** | Group accommodation, fuel, tickets, and dining during weekend trips | Pairwise balance visibility and clean final settlement |

---

## 3. Core Features (Implemented in Final Application)

### 3.1 Authentication & User Profile Management
- Secure registration (`/signup`) with full-name, unique email, strong password rules (minimum 8 characters, uppercase, lowercase, digit), and confirmation validation.
- Login (`/login`) with `password_verify()`, generic credential error messages, session fixation prevention (`Session::regenerate()`), and CSRF token regeneration.
- Server-side session logout (`POST /logout`) and cache-control hardening (`no-store`) on authenticated responses.
- Profile management (`/profile`) allowing users to update their display name and change their password after verifying their current password.

### 3.2 Group Management & Role-Based Permissions
- Create groups (`/groups/create`) with name, optional description (up to 500 characters), and fixed display currency (`USD`, `EUR`, `GBP`, `BDT`, `INR`, `CAD`, `AUD`).
- Automatic `admin` assignment to the group creator; admins can add registered users by email, promote/demote roles (`admin` / `member`), remove members, edit group metadata, and delete groups (`ON DELETE CASCADE`).
- Last-admin safeguard preventing removal or demotion of the final active admin, and soft-deactivation (`status = 'inactive'`) when members leave or are removed so historical expense and settlement ledgers stay intact.

### 3.3 Expense Recording & Deterministic Equal Splitting
- Record, edit, and delete group expenses with description, positive amount (`0.01` to `999,999.99`), date (`YYYY-MM-DD`), payer, and selected active participants.
- Live client-side split preview alongside authoritative server-side equal splitting via `SplitService` using integer-cent arithmetic (`Money` helper) with deterministic `+1` cent remainder distribution to the first participants in order.
- Search by description (`LIKE`-escaped), filter by payer or date range (`date_from` / `date_to`), and paginate group expense lists (8 items per page in `groups/show`), plus Fetch API expense submission and deletion.
- Strict authorization: any active member can view/add expenses; only a group admin or the expense creator can edit or delete an expense.

### 3.4 Dynamic Balance Engine & Concurrency-Safe Settlements
- Real-time balances derived dynamically from `expenses`, `expense_splits`, and `confirmed` `settlements` inside `BalanceService` — never stored as mutable cached balance columns.
- Zero-sum invariant enforcement across all active and historical participants in each group, plus net pairwise debt summaries ("You owe X" / "X owes you").
- Transactional settlement modal (`POST /groups/{id}/settlements`) with MySQL `FOR UPDATE` row locking (`Group::lockRow()` and `BalanceService::pairwiseOwedCents(..., true)`), server-side overpayment rejection, spoofed-payer rejection, and single-use `submission_token` protection against double submission.
- Global Settlement History page (`/settlements`) with filtering by group and direction (`All settlements`, `Paid by me`, `Paid to me`).

### 3.5 Interactive Dashboard & Analytics
- Real-time KPI summary cards on `/dashboard` loaded via Fetch (`GET /api/dashboard`): **Total groups**, **You paid**, **You owe**, and **Owed to you**.
- Interactive **Chart.js 4.4.7** charts:
  - **Monthly expenses** bar chart comparing **Your share** vs. **Paid by you** across a toggleable **6-month** or **12-month** range.
  - **Spending by group** doughnut chart showing total shared expenses per group.
- Recent balances, recent expenses (up to 5), recent confirmed settlements (up to 5), skeleton loading states, empty-group states, and retryable error states.

### 3.6 Spreadsheet-Safe CSV Export
- Group members can export any authorized group's combined expense and settlement history (`GET /groups/{id}/export`).
- RFC 4180 CSV encoding with UTF-8 BOM for spreadsheet compatibility, safe filename generation (`splitmate-{group-slug}-{date}.csv`), numeric precision normalization, no exposure of user emails or password hashes, and CSV formula-injection neutralization (`Csv::sanitizeCell()`).

### 3.7 Security & Audit Hardening
- Global `CsrfMiddleware`, `AuthMiddleware`, `GuestMiddleware`, PDO real prepared statements (`ATTR_EMULATE_PREPARES => false`), `Html::e()` output escaping, `ErrorHandler` + redacted `Logger`, Apache `.htaccess` protection against internal directories/dotfiles/`AI_LOG.md`, and 60 automated tests across 7 suites (`tests/*.php`).

### 3.8 Independent Developer Feature — User-Specific Dark Mode
- **Requirement:** At least one feature must be implemented independently by the developer without AI-generated code.
- **Selected Feature:** User-specific Dark Mode preference (CSS variables, DOM toggle, database persistence across refreshes and login sessions).
- **Current Status:** Pending developer implementation/merge into the repository (verified absent from the current codebase during Phase 10 audit).

---

## 4. What Makes SplitMate Interesting

1. **Framework-Free Modular OOP Architecture:** Built cleanly on vanilla PHP 8+ without Laravel or Symfony, featuring a custom PSR-4 autoloader, base-path-aware regex router supporting both XAMPP `htdocs` subpaths and Apache VirtualHosts, middleware pipeline, and clean Controller -> Service -> Model separation.
2. **Exact Integer-Cent Financial Math:** Every calculation converts validated decimal amounts (`DECIMAL(10,2)`) into integer cents (`App\Helpers\Money`), eliminating binary floating-point rounding drift and guaranteeing `array_sum($shares) === $totalCents` and group zero-sum invariants.
3. **Single-Source-of-Truth Ledger:** Rather than updating fragile cached `balance` columns across multiple tables, balances are computed directly from immutable expense, split, and confirmed settlement records.
4. **Concurrency-Safe Settlement Validation:** Settlement writes lock the group row and recompute pairwise debt inside an ACID transaction (`FOR UPDATE` on MySQL) while pairing forms with single-use session submission tokens, preventing race-condition overpayments and double clicks.
5. **Defense-in-Depth CSV & Web Security:** Incorporates formula-injection sanitization on exported text cells, wildcard escaping in search filters, `Y-m-d` query filter sanitization for MySQL strict mode, `no-store` caching headers on private pages, and redacted diagnostic logging.

---

## 5. System Architecture Overview

SplitMate follows a layered MVC + Service architecture:

- **Entry & Core (`public/index.php`, `app/Core/`):** Front controller loads `.env`, initializes timezone/error handling/session, runs global `CsrfMiddleware`, and dispatches `routes/web.php` and `routes/api.php` via `Router`.
- **Middleware (`app/Middleware/`):** `CsrfMiddleware`, `AuthMiddleware`, `GuestMiddleware`.
- **Controllers (`app/Controllers/`):** Thin HTTP adapters (`AuthController`, `ProfileController`, `DashboardController`, `GroupController`, `ExpenseController`, `SettlementController`, `ExportController`, `HomeController`).
- **Services (`app/Services/`):** Domain rules, transactions, and server-side authorization (`AuthService`, `GroupService`, `ExpenseService`, `SplitService`, `BalanceService`, `SettlementService`, `DashboardService`, `ExportService`).
- **Models (`app/Models/`):** Prepared-statement PDO repositories (`User`, `Group`, `GroupMember`, `Expense`, `ExpenseSplit`, `Settlement`).
- **Views & Assets (`views/`, `public/assets/`):** Escaped PHP templates with Tailwind CSS utility styling, Chart.js 4.4.7, and vanilla Fetch JS modules (`app.js`, `auth.js`, `groups.js`, `expenses.js`, `settlements.js`, `dashboard.js`).

---

## 6. Database Entities (Implemented Schema)

| Table | Responsibility |
|---|---|
| `users` | Registered user accounts, unique lowercase emails, and `password_hash` credentials |
| `groups` | Shared expense groups, creator reference, and fixed 3-letter `currency_code` |
| `group_members` | Active/inactive memberships (`role`: `admin`/`member`, `status`: `active`/`inactive`) preserving historical attribution |
| `expenses` | Group expense header records (`amount > 0`, `paid_by`, `expense_date`, `created_by`) |
| `expense_splits` | Per-participant equal split rows (`expense_splits.amount > 0`, unique `(expense_id, user_id)`) |
| `settlements` | Inter-member debt repayments (`paid_by != paid_to`, `status`: `confirmed`/`pending`) |

---

## 7. Constraints, Assumptions & Project Success Criteria

### Constraints
- Runs on XAMPP (Apache + MySQL + PHP 8+) without external backend or frontend frameworks.
- Developer implements at least one feature (User-Specific Dark Mode) independently without AI code generation.

### Assumptions
- Single display currency per group; typical group size of 2–15 active members.
- Users access the application via modern desktop or mobile browsers with JavaScript enabled for interactive charts and Fetch actions (standard HTML form submissions work cleanly across core flows).

### Success Status Summary
- ✅ Authentication, profile editing, and password updates implemented and tested (`tests/AuthTest.php`: 12/12).
- ✅ Group management, role permissions, and history preservation implemented and tested (`tests/GroupTest.php`: 10/10).
- ✅ Equal expense splitting, edit/delete authorization, and filters implemented and tested (`tests/ExpenseTest.php`: 10/10).
- ✅ Dynamic zero-sum balances and concurrency-safe settlements implemented and tested (`tests/BalanceAndSettlementTest.php`: 10/10).
- ✅ Dashboard statistics, Fetch API loading, and Chart.js charts implemented and tested (`tests/DashboardTest.php`: 6/6).
- ✅ CSV export with formula-injection protection implemented and tested (`tests/ExportTest.php`: 6/6).
- ✅ Security audit & hardening completed (`tests/SecurityAuditTest.php`: 6/6; 60/60 automated tests total).
- ⏳ **Pending Developer Completion:** Independent Dark Mode implementation, live `.env` + MySQL/Apache runtime QA, real application screenshots, and reaching 30+ meaningful commits on GitHub.
