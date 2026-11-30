# SplitMate — Security & Functional Audit Test Report

**Phase:** 10 — Complete Application Audit
**Date:** 2026-11-30
**Scope:** Static code inspection, automated PHP test suites (7 suites, 60 tests), HTTP route/security checks via PHP built-in server (`php -S`), and UI template inspection.

> **Honesty Note on Scope & Environment:**
> Automated service/model/security suites run against isolated in-memory and temporary file SQLite PDO databases matching `database/schema.sql`. Live **MySQL 8.0** end-to-end persistence, **Apache `.htaccess`** enforcement, **browser DOM/Chart.js visual rendering**, and **Dark Mode** (reserved for independent implementation by the developer) were **not executed in a live browser/Apache/MySQL session** because `.env` and MySQL credentials are not configured in the workspace and Dark Mode has not been written yet. Those items are explicitly marked below.

---

## 1. Automated Test Summary

| Test Suite | Tests | Passed | Failed | Scope Covered |
|---|---|---|---|---|
| [tests/AuthTest.php](file:///c:/xampp/htdocs/SplitMate/tests/AuthTest.php) | 12 | 12 | 0 | Signup, duplicate email, invalid email, weak/missing/mismatched passwords, login, generic error on wrong password/unknown email, logout, `AuthMiddleware` (401), `GuestMiddleware` (302), `CsrfMiddleware` (403), password change requiring current password, profile name update |
| [tests/GroupTest.php](file:///c:/xampp/htdocs/SplitMate/tests/GroupTest.php) | 10 | 10 | 0 | Creator=admin, validation, non-member 403, missing/invalid ID 404, admin-only member add, duplicate prevention (409), unknown email (404), non-admin 403 on update/remove/role/delete, last-admin protection, preserving financial history on leave + clean reactivation, exact-name delete cascade |
| [tests/ExpenseTest.php](file:///c:/xampp/htdocs/SplitMate/tests/ExpenseTest.php) | 10 | 10 | 0 | Float-free `Money` parsing, equal splitting & deterministic remainder (`$67.50/3`, `$100/3`, `$32.75/3`, `$10.01/4`), `<$0.01/person` guard, atomic DB save, non-member/inactive payer & participant rejection, edit/delete authorization, cross-group 404 IDOR, SQLite trigger rollback on create & update, LIKE-escaped search, filter & pagination |
| [tests/BalanceAndSettlementTest.php](file:///c:/xampp/htdocs/SplitMate/tests/BalanceAndSettlementTest.php) | 10 | 10 | 0 | `seed.sql` Apartment 4B math & zero-sum (`$0.00`), pending status exclusion, partial & full settlement, overpayment & reverse-debt rejection, self/outsider/inactive-recipient rejection, 404/403 group access, spoofed `paid_by` 403, single-use submission token duplicate rejection (409), two-connection concurrent attempt preventing overpayment, DB trigger rollback preserving state & token |
| [tests/DashboardTest.php](file:///c:/xampp/htdocs/SplitMate/tests/DashboardTest.php) | 6 | 6 | 0 | Empty user dashboard, Bob's `$150.40`/`$75.54`/`$20.88` exact parity with `BalanceService`, group isolation & no email/hash leaks, leaving group exclusion, 6/12-month chart bucketing, pending settlement exclusion & 5-item cap |
| [tests/ExportTest.php](file:///c:/xampp/htdocs/SplitMate/tests/ExportTest.php) | 6 | 6 | 0 | Authorized expense+settlement CSV export with UTF-8 BOM & no email/hash leaks, empty group header-only CSV, special chars/quotes/newlines/Unicode round-trip, formula-injection neutralization while keeping numeric `Amount` unprefixed, filename sanitization, 403/404 access checks |
| [tests/SecurityAuditTest.php](file:///c:/xampp/htdocs/SplitMate/tests/SecurityAuditTest.php) | 6 | 6 | 0 | SQLi payloads in search parameterized cleanly, `Validator::sanitizeDateFilter()`, `Html::e()` XSS escaping, `CsrfMiddleware` valid header & invalid token 403, `Router` 404/405, `Logger` password/token redaction |
| **Total** | **60** | **60** | **0** | **PHP Syntax Lint (`php -l`): 0 errors across all `.php` files** |

---

## 2. Issues Identified During Audit (and Fixes Applied)

### Issue 1 — Unvalidated Date Filter Query Parameters (`date_from` / `date_to`)
- **Affected files:** [app/Controllers/GroupController.php](file:///c:/xampp/htdocs/SplitMate/app/Controllers/GroupController.php#L78-L83), [app/Controllers/ExpenseController.php](file:///c:/xampp/htdocs/SplitMate/app/Controllers/ExpenseController.php#L144-L150)
- **Problem:** `date_from` and `date_to` query strings were passed unvalidated into `Expense::paginateForGroup()`.
- **Risk:** Although PDO prepared statements prevent SQL injection, MySQL 8.0 strict mode throws `SQLSTATE[HY000]: 1525 Incorrect DATE value` (HTTP 500) if a user passes a malformed string such as `?date_from=invalid`.
- **Fix Applied:** Added `Validator::sanitizeDateFilter()` in [app/Helpers/Validator.php](file:///c:/xampp/htdocs/SplitMate/app/Helpers/Validator.php#L318-L331) (strict `Y-m-d` calendar validation, returning `''` when invalid) and applied it in both `GroupController::show()` and `ExpenseController::apiList()`. Covered by `SecurityAuditTest::testInvalidDateFilterValuesAreSanitized`.

### Issue 2 — Root `.htaccess` Did Not Block `AI_LOG.md` and `.gitignore`
- **Affected file:** [.htaccess](file:///c:/xampp/htdocs/SplitMate/.htaccess#L7)
- **Problem:** When accessed via XAMPP's default `http://localhost/SplitMate/` fallback (rather than an Apache VirtualHost rooted at `public/`), line 7 blocked `.env`, `.git`, `app`, `config`, `database`, `docs`, `routes`, `storage`, `tests`, `views`, and `README.md`, but omitted `AI_LOG.md` and `.gitignore`.
- **Risk:** Information disclosure of project documentation and ignore rules if Apache serves from `htdocs`.
- **Fix Applied:** Updated root [.htaccess](file:///c:/xampp/htdocs/SplitMate/.htaccess#L7) to deny all dotfiles (`\.`) plus `AI_LOG\.md`. *(Runtime Apache `.htaccess` test remains pending manual XAMPP Apache verification.)*

### Issue 3 — Missing `Cache-Control: no-store` on Authenticated HTML Pages
- **Affected file:** [app/Middleware/AuthMiddleware.php](file:///c:/xampp/htdocs/SplitMate/app/Middleware/AuthMiddleware.php#L21-L30)
- **Problem:** Authenticated routes sent global security headers (`X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`) but did not instruct browsers not to cache private HTML responses.
- **Risk:** On shared computers, pressing the browser Back button after logging out could display a cached screenshot of private balances or group expenses.
- **Fix Applied:** Added `Cache-Control: no-store, no-cache, must-revalidate` and `Pragma: no-cache` inside `AuthMiddleware::handle()` when `Auth::check()` succeeds.

### Issue 4 — Hardcoded `$` Symbol on Dashboard Monthly Chart Y-Axis
- **Affected file:** [public/assets/js/dashboard.js](file:///c:/xampp/htdocs/SplitMate/public/assets/js/dashboard.js#L110)
- **Problem:** Monthly Chart.js Y-axis tick labels hardcoded `'$' + Number(val).toFixed(0)` regardless of `stats.currency_code`.
- **Risk:** Visual mismatch for non-USD groups (e.g., `EUR`, `GBP`, `BDT`, `INR`).
- **Fix Applied:** Mapped `stats.currency_code` through `SYMBOLS` in [public/assets/js/dashboard.js](file:///c:/xampp/htdocs/SplitMate/public/assets/js/dashboard.js#L28-L115) so Y-axis ticks match the user's currency symbol.

### Issue 5 — Independently Implemented Feature (Dark Mode) Not Yet Present
- **Affected area:** Schema, `User` model, layout/CSS/JS
- **Problem:** User-specific dark mode is listed in the test checklist but does not yet exist in the repository.
- **Risk:** Requirement ("developer must implement at least one feature independently without AI") is incomplete until implemented and tested by the developer.
- **Recommendation:** Developer implements user-specific dark mode independently (DB column on `users`, server-side whitelist update endpoint with CSRF & PDO prepared statement, CSS variables, and JS toggle) and verifies persistence across refresh and logout/login.

### Issue 6 — Live MySQL `.env` & Apache VirtualHost Not Yet Configured Locally
- **Affected area:** Local `.env` (gitignored), MySQL 8.0 (`splitmate` database), Apache `httpd-vhosts.conf`
- **Problem:** `.env` does not exist yet in the workspace, and `MySQL80` requires the developer's local `root` password.
- **Risk:** Live MySQL queries and Apache `.htaccess` blocks have not been verified against the local XAMPP/MySQL server yet.
- **Recommendation:** Copy `.env.example` to `.env`, set local MySQL credentials, import `database/schema.sql` and `database/seed.sql`, verify `/api/health`, and perform manual browser/Apache testing.

---

## 3. Security Checklist (15 Controls)

| # | Control | Status | Evidence |
|---|---|---|---|
| 1 | SQL injection | **Verified (Code + Unit Test)** | Every SQL query uses PDO prepared statements with bound parameters; `SecurityAuditTest` tests SQLi payloads in search (`' OR '1'='1'; DROP TABLE ...`) |
| 2 | PDO prepared statements | **Verified (Code + Unit Test)** | `Database::connection()` sets `PDO::ATTR_EMULATE_PREPARES => false` and `PDO::ERRMODE_EXCEPTION` |
| 3 | Password hashing | **Verified (Code + Unit Test)** | `AuthService` uses `password_hash(..., PASSWORD_DEFAULT)` and `password_verify()`, plus `password_needs_rehash()` |
| 4 | Session security | **Verified (Code Inspection)** | `Session::start()` enforces `use_strict_mode=1`, `use_only_cookies=1`, `httponly=true`, `samesite=Strict` (or `Lax`), `secure` on HTTPS; `Auth::login()` calls `Session::regenerate()` |
| 5 | CSRF protection | **Verified (Code + HTTP + Unit Test)** | Global `CsrfMiddleware` validates `_csrf` / `X-CSRF-Token` using `hash_equals()` on all non-GET/HEAD/OPTIONS requests; `POST /login` without token returned `HTTP 403` |
| 6 | Authentication checks | **Verified (HTTP + Unit Test)** | All protected routes use `AuthMiddleware`; guest requests to `/dashboard`, `/groups`, `/settlements`, `/groups/1/export` returned `302 -> /login`; `/api/dashboard` returned `401` JSON |
| 7 | Authorization checks | **Verified (Unit Test)** | Server-side `GroupService::requireMember()` / `requireAdmin()`, `ExpenseService` creator/admin checks, `SettlementService` sender check |
| 8 | IDOR vulnerabilities | **Verified (Unit Test)** | `GroupTest`, `ExpenseTest`, `BalanceAndSettlementTest`, `ExportTest` verify non-members get `403`, cross-group expense IDs get `404`, and spoofed `paid_by` gets `403` |
| 9 | XSS prevention | **Verified (Code + Unit Test)** | All PHP views escape dynamic text with `Html::e()` (`htmlspecialchars(..., ENT_QUOTES, 'UTF-8')`); JS files use `textContent` / `createElement` rather than HTML string interpolation |
| 10 | File & config exposure | **Partial (Code Reviewed; Apache Live Test Pending)** | Secrets kept in gitignored `.env` outside `public/`; root `.htaccess` & `public/.htaccess` block internals/dotfiles (requires live Apache verification) |
| 11 | Input validation | **Verified (Code + Unit Test)** | Server-side `Validator` covers signup, login, profile, password change, group, expense, settlement, and date filters; client JS mirrors rules |
| 12 | CSV formula injection | **Verified (Unit Test)** | `Csv::sanitizeCell()` prefixes cells matching `/^(?:[\t\r]| *[=+\-@])/` with `'`; verified in `ExportTest::testFormulaInjectionPayloadsAreNeutralized` |
| 13 | Secure error handling | **Verified (Code + HTTP Check)** | `ErrorHandler` disables `display_errors` and `zend.exception_ignore_args=1`; logs detailed stack traces to `storage/logs/` with `Logger::redact()` while returning generic messages when `APP_DEBUG=false` |
| 14 | Financial calculation integrity | **Verified (Unit Test)** | `Money`, `SplitService`, `BalanceService`, `DashboardService` use integer cents strictly (no floats); `ExpenseTest` & `BalanceAndSettlementTest` verify remainder math and zero-sum invariant |
| 15 | Transaction safety & concurrent settlements | **Verified (Code + Unit Test)** | `Database::transaction()` wraps expense+splits and settlement recording; `Group::lockRow()` + `FOR UPDATE` locks serialize concurrent MySQL settlements; single-use `submission_token` prevents double submission |

---

## 4. Functional & UI Checklist

| Area | Status | Notes |
|---|---|---|
| Signup, login, logout, profile & password update | **Passed (Automated)** | 12/12 tests in `AuthTest` + HTTP `200`/`302` checks |
| Group creation, membership & role permissions | **Passed (Automated)** | 10/10 tests in `GroupTest` + HTTP `302` guest guard |
| Expense creation, editing, equal splitting, search, filter & pagination | **Passed (Automated)** | 10/10 tests in `ExpenseTest` |
| Balances, partial/full settlements & overpayment rejection | **Passed (Automated)** | 10/10 tests in `BalanceAndSettlementTest` |
| Dashboard calculations & isolation | **Passed (Automated)** | 6/6 tests in `DashboardTest` |
| CSV export (empty, special chars, formula injection, authz) | **Passed (Automated)** | 6/6 tests in `ExportTest` |
| Fetch requests, Chart.js rendering, client JS validation | **Code Reviewed; Browser Execution Pending** | Written in `app.js`, `auth.js`, `groups.js`, `expenses.js`, `settlements.js`, `dashboard.js` — needs live browser test |
| Responsive desktop/mobile UI, loading/empty/error/404 states | **HTTP 404/405 Verified; Visual Browser QA Pending** | Tailwind responsive grids (`grid-cols-2 lg:grid-cols-4`, stacked mobile cards on `/settlements`), skeletons, empty/error states in views; visual check in browser pending |
| User-specific Dark Mode | **Not Implemented Yet** | Reserved for independent developer implementation without AI |
| Live XAMPP Apache + MySQL 8.0 end-to-end flow | **Not Executed Yet** | Awaiting local `.env` setup and `schema.sql` import |

---

## 5. HTTP Smoke Verification Results (`php -S 127.0.0.1:8772 -t public`)

Executed after final Phase 10 edits:
- `GET /` → `200 OK` (`X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: same-origin`)
- `GET /signup` → `200 OK`
- `GET /login` → `200 OK`
- `GET /does-not-exist` → `404 Not Found`
- `GET /logout` → `405 Method Not Allowed`
- `POST /login` (no CSRF token) → `403 Forbidden`
- `GET /dashboard` (guest) → `302 Found` (`Location: /login`)
- `GET /groups` (guest) → `302 Found` (`Location: /login`)
- `GET /settlements` (guest) → `302 Found` (`Location: /login`)
- `GET /groups/1/export` (guest) → `302 Found` (`Location: /login`)
- `GET /api/dashboard` (guest) → `401 Unauthorized`
