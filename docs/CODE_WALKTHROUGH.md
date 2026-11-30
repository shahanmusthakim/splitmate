# SplitMate — Code Walkthrough

This walkthrough examines four core source files in **SplitMate**, explains three architectural design decisions grounded in the codebase, documents three real bugs uncovered and fixed during the Phase 10 audit ([docs/TEST_REPORT.md](file:///c:/xampp/htdocs/SplitMate/docs/TEST_REPORT.md)), and marks where code/terminal screenshots should be captured.

---

## 1. Important Source Files Explained

### 1.1 Deterministic Integer-Cent Equal Splitting — `app/Services/SplitService.php`
**File:** [app/Services/SplitService.php](file:///c:/xampp/htdocs/SplitMate/app/Services/SplitService.php) (`App\Services\SplitService::splitEqually()`)

`SplitService` ensures that any expense total split equally among $N$ participants produces integer shares whose sum matches the expense down to the exact cent:

1. **Positive Cents & Participant Sanitization (Lines 24–45):** Rejects totals `< 1` cent (`InvalidArgumentException`), deduplicates `$participantIds` into `$uniqueIds` while preserving participant order, ensures at least one participant is selected, and blocks splits where `$totalCents < $count` (so no participant receives `$0.00` on `expense_splits`, matching the SQL `CHECK (amount > 0)` constraint).
2. **Exact Integer Division & Remainder Allocation (Lines 47–53):**
   ```php
   $baseShare = intdiv($totalCents, $count);
   $remainder = $totalCents % $count;

   $shares = [];
   foreach ($uniqueIds as $index => $userId) {
       $shares[$userId] = $baseShare + ($index < $remainder ? 1 : 0);
   }
   ```
   For example, splitting `$100.00` (`10000` cents) across 3 participants produces `$baseShare = 3333` (`$33.33`) and `$remainder = 1`, assigning `3334` cents (`$33.34`) to index `0` and `3333` cents (`$33.33`) to indices `1` and `2`.
3. **Self-Verifying Conservation Check (Lines 55–57):** Asserts `array_sum($shares) === $totalCents` before returning, throwing a `LogicException` if any invariant fails.

> **📸 [SCREENSHOT PLACEHOLDER — `docs/screenshots/code-01-split-service.png`]**  
> **Visible File Name:** `app/Services/SplitService.php`  
> Capture your editor showing lines 24–60 of `app/Services/SplitService.php` with the file tab/path clearly visible.

---

### 1.2 Concurrency-Safe Debt Settlement — `app/Services/SettlementService.php`
**File:** [app/Services/SettlementService.php](file:///c:/xampp/htdocs/SplitMate/app/Services/SettlementService.php) (`App\Services\SettlementService::record()`)

`SettlementService::record()` protects group ledgers from race conditions, unauthorized actors, overpayments, and double clicks:

1. **Membership & Anti-Spoofing Guard (Lines 59–65):** Calls `$this->groupService->requireMember($groupId, $actorId)` and throws `HttpException(403)` if a request supplies a spoofed `paid_by` differing from `$actorId`.
2. **Duplicate-Submission Token Pre-Check (Lines 68–74):** Checks `Session::hasSubmissionToken('settlement', $submissionToken)` before opening a transaction, returning HTTP `409 Conflict` if the user refreshed or double-clicked an already submitted modal form.
3. **Input & Active-Recipient Verification (Lines 77–94):** Uses `Validator::validateSettlement()`, blocks self-payment (`$paidTo === $actorId`), and verifies `$recipientMembership['status'] === 'active'`.
4. **Transactional Row Lock + Live Balance Re-Check (Lines 100–142):** Inside `Database::transaction()`:
   - Calls `$this->groups->lockRow($groupId)` (`SELECT ... FOR UPDATE` on MySQL) to serialize concurrent settlements within the same group.
   - Recomputes the exact owed balance via `$this->balances->pairwiseOwedCents($groupId, $actorId, $paidTo, true)` (ignoring any balance passed by the client).
   - Rejects payments when `$outstandingCents <= 0` or `$amountCents > $outstandingCents` (`422 Unprocessable Entity`).
   - Inserts the `confirmed` record in `settlements`.
5. **Post-Commit Token Consumption (Lines 149–151):** Calls `Session::consumeSubmissionToken()` **only after** `Database::transaction()` succeeds, so database rollbacks leave the form recoverable without losing the user's token.

> **📸 [SCREENSHOT PLACEHOLDER — `docs/screenshots/code-02-settlement-service.png`]**  
> **Visible File Name:** `app/Services/SettlementService.php`  
> Capture your editor showing lines 99–152 of `app/Services/SettlementService.php` with the file tab/path clearly visible.

---

### 1.3 Single-Truth Group Balance Engine — `app/Services/BalanceService.php`
**File:** [app/Services/BalanceService.php](file:///c:/xampp/htdocs/SplitMate/app/Services/BalanceService.php) (`BalanceService::groupSummary()`, `pairwiseOwedCents()`)

Instead of reading a mutable `balance` column, `BalanceService` computes net balances and pairwise debts dynamically in integer cents:

1. **Active + Historical Member Inclusion (Lines 65–85):** Loads active members via `GroupMember::activeMembers()`, then calls `loadHistoricalNames()` to include former (`inactive`) members who still appear in expenses, splits, or settlements. This keeps every group's net balance sum strictly equal to `0` (`LogicException` invariant guard).
2. **Unified Ledger Formula (Lines 55–59 & 87–249):** For every expense split (`paid_by != user_id`) and every confirmed settlement (`status = 'confirmed'`), updates net balances according to:
   `net = (total_paid - total_share) + (settlements_paid - settlements_received)`.
3. **Pairwise Transaction Locking (Lines 191–249):** When `pairwiseOwedCents(..., true)` runs inside a MySQL transaction, it appends `FOR UPDATE` (via `lockClause(true)` on MySQL only) while querying `expense_splits` and `confirmed` `settlements` between the two users.

> **📸 [SCREENSHOT PLACEHOLDER — `docs/screenshots/code-03-balance-service.png`]**  
> **Visible File Name:** `app/Services/BalanceService.php`  
> Capture your editor showing `groupSummary()` and `pairwiseOwedCents()` in `app/Services/BalanceService.php` with the file path clearly visible.

---

### 1.4 Spreadsheet-Safe RFC 4180 CSV Encoder — `app/Helpers/Csv.php`
**File:** [app/Helpers/Csv.php](file:///c:/xampp/htdocs/SplitMate/app/Helpers/Csv.php) (`Csv::sanitizeCell()`, `encode()`, `safeFilename()`)

Paired with [app/Services/ExportService.php](file:///c:/xampp/htdocs/SplitMate/app/Services/ExportService.php), `Csv` handles untrusted user text safely for Excel, LibreOffice Calc, and Google Sheets:

1. **Formula Injection Neutralization (Lines 18–30):** `sanitizeCell()` checks untrusted text against `/^(?:[\t\r]| *[=+\-@])/` and prefixes dangerous cells with a single quote (`'`) so formulas such as `=SUM(...)`, ` @SUM(...)`, or `+cmd` do not execute when opened in spreadsheets.
2. **Numeric Column Preservation & Encoding (Lines 39–66):** `encode()` prepends a UTF-8 BOM (`"\xEF\xBB\xBF"`), writes rows via `fputcsv($stream, $safeRow, ',', '"', '')` (avoiding PHP backslash-escape bugs), and leaves validated decimal numbers in `$numericColumns` unprefixed (used for the `Amount` column in `ExportService::buildGroupCsv()`).
3. **Safe Download Filename (Lines 71–82):** `safeFilename()` slugs group names (`[^a-zA-Z0-9]+` -> `-`), caps the slug at 50 characters, defaults to `'group'`, and formats `splitmate-{slug}-{YYYY-MM-DD}.csv`.

> **📸 [SCREENSHOT PLACEHOLDER — `docs/screenshots/code-04-csv-helper.png`]**  
> **Visible File Name:** `app/Helpers/Csv.php`  
> Capture your editor showing `app/Helpers/Csv.php` (lines 18–82) with the file tab/path clearly visible.

---

## 2. Actual Design Decisions

### Decision 1: Pure Integer-Cent Arithmetic (`App\Helpers\Money`) Instead of Floating-Point Numbers
- **Alternative Considered:** Using PHP `float` values (`(float) $row['amount']`) when splitting expenses and aggregating balances.
- **Why SplitMate Chose Integer Cents:** IEEE-754 binary floats introduce representation errors on base-10 fractions (e.g., `$0.10 + $0.20`), breaking zero-sum assertions and causing cent-level drift across dozens of splits.
- **Implementation:** `Money::parsePositiveCents()` and `Money::fromDecimalString()` split decimal strings on `'.'` using integer arithmetic (`int` cents), `SplitService` computes shares with `intdiv()`/`%`, and `Money::toDecimal()` formats integers back to `"XX.YY"` strings for MySQL `DECIMAL(10,2)`. Verified in [tests/ExpenseTest.php](file:///c:/xampp/htdocs/SplitMate/tests/ExpenseTest.php) and [tests/BalanceAndSettlementTest.php](file:///c:/xampp/htdocs/SplitMate/tests/BalanceAndSettlementTest.php).

### Decision 2: Dynamically Derived Group Balances & Soft Member Deactivation
- **Alternative Considered:** Maintaining cached `owed_cents` / `net_balance` columns on `group_members`, or hard-deleting `group_members` rows when someone leaves a group.
- **Why SplitMate Chose Dynamic Calculation + Soft Deactivation:** Updating stored balance columns on every expense creation, edit, deletion, and settlement risks desynchronization on partial failures, and deleting membership rows hides historical debts or breaks group balance symmetry. Instead:
  - `GroupMember::deactivate()` marks `status = 'inactive'` and `GroupMember::reactivate()` reuses the existing `(group_id, user_id)` row if they rejoin.
  - `BalanceService` and `DashboardService` always derive debts fresh from `expenses`, `expense_splits`, and `confirmed` `settlements`, guaranteeing a single source of truth and exact zero-sum balances.

### Decision 3: Driver-Conditional `FOR UPDATE` Row Locks for MySQL Production + SQLite Automated Tests
- **Alternative Considered:** Unconditionally appending `FOR UPDATE` to SQL strings (which fails in SQLite), or omitting row locks completely (which leaves concurrent MySQL settlements vulnerable to TOCTOU overpayment races).
- **Implementation:** `Group::lockRow()`, `GroupMember::lockClause()`, and `BalanceService::lockClause()` check `$this->db()->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql'` before emitting `FOR UPDATE`. Production XAMPP MySQL gets strict row-level pessimistic locking, while all 7 standalone PHP test suites run fast and cleanly in isolated SQLite databases.

---

## 3. Real Bugs Encountered and Fixed

All bugs below were identified and fixed during the Phase 10 audit ([docs/TEST_REPORT.md](file:///c:/xampp/htdocs/SplitMate/docs/TEST_REPORT.md)) and verified with automated tests and HTTP checks:

### Bug 1: Unvalidated `date_from` and `date_to` Filter Parameters Risked MySQL Error 1525
- **Where:** [app/Controllers/GroupController.php](file:///c:/xampp/htdocs/SplitMate/app/Controllers/GroupController.php#L78-L83) and [app/Controllers/ExpenseController.php](file:///c:/xampp/htdocs/SplitMate/app/Controllers/ExpenseController.php)
- **What Happened:** Raw `date_from` and `date_to` query parameters from `$_GET` were forwarded straight to `Expense::paginateForGroup()`. Although PDO prepared statements blocked SQL injection, MySQL 8.0 strict mode throws `SQLSTATE[HY000]: 1525 Incorrect DATE value` (triggering an HTTP 500 error) when given malformed input such as `?date_from=not-a-date`.
- **How It Was Fixed:** Added `Validator::sanitizeDateFilter()` in [app/Helpers/Validator.php](file:///c:/xampp/htdocs/SplitMate/app/Helpers/Validator.php#L318-L332) using strict `DateTimeImmutable::createFromFormat('!Y-m-d', $trimmed)` calendar validation (returning `''` for invalid dates), applied it in both controllers, and covered it with `SecurityAuditTest::testInvalidDateFilterValuesAreSanitized`.

### Bug 2: Hardcoded `$` Prefix on Monthly Expense Chart Y-Axis
- **Where:** [public/assets/js/dashboard.js](file:///c:/xampp/htdocs/SplitMate/public/assets/js/dashboard.js#L25-L55)
- **What Happened:** While KPI stat cards displayed the user's formatted currency string from the backend (`total_paid_formatted`), the Chart.js monthly bar chart Y-axis tick callback hardcoded a literal `'$'` prefix (`'$' + Number(val).toFixed(0)`), showing `$` even when a user belonged to `EUR`, `GBP`, `BDT`, `INR`, `CAD`, or `AUD` groups.
- **How It Was Fixed:** Mapped `stats.currency_code` through the `SYMBOLS` lookup object into `currencyPrefix` inside `renderStats()`, updating the Y-axis tick formatter to use `currencyPrefix`.

### Bug 3: Missing `Cache-Control: no-store` on Authenticated Pages & Root `.htaccess` Exposure Gap
- **Where:** [app/Middleware/AuthMiddleware.php](file:///c:/xampp/htdocs/SplitMate/app/Middleware/AuthMiddleware.php) and [.htaccess](file:///c:/xampp/htdocs/SplitMate/.htaccess)
- **What Happened:**
  1. Authenticated pages returned security headers (`X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`) but lacked cache-control directives, risking browser Back-button display of cached private financial screens after logout on shared computers.
  2. When running under XAMPP's `http://localhost/SplitMate/` folder path (instead of a VirtualHost rooted at `public/`), root `.htaccess` blocked listed folders and `README.md`, but failed to block `.gitignore` or `AI_LOG.md`.
- **How It Was Fixed:** `AuthMiddleware::handle()` now sets `Cache-Control: no-store, no-cache, must-revalidate` and `Pragma: no-cache` on authenticated responses, and root `.htaccess` now blocks all leading dotfiles (`\.`) as well as `AI_LOG\.md`. *(Runtime Apache `.htaccess` verification on XAMPP Apache remains pending live Apache execution.)*

---

## 4. Automated Test Execution Snapshot Placeholder

> **📸 [SCREENSHOT PLACEHOLDER — `docs/screenshots/code-05-tests-cli.png`]**  
> **Visible File Names / Command:** Terminal showing execution of `php tests/AuthTest.php`, `GroupTest.php`, `ExpenseTest.php`, `BalanceAndSettlementTest.php`, `DashboardTest.php`, `ExportTest.php`, and `SecurityAuditTest.php` (`60 passed, 0 failed`).
