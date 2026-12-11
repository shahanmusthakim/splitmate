# SplitMate — AI Usage Log

This document records major AI-assisted work across the SplitMate project, including prompts used, summaries of generated outputs, and developer modifications.

> **Independent Feature Requirement:** At least one major feature must be implemented independently by the developer without AI assistance and recorded separately.

---

## Log Entries

### 1. Phase 1 — Requirements & Project Proposal
- **Date:** 2026-11-29
- **Feature / Artifact:** `docs/REQUIREMENTS.md`, `docs/PROPOSAL.md`
- **Prompt Summary:** Analyze the SplitMate Shared Expense and Debt Tracker idea for roommates, university students, and small teams; document problem statement, target users, roles/permissions, functional/non-functional requirements, use cases, business rules (equal splitting, remainder distribution, exact decimal math), validation rules, error scenarios, security risks, MVP vs. future scope, and acceptance criteria.
- **AI Output Summary:** Generated full requirements specification (20 functional requirements, 14 NFRs, 9 use cases, 9 business rules, 10 acceptance criteria) and project proposal document.
- **Developer Modifications:** *[Developer: note any edits or scope adjustments made after review]*
- **Reason:** *[Developer: state reasons for modifications]*

---

### 2. Phase 2 — Normalized Database Design & Seed Data
- **Date:** 2026-11-29
- **Feature / Artifact:** `database/schema.sql`, `database/seed.sql`, `database/schema.dbml`, `docs/DATABASE_DESIGN.md`
- **Prompt Summary:** Design a normalized 6-table InnoDB MySQL database (`users`, `groups`, `group_members`, `expenses`, `expense_splits`, `settlements`) using `DECIMAL` for money, safe deletion rules (`RESTRICT` on users, `CASCADE` on groups), unique constraints, indexes, realistic seed data, DBML diagram, and explanations of validation, rounding, and transactions.
- **AI Output Summary:** Created SQL DDL with `CHECK` constraints and indexes, seed script with verified cent-level splits and pairwise balances, DBML schema, and database design documentation.
- **Developer Modifications:** *[Developer: note any edits made after testing SQL import]*
- **Reason:** *[Developer: state reasons for modifications]*

---

### 3. Phase 3 — UI/UX Design Plan
- **Date:** 2026-11-29
- **Feature / Artifact:** `docs/UI_DESIGN.md`
- **Prompt Summary:** Design a modern, clean, accessible fintech UI/UX plan and design system using Tailwind CSS covering 11 pages, dashboard KPIs, group details, design tokens, components, and responsive layouts.
- **AI Output Summary:** Produced UI/UX specification with WCAG-checked color contrast palette, typography scale, component patterns, Mermaid IA diagram, page layouts, and approved folder structure adjustments.
- **Developer Modifications:** Developer proposed the target directory layout (`app/`, `config/`, `database/`, `public/`, `views/`, `routes/`, `storage/`, `tests/`) and approved security adjustments (`.env`, `.htaccess`, `routes/api.php`, `views/errors/`).
- **Reason:** Align project layout with XAMPP deployment and keep application internals outside `public/`.

---

### 4. Phase 4 — PHP OOP Project Foundation
- **Date:** 2026-11-29
- **Feature / Artifact:** `app/Core/*`, `app/Middleware/CsrfMiddleware.php`, `app/Helpers/*`, `config/*`, `public/*`, `routes/*`, `views/*`, `.htaccess`, `.env.example`
- **Prompt Summary:** Create the PHP 8+ OOP foundation using PDO, centralized `Database`, `.env` / `Config` loading, `JsonResponse`, `Router`, reusable `View` layouts, `ErrorHandler` + `Logger`, secure `Session`, `Csrf` helper, and `public/` document root protection.
- **AI Output Summary:** Built framework-free PSR-4 autoloader, front controller, base-path-aware router, hardened session manager, CSRF middleware, centralized error/exception handler, and foundation home/error views.
- **Developer Modifications:** *[Developer: note `.env` creation, XAMPP vhost/Apache setup, or any code edits]*
- **Reason:** *[Developer: state reasons for modifications]*

---

### 5. Phase 5 — Authentication & Profile Management
- **Date:** 2026-11-30
- **Feature / Artifact:** `app/Core/Auth.php`, `app/Models/User.php`, `app/Services/AuthService.php`, `app/Helpers/Validator.php`, `app/Middleware/AuthMiddleware.php`, `app/Middleware/GuestMiddleware.php`, `app/Controllers/AuthController.php`, `app/Controllers/ProfileController.php`, `views/auth/*`, `views/profile/*`, `public/assets/js/auth.js`, `tests/AuthTest.php`
- **Prompt Summary:** Implement signup, login, logout, session authentication, protected route middleware, profile view, edit profile, and change password with client + server validation, `password_hash()`/`password_verify()`, PDO prepared statements, session ID regeneration, CSRF protection, duplicate email prevention, generic login errors, current password check on password change, and automated tests.
- **AI Output Summary:** Implemented `User` model, `Validator`, `AuthService`, `Auth` session manager, `AuthMiddleware`/`GuestMiddleware`, `AuthController`, `ProfileController`, accessible Tailwind views, client-side `auth.js` validation with live password rules, and `tests/AuthTest.php` covering 12 test cases.
- **Developer Modifications:** *[Developer: document any changes you made during review or manual testing]*
- **Reason:** *[Developer: state reasons for modifications]*

---

### 6. Phase 6 — Group Management & Role Permissions
- **Date:** 2026-11-30
- **Feature / Artifact:** `app/Models/Group.php`, `app/Models/GroupMember.php`, `app/Services/GroupService.php`, `app/Controllers/GroupController.php`, `views/groups/*`, `views/partials/group-form.php`, `public/assets/js/groups.js`, `tests/GroupTest.php`
- **Prompt Summary:** Implement group creation, listing, details, adding registered users by email, removing members with permission checks, updating/deleting groups, leaving groups, admin/member roles, server-side authorization, transactions, CSRF, preservation of historical records on leave/remove, and permission/invalid-access tests.
- **AI Output Summary:** Built `Group` and `GroupMember` models using PDO prepared statements and soft-deactivation (`status = 'inactive'`), `GroupService` with transactional membership and role checks, `GroupController` supporting both HTML and Fetch JSON responses, responsive Tailwind views, `groups.js` with Fetch add-member + client validation, and 10 automated tests in `tests/GroupTest.php`.
- **Developer Modifications:** *[Developer: document any edits made during review or manual testing]*
- **Reason:** *[Developer: state reasons for modifications]*

---

### 7. Phase 7 — Expense Management & Equal Splitting
- **Date:** 2026-11-30
- **Feature / Artifact:** `app/Helpers/Money.php`, `app/Services/SplitService.php`, `app/Models/Expense.php`, `app/Models/ExpenseSplit.php`, `app/Services/ExpenseService.php`, `app/Controllers/ExpenseController.php`, `views/expenses/*`, `views/partials/expense-form.php`, `views/groups/show.php`, `public/assets/js/expenses.js`, `tests/ExpenseTest.php`
- **Prompt Summary:** Implement adding, viewing, editing, and deleting group expenses with equal splitting into `expense_splits`, exact decimal/integer-cent calculations without floats, deterministic rounding remainders, server-side payer/participant group-membership verification, database transactions, search/filter/pagination, Fetch API action with loading/feedback states, and automated tests.
- **AI Output Summary:** Created float-free `Money` helper, deterministic `SplitService`, `Expense` and `ExpenseSplit` PDO models (with batch split loading and escaped search filters), transactional `ExpenseService` enforcing membership and edit/delete authorization, `ExpenseController` + `/api/groups/{id}/expenses` endpoint, live integer-cent split preview and Fetch submit/delete in `expenses.js`, and 10 automated tests in `tests/ExpenseTest.php` including SQLite trigger rollback tests.
- **Developer Modifications:** *[Developer: document any edits made during review or manual testing]*
- **Reason:** *[Developer: state reasons for modifications]*

---

### 8. Phase 8 — Balance Calculations & Settlements
- **Date:** 2026-11-30
- **Feature / Artifact:** `app/Models/Settlement.php`, `app/Services/BalanceService.php`, `app/Services/SettlementService.php`, `app/Controllers/SettlementController.php`, `app/Controllers/GroupController.php`, `views/settlements/index.php`, `views/groups/show.php`, `public/assets/js/settlements.js`, `tests/BalanceAndSettlementTest.php`
- **Prompt Summary:** Implement a dedicated `BalanceService` computing float-free member net balances and pairwise debts from expenses, `expense_splits`, and confirmed settlements, plus transactional settlement recording with server-side debt validation, concurrency locks (`FOR UPDATE`), single-use duplicate-submission prevention, settlement history views, Fetch API modal, and comprehensive automated tests.
- **AI Output Summary:** Built `BalanceService` (integer-cent member net balances with zero-sum assertion and pairwise obligations), `Settlement` model, `SettlementService` (group lock + `FOR UPDATE` debt re-verification + single-use submission token), `SettlementController` (`/settlements`, `/groups/{id}/settlements`, `/api/groups/{id}/balances`), settlement modal + Fetch JS in `settlements.js`, global history view, and 10 automated tests in `tests/BalanceAndSettlementTest.php`.
- **Developer Modifications:** *[Developer: document any edits made during review or manual testing]*
- **Reason:** *[Developer: state reasons for modifications]*

---

### 9A. Phase 9A — Dashboard & Analytics
- **Date:** 2026-11-30
- **Feature / Artifact:** `app/Services/DashboardService.php`, `app/Controllers/DashboardController.php`, `views/dashboard/index.php`, `public/assets/js/dashboard.js`, `tests/DashboardTest.php`
- **Prompt Summary:** Implement real-time dashboard statistics (total groups, total expenses paid, outstanding amount owed, amount others owe), recent expenses and settlements, Chart.js monthly expense and group-wise spending charts, Fetch API loading/empty/error states, responsive layout, privacy/membership enforcement, and automated tests without altering existing balance rules.
- **AI Output Summary:** Built `DashboardService` with constant-count prepared SQL queries scoped strictly to active group memberships and exact integer-cent math matching `BalanceService`, `DashboardController` (`/dashboard`, `/api/dashboard`), responsive Chart.js dashboard view with skeleton loading, empty states, retry error state, and 6/12-month toggle in `dashboard.js`, updated login/guest redirects to `/dashboard`, and added 6 automated tests in `tests/DashboardTest.php`.
- **Developer Modifications:** *[Developer: document any edits made during review or manual testing]*
- **Reason:** *[Developer: state reasons for modifications]*

---

### 9B. Phase 9B — CSV Export
- **Date:** 2026-11-30
- **Feature / Artifact:** `app/Helpers/Csv.php`, `app/Models/Expense.php`, `app/Models/Settlement.php`, `app/Services/ExportService.php`, `app/Controllers/ExportController.php`, `routes/web.php`, `views/groups/show.php`, `tests/ExportTest.php`
- **Prompt Summary:** Allow authorized group members to export group expense and settlement history as a spreadsheet-ready CSV with server-side group ID and membership validation, proper CSV headers, special-character quoting, CSV formula-injection protection, safe group-name/date filename, no private/password/ID exposure, and tests for empty data, special characters, and unauthorized access.
- **AI Output Summary:** Created RFC 4180 `Csv` helper (UTF-8 BOM, empty-escape quote doubling, formula-trigger prefixing, filename slugging), added unpaginated `allForGroup()` queries in `Expense` and `Settlement`, implemented `ExportService` and `ExportController` (`GET /groups/{id}/export` behind `AuthMiddleware`), added an `Export CSV` button on `groups/show`, and wrote 6 tests in `tests/ExportTest.php`.
- **Developer Modifications:** *[Developer: document any edits made during review or manual testing]*
- **Reason:** *[Developer: state reasons for modifications]*

---

### 10. Phase 10 — Security & Functional Application Audit
- **Date:** 2026-11-30
- **Feature / Artifact:** `docs/TEST_REPORT.md`, `tests/SecurityAuditTest.php`, `app/Helpers/Validator.php`, `app/Controllers/GroupController.php`, `app/Controllers/ExpenseController.php`, `app/Middleware/AuthMiddleware.php`, `.htaccess`, `public/assets/js/dashboard.js`
- **Prompt Summary:** Perform a complete security, functional, and UI audit against project requirements, fix issues one at a time, re-run tests, and produce an honest test report at `docs/TEST_REPORT.md`.
- **AI Output Summary:** Audited SQL queries, PDO prepared statements, sessions, CSRF, authz/IDOR, XSS escaping, `.htaccess`, CSV formula injection, error handling, and financial precision. Fixed unvalidated `date_from`/`date_to` filter strings (`Validator::sanitizeDateFilter`), hardened root `.htaccess` against `AI_LOG.md`/dotfiles, added `Cache-Control: no-store` on authenticated responses, fixed hardcoded `$` on the dashboard chart Y-axis, added 6 security tests in `tests/SecurityAuditTest.php` (60/60 tests passing across 7 suites), and documented results honestly in `docs/TEST_REPORT.md`.
- **Developer Modifications:** *[Developer: document any edits or live XAMPP/MySQL test updates]*
- **Reason:** *[Developer: state reasons for modifications]*

---

### 11. Phase 11 — Final Project Documentation
- **Date:** 2026-11-30
- **Feature / Artifact:** `docs/PROPOSAL.md`, `docs/TECHNICAL_DOCUMENTATION.md`, `docs/USER_GUIDE.md`, `docs/CODE_WALKTHROUGH.md`, `README.md`
- **Prompt Summary:** Read the complete implemented application and database schema, update `docs/PROPOSAL.md` and `README.md`, and write `docs/TECHNICAL_DOCUMENTATION.md`, `docs/USER_GUIDE.md`, and `docs/CODE_WALKTHROUGH.md` strictly from verified code and audit findings, including clearly marked screenshot placeholders and flagging any missing information (such as unmerged Dark Mode).
- **AI Output Summary:** Updated `docs/PROPOSAL.md` to reflect the final 6-table schema (`expense_splits`) and implemented modules; wrote `docs/TECHNICAL_DOCUMENTATION.md` covering stack, architecture, all 6 tables/columns, Mermaid & ASCII ERDs, XAMPP/MySQL/env setup, tests, and security design; wrote `docs/USER_GUIDE.md` matching real form controls with 9 screenshot placeholders (`docs/screenshots/*.png`) and an honest pending section for Dark Mode; wrote `docs/CODE_WALKTHROUGH.md` explaining 4 core source files (`SplitService`, `SettlementService`, `BalanceService`, `Csv`), 3 design decisions, 3 real Phase 10 bug fixes, and 5 code/CLI screenshot placeholders; and updated `README.md`.
- **Developer Modifications:** *[Developer: add captured screenshots, confirm Dark Mode implementation details, and note XAMPP `.env` / live verification results]*
- **Reason:** *[Developer: state reasons for modifications]*

---

### 12. Phase 12 — Vercel Serverless Deployment Readiness
- **Date:** 2026-12-01
- **Feature / Artifact:** `vercel.json`, `api/index.php`, `.vercelignore`, `app/Core/DbSessionHandler.php`, `app/Core/Session.php`, `app/Core/Request.php`, `app/Core/Database.php`, `app/Core/Env.php`, `app/Core/Logger.php`, `config/app.php`, `config/database.php`, `database/schema.sql`, `docs/VERCEL_DEPLOYMENT.md`, `tests/SecurityAuditTest.php`, `.env.example`, `README.md`
- **Prompt Summary:** Prepare the SplitMate PHP/MySQL project for Vercel deployment and upload/push changes to GitHub.
- **AI Output Summary:** Added `vercel.json` (`vercel-php@0.7.4`, `/assets/*` CDN routing, catch-all to `/api/index.php`), `api/index.php` entrypoint, `.vercelignore`, reverse-proxy HTTPS + `/api/index.php` base-path handling in `Request`, PDO database session handler (`DbSessionHandler` + `sessions` table in `database/schema.sql`), optional cloud-MySQL TLS/SSL configuration (`DB_SSL_MODE`/`DB_SSL_CA`/`DB_SSL_VERIFY`), `stderr` fallback in `Logger`, `VERCEL_DEPLOYMENT.md`, and 3 additional unit tests in `tests/SecurityAuditTest.php`.
- **Developer Modifications:** *[Developer: configure external MySQL database and Vercel environment variables]*
- **Reason:** *[Developer: state any hosting adjustments made during live Vercel deploy]*

---

### 13. Phase 13 — Shared Group Balance Pool, Admin Deposits & Optional Individual Payer
- **Date:** 2026-12-10
- **Feature / Artifact:** `database/schema.sql`, `database/schema.dbml`, `database/migrations/2026_12_10_group_deposits.sql`, `app/Models/GroupDeposit.php`, `app/Models/Expense.php`, `app/Services/DepositService.php`, `app/Services/ExpenseService.php`, `app/Services/BalanceService.php`, `app/Services/DashboardService.php`, `app/Services/ExportService.php`, `app/Controllers/DepositController.php`, `app/Controllers/GroupController.php`, `app/Controllers/ExpenseController.php`, `app/Helpers/Validator.php`, `routes/web.php`, `views/groups/show.php`, `views/partials/expense-form.php`, `views/expenses/create.php`, `views/expenses/edit.php`, `public/assets/js/expenses.js`, `public/assets/js/dashboard.js`, `tests/GroupPoolDepositTest.php`
- **Prompt Summary:** Replace mandatory individual `Paid by` on expenses with a shared Group Balance funded by member deposits (recorded by Group Admins only), prevent negative pool balances, unify deposits and pool shares with member balances, and keep individual `Paid by` optional.
- **AI Output Summary:** Added `group_deposits` table and made `expenses.paid_by` nullable (`NULL` = Group Balance) with SQL migration script; built `GroupDeposit`, `DepositController`, and `DepositService` enforcing admin-only deposit add/delete and blocking deletions that would overdraw spent funds; updated `ExpenseService`, `Validator`, expense forms, and `expenses.js` to default to `Group Balance` with transactional pool overdraft checks; unified `BalanceService` (`net_sum === group_balance`), `DashboardService` (`total_paid`, pool shortfalls, `LEFT JOIN` recent expenses), and `ExportService` (`Deposit` + `Group Balance` rows); and added 6 automated tests in `tests/GroupPoolDepositTest.php` (`69/69` tests passing across 8 suites).
- **Developer Modifications:** *[Developer: apply SQL migration to existing database and note any UI/flow edits]*
- **Reason:** *[Developer: state reasons for adjustments]*

---

### 14. Major Upgrade (Phases 1–7) — Group Deposit, Fund Management, Roles, Periods, Late Joiners, Individual Charges, Audit & Notifications
- **Date:** 2026-12-10
- **Feature / Artifact:** `database/schema.sql`, `database/schema.dbml`, `database/migrate.php`, `database/migrations/2026_12_10_major_upgrade.sql`, `app/Models/{AuditLog,FinancialPeriod,IndividualExpense,MembershipHistory,Notification,Group,GroupDeposit,Expense}.php`, `app/Services/{AuditService,NotificationService,IndividualExpenseService,FinancialPeriodService,GroupService,DepositService,ExpenseService,SettlementService,BalanceService,DashboardService,ExportService}.php`, `app/Controllers/{Audit,Deposit,Expense,FinancialPeriod,Group,IndividualExpense,Notification}Controller.php`, `app/Helpers/Validator.php`, `views/groups/{show,create,edit,index,period-report}.php`, `views/notifications/index.php`, `views/layouts/main.php`, `views/partials/{group-form,expense-form}.php`, `views/expenses/{create,edit}.php`, `views/dashboard/index.php`, `public/assets/js/{groups,expenses,settlements,dashboard,notifications}.js`, `tests/{MajorUpgradeModelsTest,NotificationAndAuditTest,GroupLifecycleAndPeriodsTest,FinancialSecurityAndOperationsTest,GroupFinancialDashboardAndExportTest}.php`, `docs/*`, `README.md`
- **Prompt Summary:** Upgrade SplitMate cleanly into a comprehensive Group Deposit, Expense, Individual Charge & Fund Management System featuring strict backend Admin-only financial control, One-Time vs Monthly group types with closed read-only lifecycle, monthly financial periods & reports, member deposit management with edit/reversal/payment methods, categorized group expenses with soft-reversal, targeted individual fines/penalties/extra bills, late-joiner date eligibility enforcement via `membership_history`, in-app transactional notifications, group & global dashboards, audit logs, and full end-to-end documentation & testing across phased Git commits.
- **AI Output Summary:** Designed and shipped all 7 upgrade phases iteratively: (1) Idempotent 13-table schema migration & PHP models; (2) `AuditService` & `NotificationService` transactional engine with header bell UI and `/notifications` inbox; (3) Group types (`one_time`/`monthly`), close/reopen lifecycle, `FinancialPeriodService`, monthly reports, and `MembershipHistory` late-joiner tracking; (4) Strict Admin-only backend authorization (`requireAdmin` `403`), closed-group/period `409` locks, non-destructive soft-reversal, `IndividualExpenseService`, and late-joiner enforcement in splits; (5) Group Financial Dashboard APIs, active-only balance/dashboard filtering, privacy-scoped CSV exports, and Audit API; (6) Responsive Group Financial Dashboard UI, role gating, category & late-joiner eligibility JS, deposit/individual edit/reverse controls, admin settlement modal sync, and global dashboard Fines card; (7) Audit privacy hardening (`AuditService::groupFeed` and `FinancialPeriodService::report`), live MariaDB `E_ALL` render checks, updated docs/reports, and `98/98` passing tests across all 13 suites.
- **Developer Modifications:** *[Developer: note browser visual QA results or future independent Dark Mode integration]*
- **Reason:** *[Developer: state reasons for modifications]*

---

### 15. Settlement Feature Removal & Financial Formula Simplification
- **Date:** 2026-12-10
- **Feature / Artifact:** `database/schema.sql`, `database/schema.dbml`, `database/seed.sql`, `database/migrate.php`, `database/migrations/2026_12_10_remove_settlements.sql`, `database/migrations/2026_12_10_remove_settlements_rollback.sql`, `routes/{web,api}.php`, `app/Helpers/Validator.php`, `app/Services/{BalanceService,DashboardService,ExportService,GroupService}.php`, `app/Controllers/GroupController.php`, `app/Models/{Group,GroupMember}.php`, `views/layouts/main.php`, `views/dashboard/index.php`, `views/groups/{show,edit}.php`, `views/home/index.php`, `public/assets/js/dashboard.js`, `tests/BalanceCalculationTest.php`, updated test suites & `docs/*`
- **Prompt Summary:** Completely remove all Settlement functionality (controller, model, service, view, modal, JS, API/routes, DB table, calculations, and UI/nav elements) while keeping deposits, group expenses, individual charges, and notifications intact (`Current Balance = Total Deposits - Total Group Expenses`) with a safe, reversible DB migration.
- **AI Output Summary:** Removed `SettlementController`, `Settlement`, `SettlementService`, `views/settlements/index.php`, `public/assets/js/settlements.js`, `validateSettlement()`, settlement routes/APIs, settlement math in `BalanceService` and `DashboardService`, CSV `Settlement` rows in `ExportService`, and all settlement navigation/modals/cards in views & `dashboard.js`; added reversible drop/archive/rollback SQL migrations and updated `database/migrate.php` (`settlements` safely dropped with zero loss to deposits/expenses); replaced `BalanceAndSettlementTest.php` with `BalanceCalculationTest.php`, updated affected tests (`92/92` passing across 13 suites), and updated all project documentation.
- **Developer Modifications:** *[Developer: confirm manual browser check if desired]*
- **Reason:** Align SplitMate strictly with the Group Deposit, Expense, Individual Charge & Fund Management model without settlement payments.

---

### 16. Google OAuth 2.0 Authentication & Account Linking
- **Date:** 2026-12-11
- **Feature / Artifact:** `composer.json`, `composer.lock`, `.env.example`, `config/app.php`, `public/index.php`, `api/index.php`, `app/Core/Logger.php`, `database/migrations/2026_12_11_google_oauth*.sql`, `database/schema.{sql,dbml}`, `database/migrate.php`, `app/Models/{User,OAuthAccount}.php`, `app/Services/{GoogleClientInterface,GoogleApiClientAdapter,GoogleOAuthService,AuthService}.php`, `app/Controllers/{AuthController,GoogleAuthController,ProfileController}.php`, `app/Helpers/Validator.php`, `routes/web.php`, `views/partials/google-button.php`, `views/auth/{login,signup}.php`, `views/profile/show.php`, `public/assets/js/auth.js`, `tests/GoogleOAuthTest.php`, `docs/AUTHENTICATION.md`, `docs/TECHNICAL_DOCUMENTATION.md`, `README.md`
- **Prompt Summary:** Integrate Google OAuth 2.0 Authorization Code flow using `google/apiclient` alongside existing Email/Password auth, with `oauth_accounts` schema, `sub`-based identity, `email_verified` & `state` validation, no silent email merging, Profile connect/disconnect with lockout prevention, role preservation, mocked tests, and documentation.
- **AI Output Summary:** Installed `google/apiclient` (`v2.18.3`), updated `SESSION_SAMESITE=Lax` and `Logger` secret redaction, migrated `oauth_accounts` + nullable `users.password_hash` idempotently (`database/migrate.php`), built `GoogleOAuthService` & `GoogleAuthController` with `Google\Client::verifyIdToken()`, added Continue with Google buttons and Profile Connected Accounts UI (plus initial password setup for OAuth-only users), added 10 mocked tests in `tests/GoogleOAuthTest.php`, and documented setup in `docs/AUTHENTICATION.md`.
- **Developer Modifications:** *[Developer: add Google Cloud Console client credentials to local `.env` and test end-to-end with a Gmail account]*
- **Reason:** Allow SplitMate users to register, sign in, and link accounts securely with Google while preserving Email/Password auth and group roles.
