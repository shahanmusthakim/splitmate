# SplitMate — Code Walkthrough

This walkthrough explains core architectural components of the upgraded **SplitMate** application, highlights design decisions grounded in the code, and documents real bugs uncovered and fixed during audits ([docs/TEST_REPORT.md](file:///c:/xampp/htdocs/SplitMate/docs/TEST_REPORT.md)).

---

## 1. Key Source Files Explained

### 1.1 Deterministic Integer-Cent Equal Splitting — `app/Services/SplitService.php`
**File:** [app/Services/SplitService.php](file:///c:/xampp/htdocs/SplitMate/app/Services/SplitService.php) (`splitEqually()`)

`SplitService` ensures every shared expense divides cleanly across $N$ eligible members without floating-point errors:
1. Validates `$totalCents >= 1`, deduplicates `$participantIds` preserving display order, and rejects splits where `$totalCents < $count` (`expense_splits.amount > 0`).
2. Computes `$baseShare = intdiv($totalCents, $count)` and `$remainder = $totalCents % $count`, assigning `+1` cent to the first `$remainder` participants.
3. Asserts `array_sum($shares) === $totalCents` before returning.

---

### 1.2 Integer-Cent Balance & Fund Pool Accounting — `app/Services/BalanceService.php`
**File:** [app/Services/BalanceService.php](file:///c:/xampp/htdocs/SplitMate/app/Services/BalanceService.php) (`groupSummary()`)

1. **Derived Pool Balance Formula:** Computes `current_group_balance_cents = $totalDepositsCents - $totalGroupExpensesCents` and available pool funds `group_balance_cents = $totalDepositsCents - $totalPoolExpensesCents` strictly from active `group_deposits` and active `expenses` (`paid_by IS NULL` for pool disbursements vs optional member-paid expenses).
2. **Member Net Conservation Guard:** Calculates each participant's net ledger position (`net_cents = deposits_cents + paid_cents - share_cents`) across active and historical financial members and throws a `LogicException` if `array_sum` deviates from `group_balance_cents`.
3. **Individual Charge Separation:** Leaves single-member fines, penalties, and extra bills (`individual_expenses`) outside shared group balance deductions so shared group funds cannot be silently eroded by individual charges.

---

### 1.3 Late-Joiner Eligibility & Fund Integrity — `app/Services/ExpenseService.php` & `app/Services/DepositService.php`
**Files:** [app/Services/ExpenseService.php](file:///c:/xampp/htdocs/SplitMate/app/Services/ExpenseService.php), [app/Services/DepositService.php](file:///c:/xampp/htdocs/SplitMate/app/Services/DepositService.php)

- **Late-Joiner Server Guard:** Before inserting or updating a group expense, `ExpenseService::validateAndVerifyMembers()` calls `$this->groupService->isUserEligibleOnDate($groupId, $participantId, $expenseDate)` against `membership_history` (`effective_from <= date AND (effective_to IS NULL OR effective_to >= date)`), preventing admins or forged API payloads from billing late joiners for older bills.
- **Pool Overdraft & Soft-Reversal Guards:** Paying from shared `Group Balance` (`paid_by = NULL`) locks the group row, resolves an open `FinancialPeriod`, checks `amount_cents <= available_cents`, and rejects overdrafts. Similarly, `DepositService::update()` and `reverse()` lock the group row and block reductions/reversals that would push available pool funds negative (`$totalPoolExpenses > $newDeposits`).

---

### 1.4 Privacy-Scoped Audit, Reporting & Export — `app/Services/AuditService.php`, `app/Services/FinancialPeriodService.php`, `app/Helpers/Csv.php`
**Files:** [app/Services/AuditService.php](file:///c:/xampp/htdocs/SplitMate/app/Services/AuditService.php), [app/Services/FinancialPeriodService.php](file:///c:/xampp/htdocs/SplitMate/app/Services/FinancialPeriodService.php), [app/Helpers/Csv.php](file:///c:/xampp/htdocs/SplitMate/app/Helpers/Csv.php)

- Individual fines/penalties (`individual_expenses`) target one member only and must not leak to other non-admin group members.
- `AuditService::groupFeed()`, `FinancialPeriodService::report()`, `DashboardService::groupDashboard()`, `IndividualExpenseService::forGroup()`, and `ExportService::buildGroupCsv()` consistently inspect the caller's role (`admin` vs `member`) and hide other members' private fines/audit snapshots from non-admin viewers.
- `Csv::sanitizeCell()` prefixes spreadsheet formula triggers (`=`, `+`, `-`, `@`, `\t`, `\r`) with `'` while preserving validated decimal values in the numeric `Amount` column.

---

## 2. Architecture Decisions

1. **Integer-Cent Arithmetic & Derived Balances:** `App\Helpers\Money` parses strings to integer cents (`10.50` -> `1050`) and `BalanceService` derives balances strictly from active `group_deposits`, active `expenses`, and `expense_splits` (`Current Group Balance = Total Deposits - Total Group Expenses`) rather than storing mutable balance counters that can drift.
2. **Non-Destructive Soft Reversals + Immutable Audit Logs:** Financial entities (`group_deposits`, `expenses`, `individual_expenses`) transition to `status = 'reversed'` with `reversed_by`, `reversed_at`, `reversal_reason`, and before/after JSON snapshots in `audit_logs`, preserving financial traceability while removing reversed entries from live totals, charts, and CSV exports.
3. **Single-Transaction Notifications & Driver-Conditional Locks:** Financial services invoke `NotificationService` inside the same `Database::transaction()` block so alerts never persist for rolled-back writes (and rolled-back tests verified in `NotificationAndAuditTest`), while `FOR UPDATE` locking activates selectively when running under `pdo_mysql`.

---

## 3. Real Bugs Encountered and Fixed During Audits

### Bug 1: Unvalidated `date_from` / `date_to` Risked MySQL Error `1525` *(Phase 10 Audit)*
- **Where:** `GroupController::show()`, `ExpenseController::apiList()`, `Validator::sanitizeDateFilter()`
- **Fix:** Validated filter dates with `DateTimeImmutable::createFromFormat('!Y-m-d', $trimmed)` (returning `''` for malformed strings) so strict MySQL 8+ rejects bad URL filters gracefully.

### Bug 2: Non-Admin Privacy Leakage in Audit API (`GET /api/groups/{id}/audit-logs`) *(Phase 7 Audit)*
- **Where:** [app/Services/AuditService.php](file:///c:/xampp/htdocs/SplitMate/app/Services/AuditService.php#L128-L150) (`groupFeed()`)
- **What Happened:** `views/groups/show.php` masked other members' individual fines in HTML, and `DashboardService`/`ExportService` masked them in dashboards/CSV exports, but `AuditService::groupFeed()` returned unfiltered `audit_logs` rows (including `entity_type = 'individual_expense'` JSON payloads) when called directly by a regular member via `GET /api/groups/{id}/audit-logs`.
- **Fix:** Scoped `AuditService::groupFeed()` by role so non-admin callers receive only group-wide audit logs plus `individual_expense` logs where `target_user_id === $actorUserId`, verified by `GroupFinancialDashboardAndExportTest::testDashboardAndAuditJsonApiControllers()`.

### Bug 3: Non-Admin Privacy Leakage in Monthly Period Report (`FinancialPeriodService::report`) *(Phase 7 Audit)*
- **Where:** [app/Services/FinancialPeriodService.php](file:///c:/xampp/htdocs/SplitMate/app/Services/FinancialPeriodService.php#L196-L246), [views/groups/period-report.php](file:///c:/xampp/htdocs/SplitMate/views/groups/period-report.php)
- **What Happened:** Calling `/groups/{id}/periods/{periodId}` as a non-admin member previously queried all members' `individual_expenses` rows (`userId = null`) and printed every member's individual charge total in the monthly report table.
- **Fix:** Scoped `FinancialPeriodService::report()` and `buildPeriodMemberRows()` for non-admin members (`individual_expenses` filtered to `$userId`, other members' `individual_charges_cents` set to `null`, UI rendering `Private`), verified in `GroupLifecycleAndPeriodsTest::testMonthlyReportTotalsPartialMonthFlagAndPublishNotification()` and `check_phase7_live.php`.
