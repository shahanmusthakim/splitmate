# SplitMate — Security, Functional & Upgrade Audit Test Report

**Audit Phases:** Phase 10 (Initial Audit — 2026-11-30) & Upgrade Phase 7 (Final End-to-End Audit — 2026-12-10)  
**Scope:** Complete security code review, authorization/privacy boundary audit, 13 automated PHP CLI test suites (`98` test cases), JavaScript syntax verification (`node --check`), live MariaDB migration/controller view rendering (`E_ALL`), and live HTTP route checks (`php -S 127.0.0.1:8000 -t public`).

> **Honesty Note on Scope & Environment:**
> - **Executed Live:** All `13` PHP CLI test suites (`98` tests via SQLite PDO), PHP syntax lint across all workspace files (`0` errors), JS syntax checks (`node --check` exit `0`), idempotent live MariaDB migration ([database/migrate.php](file:///c:/xampp/htdocs/SplitMate/database/migrate.php)), live MariaDB `E_ALL` controller/view rendering for Admin vs Member roles, and HTTP endpoint/header checks on `127.0.0.1:8000`.
> - **Not Executed / Pending:** Interactive Chrome browser DevTools visual QA could not connect during this run (`DevToolsActivePort` ENOENT because Chrome remote debugging was not active). Apache runtime `.htaccess` rules under `httpd.exe` were code-reviewed rather than tested on Apache `80`. User-specific **Dark Mode** remains unimplemented/unmerged in the repository.

---

## 1. Automated Test Summary (`13 Suites · 98 Tests · 0 Failures`)

Executed after final Phase 7 privacy fixes (`Get-ChildItem tests\*Test.php | Sort-Object Name | ForEach-Object { C:\xampp\php\php.exe $_.FullName }`):

| Test Suite | Tests | Passed | Failed | Scope Verified |
|---|---:|---:|---:|---|
| [tests/AuthTest.php](file:///c:/xampp/htdocs/SplitMate/tests/AuthTest.php) | 12 | 12 | 0 | Signup, duplicate/invalid email, password strength, login, generic error copy, logout, `AuthMiddleware`, `GuestMiddleware`, `CsrfMiddleware`, password change, profile update |
| [tests/BalanceAndSettlementTest.php](file:///c:/xampp/htdocs/SplitMate/tests/BalanceAndSettlementTest.php) | 10 | 10 | 0 | Net balances, zero-sum invariant, pending exclusion, partial/full settlement, overpayment/reverse rejection, `paid_by` spoofing guard, single-use submission token (`409`), concurrent lock race guard, rollback recovery |
| [tests/DashboardTest.php](file:///c:/xampp/htdocs/SplitMate/tests/DashboardTest.php) | 6 | 6 | 0 | Empty state, exact parity with `BalanceService`, cross-group isolation, soft-leave exclusion, 6/12-month buckets, recent limits |
| [tests/ExpenseTest.php](file:///c:/xampp/htdocs/SplitMate/tests/ExpenseTest.php) | 10 | 10 | 0 | Float-free `Money`, equal splitting & remainder math, `<$0.01/person` block, atomic splits, membership checks, admin authorization, cross-group IDOR `404`, rollback triggers, search/filter/pagination |
| [tests/ExportTest.php](file:///c:/xampp/htdocs/SplitMate/tests/ExportTest.php) | 6 | 6 | 0 | Authorized group CSV, empty group headers, quotes/newlines/Unicode round-trip, formula-injection neutralization, filename sanitization, `403`/`404` guards |
| [tests/FinancialSecurityAndOperationsTest.php](file:///c:/xampp/htdocs/SplitMate/tests/FinancialSecurityAndOperationsTest.php) | 6 | 6 | 0 | Strict Admin-only backend guard (`403` for members on deposits, group expenses, individual charges, settlements), closed group/period `409` locks, deposit edit/reversal pool protection, category updates/reversals, individual charge isolation, late-joiner split exclusion |
| [tests/GroupFinancialDashboardAndExportTest.php](file:///c:/xampp/htdocs/SplitMate/tests/GroupFinancialDashboardAndExportTest.php) | 4 | 4 | 0 | Group Financial Dashboard totals & member privacy, reversed-record exclusion from dashboards & CSV, period filtering & CSV fine masking, JSON APIs (`apiGroupDashboard`, `apiIndex` with non-admin audit privacy assertion) |
| [tests/GroupLifecycleAndPeriodsTest.php](file:///c:/xampp/htdocs/SplitMate/tests/GroupLifecycleAndPeriodsTest.php) | 5 | 5 | 0 | `one_time`/`monthly` creation, close/reopen notifications & `409` write locks, `membership_history` late-joiner eligibility & multi-stint tracking, period open/close/reopen, monthly report partial-month flags, member privacy masking, & publish notifications |
| [tests/GroupPoolDepositTest.php](file:///c:/xampp/htdocs/SplitMate/tests/GroupPoolDepositTest.php) | 6 | 6 | 0 | Pool deposit admin enforcement, pool overdraft block, pool vs optional individual payer accounting, safe deposit reversal guard, dashboard/export alignment |
| [tests/GroupTest.php](file:///c:/xampp/htdocs/SplitMate/tests/GroupTest.php) | 10 | 10 | 0 | Group creation/validation, non-member `403`, invalid ID `404`, email member add, duplicate `409`, unknown email `404`, non-admin `403`, last-admin guard, soft-leave & rejoin, delete cascade |
| [tests/MajorUpgradeModelsTest.php](file:///c:/xampp/htdocs/SplitMate/tests/MajorUpgradeModelsTest.php) | 8 | 8 | 0 | Group lifecycle fields, `FinancialPeriod`, `MembershipHistory`, `GroupDeposit` update/reversal, `Expense` category/period/reversal, `IndividualExpense` CRUD/totals, `AuditLog` JSON snapshots, `Notification` isolation & read marking |
| [tests/NotificationAndAuditTest.php](file:///c:/xampp/htdocs/SplitMate/tests/NotificationAndAuditTest.php) | 6 | 6 | 0 | Audit feed authorization, targeted deposit/individual alerts, broadcast group alerts excluding inactive members, notification IDOR `403`/`404` isolation, notification API endpoints, rollback safety preventing orphaned notifications |
| [tests/SecurityAuditTest.php](file:///c:/xampp/htdocs/SplitMate/tests/SecurityAuditTest.php) | 9 | 9 | 0 | SQLi search parameterization, date filter sanitization, `Html::e()` XSS escaping, `CsrfMiddleware` token checks, Router `404`/`405`, `Logger` secret redaction, reverse-proxy HTTPS / `/api/index.php` detection, DB SSL options, `DbSessionHandler` lifecycle |
| **Total** | **98** | **98** | **0** | **`php -l`: `0` errors across all PHP files in `app/`, `views/`, `routes/`, `tests/`, `database/`** |

---

## 2. Security & Privacy Issues Discovered and Fixed

### Phase 10 Audit Fixes
1. **Unvalidated `date_from` / `date_to` Filter Parameters (`Validator::sanitizeDateFilter`)** — Strict `Y-m-d` check prevents MySQL Error `1525` (`500`).
2. **Root `.htaccess` Exposure** — Added blocking for dotfiles (`\.`) and `AI_LOG\.md`.
3. **Missing `Cache-Control: no-store` on Auth Routes** — Enforced inside `AuthMiddleware::handle()`.
4. **Hardcoded `$` on Monthly Chart Y-Axis** — Mapped `stats.currency_code` to currency symbols in `public/assets/js/dashboard.js`.

### Phase 7 Upgrade Audit Fixes
5. **Non-Admin Individual Fine Leakage in Audit Log JSON API (`AuditService::groupFeed`)**
   - **Affected File:** [app/Services/AuditService.php](file:///c:/xampp/htdocs/SplitMate/app/Services/AuditService.php#L128-L150)
   - **Problem:** `GET /api/groups/{id}/audit-logs` returned all group `audit_logs` rows to regular members, including `entity_type = 'individual_expense'` JSON snapshots for other members.
   - **Risk:** Horizontal privacy disclosure across members within the same group.
   - **Fix Applied & Verified:** Restricted `groupFeed()` for non-admins to exclude `individual_expense` logs where `target_user_id !== $actorUserId`. Verified in `GroupFinancialDashboardAndExportTest::testDashboardAndAuditJsonApiControllers()`.

6. **Non-Admin Individual Fine Leakage in Monthly Period Reports (`FinancialPeriodService::report`)**
   - **Affected Files:** [app/Services/FinancialPeriodService.php](file:///c:/xampp/htdocs/SplitMate/app/Services/FinancialPeriodService.php#L196-L250), [views/groups/period-report.php](file:///c:/xampp/htdocs/SplitMate/views/groups/period-report.php)
   - **Problem:** Opening `/groups/{id}/periods/{periodId}` as a non-admin member previously listed all group members' individual fines and dollar totals.
   - **Risk:** Exposed private member fines/penalties inside period statements.
   - **Fix Applied & Verified:** Scoped `individual_expenses`, `$summary['total_individual_expenses_cents']`, and `buildPeriodMemberRows()` for non-admins to `$userId` (`null` -> rendered as `Private` in UI). Verified in `GroupLifecycleAndPeriodsTest::testMonthlyReportTotalsPartialMonthFlagAndPublishNotification()` and live `E_ALL` route render audit.

### Remaining Non-Blocking Observations
7. **Dark Mode Feature Not Present in Repository:** User-specific dark mode remains reserved for independent developer implementation and was not added in these AI-assisted upgrade phases.
8. **Chrome Remote Debugging Unavailable:** Browser DevTools screenshot automation (`chrome://inspect/#remote-debugging`) could not connect (`DevToolsActivePort` missing). Live visual DOM verification in Chrome and Apache `mod_rewrite` tests remain recommended as final manual QA steps.

---

## 3. Live Runtime & HTTP Verification Results

### Live MariaDB Controller/View Render Audit (`E_ALL` strict error handler)
- Rendered `GroupController::show`, `FinancialPeriodController::show`, `NotificationController::index`, `DashboardController::index`, and `ExpenseController::create` against local migrated MariaDB (`splitmate`, `group=2`, `period=2`, `admin=2`, `member=11`):
  - **Admin render (`260,403 B`):** Verified Group Financial Dashboard, Deposit form, Individual Charge form, `+ Add expense`, Member-wise Summary, Audit History, and Monthly Report `Publish` controls with zero warnings/notices.
  - **Member render (`118,940 B`):** Verified `Member Read-Only Access` banner, `Private` masking on other members' individual charges in both group view and period report, and complete omission of Admin write forms/modals (`settle-modal`, deposit/individual forms, `+ Add expense`, `Confirm Reverse`, `Publish Report`).

### Live HTTP Checks (`http://127.0.0.1:8000` via `php -S -t public`)
- `GET /` → `200 OK`
- `GET /login` → `200 OK`
- `GET /signup` → `200 OK`
- `GET /api/health` → `200 OK`
- `GET /assets/{css/app.css,js/*.js}` → `200 OK`
- `GET /does-not-exist` → `404 Not Found` (rendered `Page not found` view)
- `GET /logout` → `405 Method Not Allowed`
- `POST /login` (no CSRF token) → `403 Forbidden`
- `GET /api/dashboard`, `/api/notifications`, `/api/groups/2/{dashboard,audit-logs,individual-expenses,eligible-members}` (unauthenticated) → `401 Unauthorized`
- JavaScript syntax validation (`node --check` on `expenses.js`, `settlements.js`, `dashboard.js`) → exited `0`.
