# SplitMate — Project Proposal

**Project Title:** SplitMate — Group Deposit, Expense, Individual Charge & Fund Management System  
**Category:** University Final Project (Full-Stack Web Application)  
**Technology Stack:** Vanilla PHP 8+ (OOP MVC + Services), MySQL 8+ / MariaDB (InnoDB / PDO), Tailwind CSS (Play CDN), Chart.js 4.4.7, Vanilla JavaScript (Fetch API)  
**Author:** Shahan Musthakim  
**Date:** 2026-12-10  

---

## 1. Problem Statement

When groups of people — university students in hostels or messes, roommates, event organizers, trip groups, or small teams — manage pooled funds and shared expenses, informal tracking via messaging apps or ad-hoc spreadsheets breaks down quickly. Common issues include undocumented member deposits, confusion over shared pool funds vs individual charges, accidentally charging late-joining members for expenses incurred before their arrival, rounding drift across decimal splits, and missing accountability when records are altered.

**SplitMate** solves this problem with a role-strict, auditable group fund management system where **Group Admins** manage member deposits, categorized group expenses, targeted individual fines/extra bills, and monthly financial cycles, while **Members** maintain real-time read-only visibility into deposits, balances, monthly reports, notifications, and spreadsheet-safe CSV exports.

---

## 2. Target Users

| User Segment | Typical Use Case | Key Need |
|---|---|---|
| **University Hostels & Messes** | Monthly shared meals, utilities, rent, and late-joiner prorated timelines | Monthly financial cycles, pool deposit tracking, and late-joiner protection |
| **Roommates** | Shared electricity, gas, internet, groceries, and individual extra room bills | Clear separation of shared Group Balance vs individual extra bills |
| **Trips & University Tours** | One-time pooled contributions, transport, lodging, and event closing | `one_time` group type with close/reopen read-only lifecycle |
| **Small Teams** | Managed project treasuries with an admin treasurer and transparent member audits | Admin-only backend write security, immutable `audit_logs`, and CSV export |

---

## 3. Core Features (Implemented in Final Application)

### 3.1 Authentication & User Profile Management
- Secure registration (`/signup`) with full-name, unique email, strong password validation (8+ characters, uppercase, lowercase, digit), and confirmation matching.
- Login (`/login`) with `password_verify()`, generic error messages, session fixation prevention (`Session::regenerate()`), and CSRF token regeneration.
- Server-side logout (`POST /logout`), `no-store` cache control on authenticated responses, and profile/password management (`/profile`).

### 3.2 Group Types, Lifecycle & Role Permissions (`Admin` vs `Member`)
- Create groups (`/groups/create`) specifying `group_type` (**One-Time** `one_time` or **Monthly** `monthly`), `start_date`, optional `end_date`, and currency (`USD`, `EUR`, `GBP`, `BDT`, `INR`, `CAD`, `AUD`).
- **Strict Role Separation:** Only **Group Admins** can perform financial operations (recording/editing/reversing deposits, group expenses, individual charges, recording settlements, opening/closing/publishing financial periods, or managing group status/members). **Members** have strictly read-only financial endpoints on the backend (`403 Forbidden` on unauthorized HTTP mutations).
- **Group Close & Reopen Lifecycle:** Admins can close finished groups (making financial writes and membership read-only with HTTP `409` guards) and reopen them later with full audit logging and member notifications.
- **Last-Admin & History Protection:** Blocks removing or demoting the last remaining admin, and tracks active/ended stints in `membership_history`.

### 3.3 Member Deposit Management & Shared Group Balance
- Admins record member deposits (`POST /groups/{id}/deposits`) with amount (`DECIMAL(10,2)`), date, optional `payment_method`, note, and resolved financial period.
- Supports editing (`POST /groups/{id}/deposits/{depositId}`) and soft-reversing (`POST /groups/{id}/deposits/{depositId}/reverse`) deposits while blocking changes that would overdraw already spent Group Balance (`409`/`422`), preserving full audit trails and notifying the affected member transactionally.

### 3.4 Categorized Group Expenses, Late-Joiner Rule & Deterministic Splitting
- Expenses default to paying from **Group Balance** (`paid_by = NULL`, preventing pool overdrafts inside database transactions) or optionally out of pocket by a specific member.
- Supports structured expense categories (`food`, `electricity`, `gas`, `internet`, `rent`, `transportation`, `maintenance`, `supplies`, `other`), soft-reversals (`status = 'reversed'`), search, category/source/period/date filters, and 8-per-page pagination.
- **Late-Joining Member Enforcement:** Uses `membership_history` (`effective_from` / `effective_to`) on both the server and client (`GET /api/groups/{id}/eligible-members?date=YYYY-MM-DD`) so members joining mid-month or after an expense date are automatically excluded from older splits.
- Deterministic integer-cent splitting (`SplitService`) with `+1` cent remainder distribution ensures split rows always match expense totals down to the cent.

### 3.5 Individual Expenses, Fines, Penalties & Extra Bills
- Admins can assign single-member charges (`fine`, `penalty`, `extra_bill`, `custom`) via `POST /groups/{id}/individual-expenses`.
- Individual charges never distribute across other group members, never reduce the shared Group Balance (`Total Deposits - Total Group Expenses`), preserve edit/reversal audit history, notify the affected member transactionally, and remain **private** to admins and the targeted user (hidden from other non-admin members across dashboards, audit feeds, monthly reports, and CSV exports).

### 3.6 Financial Periods, Monthly Reports & Dashboards
- Automatic or admin-created monthly financial cycles (`YYYY-MM`) track period-level deposits, group expenses, individual charges, net balances, open/closed write locks, partial-month membership flags, and report publishing notifications (`/groups/{id}/periods/{periodId}`).
- **Per-Group Financial Dashboard** (`/groups/{id}` and `GET /api/groups/{id}/dashboard`): Total Deposit, Total Group Expense, Individual Expenses (privacy-scoped for members), Current Group Balance, Total Members, category spending breakdown, and expandable member-wise deposit histories.
- **Global Dashboard (`/dashboard` & `GET /api/dashboard`):** Real-time KPI summary cards including Personal Fines & Extra Bills alongside **Chart.js 4.4.7** 6/12-month bar charts and group spending doughnut charts.

### 3.7 In-App Notification System & Immutable Audit Trail
- Single-transaction dispatch (`AuditService` + `NotificationService` inside `Database::transaction()`) records every financial create, update, reversal, report publication, and group close/reopen event in `audit_logs` and delivers user-isolated alerts to `notifications`.
- Header notification bell with live unread badge, Fetch popover, mark-as-read / mark-all-read controls, and full `/notifications` inbox.

### 3.8 Spreadsheet-Safe CSV Export & Security Hardening
- Active group members can download RFC 4180 CSV archives (`GET /groups/{id}/export`) covering active deposits, active group expenses, privacy-scoped individual charges, and confirmed settlements with UTF-8 BOM, CSV formula-injection neutralization, and safe filenames.
- Verified against SQL injection (`ATTR_EMULATE_PREPARES => false`), global CSRF (`hash_equals`), XSS escaping (`Html::e`), row-level settlement locking (`FOR UPDATE`), and `98` automated CLI tests across `13` suites.

### 3.9 Independent Developer Feature — User-Specific Dark Mode
- Designated developer-owned independent feature (not yet merged into the current repository as confirmed during audit).

---

## 4. What Makes SplitMate Interesting

1. **Pure Integer-Cent Accounting + Pool Balance Integrity:** Eliminates floating-point rounding drift using `App\Helpers\Money` integer cents (`1` USD = `100` cents), exact `SplitService` remainder math, and unified member net balance conservation (`SUM(net) === Total Deposits - Total Pool Expenses`).
2. **Temporal Late-Joiner Eligibility Engine:** Tracks explicit membership stints (`membership_history`) so mid-month joiners can join active monthly groups without being retroactively billed for historical expenses.
3. **Privacy-Scoped Group Transparency:** Combines shared visibility on pooled funds and group bills with strict backend privacy isolation on individual fines/penalties across the UI, JSON APIs, audit feeds, monthly reports, and CSV exports.
4. **Transactional Atomicity with Zero Orphaned Alerts:** Combines pessimistic MySQL `FOR UPDATE` locks, `audit_logs` before/after JSON snapshots, and `notifications` within the same ACID database transactions.

---

## 5. System Architecture Overview

SplitMate uses a framework-free layered MVC + Service architecture (`app/Core/`, `app/Middleware/`, `app/Controllers/`, `app/Services/`, `app/Models/`, `app/Helpers/`, `views/`, `public/assets/js/`). All routes enter through `public/index.php` (or `api/index.php` on Vercel), pass through global `CsrfMiddleware`, route authentication middleware (`AuthMiddleware` / `GuestMiddleware`), thin controllers (`14` controllers), transactional domain services (`13` services), and prepared-statement PDO models (`12` models).

---

## 6. Implemented Database Entities (13 InnoDB Tables)

| Table | Responsibility |
|---|---|
| `users` | Registered user accounts, unique emails, and `password_hash` digests |
| `groups` | Group metadata, `group_type` (`one_time`/`monthly`), `start_date`/`end_date`, `status` (`active`/`closed`) |
| `group_members` | Active/inactive group memberships and `role` (`admin`/`member`) |
| `membership_history` | Effective date windows (`effective_from`, `effective_to`) for late-joiner expense eligibility |
| `financial_periods` | Monthly/period cycles (`period_key`, `start_date`, `end_date`, `status`, `published_at`) |
| `group_deposits` | Admin-recorded member pool deposits (`amount`, `payment_method`, `status` `active`/`reversed`) |
| `expenses` | Categorized shared group expenses (`paid_by` nullable for Group Balance, `category`, `status` `active`/`reversed`) |
| `expense_splits` | Per-participant equal shares summing to exact expense total (`amount > 0`) |
| `individual_expenses` | Targeted single-member charges (`fine`, `penalty`, `extra_bill`, `custom`) isolated from Group Balance |
| `settlements` | Inter-member debt repayments (`paid_by != paid_to`, `status` `confirmed`/`pending`) |
| `audit_logs` | Immutable before/after JSON trail for financial and lifecycle mutations |
| `notifications` | User-scoped in-app notification records linked to group financial events |
| `sessions` | Database-backed PHP sessions supporting serverless deployment (`DbSessionHandler`) |
