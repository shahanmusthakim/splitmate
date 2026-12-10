<?php

declare(strict_types=1);

/**
 * Automated tests for Major Upgrade Phase 5:
 *  - Per-Group Financial Dashboard calculations, period filtering & privacy rules
 *  - Global Dashboard soft-reversal filtering & individual charge integration
 *  - CSV Export active-record filtering, individual charges, and privacy scoping
 *  - DashboardController::apiGroupDashboard and AuditController::apiIndex HTTP JSON APIs
 *
 * Run: php tests/GroupFinancialDashboardAndExportTest.php
 */

define('SPLITMATE_TESTING', true);
define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/app/Core/Autoloader.php';
App\Core\Autoloader::register(BASE_PATH . '/app');

use App\Controllers\AuditController;
use App\Controllers\DashboardController;
use App\Core\Auth;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Models\AuditLog;
use App\Models\Expense;
use App\Models\ExpenseSplit;
use App\Models\Group;
use App\Models\GroupDeposit;
use App\Models\GroupMember;
use App\Models\IndividualExpense;
use App\Models\Notification;
use App\Models\Settlement;
use App\Models\User;
use App\Services\AuditService;
use App\Services\DashboardService;
use App\Services\DepositService;
use App\Services\ExpenseService;
use App\Services\ExportService;
use App\Services\FinancialPeriodService;
use App\Services\GroupService;
use App\Services\IndividualExpenseService;
use App\Services\NotificationService;
use App\Services\SplitService;

if (!isset($_SESSION)) {
    $_SESSION = [];
}

final class GroupFinancialDashboardAndExportTestRunner
{
    private int $passed = 0;
    private int $failed = 0;

    public function run(): int
    {
        $tests = [
            'testGroupDashboardMetricsPrivacyAndCategorySummary',
            'testReversalsExcludedFromDashboardsAndCsvExport',
            'testPeriodFilterAndMemberPrivacyInCsvExport',
            'testDashboardAndAuditJsonApiControllers',
        ];

        foreach ($tests as $test) {
            $pdo = $this->createInMemoryDb();
            Database::setConnection($pdo);
            $_SESSION = [];
            Auth::resetCache();

            try {
                $this->{$test}($pdo);
                $this->passed++;
                echo "[PASS] {$test}\n";
            } catch (Throwable $e) {
                $this->failed++;
                echo "[FAIL] {$test}: {$e->getMessage()}\n";
            }
        }

        echo sprintf("\nResults: %d passed, %d failed\n", $this->passed, $this->failed);

        return $this->failed === 0 ? 0 : 1;
    }

    private function createInMemoryDb(): PDO
    {
        $pdo = new PDO('sqlite::memory:', null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $pdo->exec('PRAGMA foreign_keys = ON');

        $pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, full_name VARCHAR(100) NOT NULL, email VARCHAR(255) NOT NULL UNIQUE, password_hash VARCHAR(255) NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)');
        $pdo->exec('CREATE TABLE `groups` (id INTEGER PRIMARY KEY AUTOINCREMENT, name VARCHAR(100) NOT NULL, description VARCHAR(500) NULL, created_by INTEGER NOT NULL, currency_code CHAR(3) NOT NULL DEFAULT "USD", group_type TEXT NOT NULL DEFAULT "monthly", start_date DATE NOT NULL DEFAULT "2026-01-01", end_date DATE NULL, status TEXT NOT NULL DEFAULT "active", closed_at DATETIME NULL, closed_by INTEGER NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (created_by) REFERENCES users(id), FOREIGN KEY (closed_by) REFERENCES users(id))');
        $pdo->exec('CREATE TABLE group_members (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER NOT NULL, user_id INTEGER NOT NULL, role TEXT NOT NULL DEFAULT "member", status TEXT NOT NULL DEFAULT "active", joined_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE (group_id, user_id), FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE, FOREIGN KEY (user_id) REFERENCES users(id))');
        $pdo->exec('CREATE TABLE membership_history (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER NOT NULL, user_id INTEGER NOT NULL, role TEXT NOT NULL DEFAULT "member", effective_from DATE NOT NULL, effective_to DATE NULL, added_by INTEGER NULL, removed_by INTEGER NULL, note VARCHAR(255) NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE)');
        $pdo->exec('CREATE TABLE financial_periods (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER NOT NULL, period_key CHAR(7) NOT NULL, label VARCHAR(100) NOT NULL, start_date DATE NOT NULL, end_date DATE NOT NULL, status TEXT NOT NULL DEFAULT "open", published_at DATETIME NULL, published_by INTEGER NULL, closed_at DATETIME NULL, closed_by INTEGER NULL, created_by INTEGER NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE (group_id, period_key), FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE)');
        $pdo->exec('CREATE TABLE expenses (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER NOT NULL, paid_by INTEGER NULL, financial_period_id INTEGER NULL, category VARCHAR(50) NOT NULL DEFAULT "other", description VARCHAR(255) NOT NULL, amount DECIMAL(10,2) NOT NULL CHECK (amount > 0), expense_date DATE NOT NULL, status TEXT NOT NULL DEFAULT "active", created_by INTEGER NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_by INTEGER NULL, updated_at DATETIME NULL, reversed_by INTEGER NULL, reversed_at DATETIME NULL, reversal_reason VARCHAR(255) NULL, FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE, FOREIGN KEY (financial_period_id) REFERENCES financial_periods(id) ON DELETE SET NULL)');
        $pdo->exec('CREATE TABLE expense_splits (id INTEGER PRIMARY KEY AUTOINCREMENT, expense_id INTEGER NOT NULL, user_id INTEGER NOT NULL, amount DECIMAL(10,2) NOT NULL CHECK (amount > 0), UNIQUE (expense_id, user_id), FOREIGN KEY (expense_id) REFERENCES expenses(id) ON DELETE CASCADE)');
        $pdo->exec('CREATE TABLE settlements (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER NOT NULL, paid_by INTEGER NOT NULL, paid_to INTEGER NOT NULL, amount DECIMAL(10,2) NOT NULL CHECK (amount > 0), settlement_date DATE NOT NULL, created_by INTEGER NOT NULL, status TEXT NOT NULL DEFAULT "confirmed", created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, CHECK (paid_by != paid_to), FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE)');
        $pdo->exec('CREATE TABLE group_deposits (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER NOT NULL, user_id INTEGER NOT NULL, financial_period_id INTEGER NULL, amount DECIMAL(10,2) NOT NULL CHECK (amount > 0), payment_method VARCHAR(50) NULL, note VARCHAR(255) NULL, deposit_date DATE NOT NULL, status TEXT NOT NULL DEFAULT "active", created_by INTEGER NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_by INTEGER NULL, updated_at DATETIME NULL, reversed_by INTEGER NULL, reversed_at DATETIME NULL, reversal_reason VARCHAR(255) NULL, FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE, FOREIGN KEY (financial_period_id) REFERENCES financial_periods(id) ON DELETE SET NULL)');
        $pdo->exec('CREATE TABLE individual_expenses (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER NOT NULL, user_id INTEGER NOT NULL, financial_period_id INTEGER NULL, expense_type TEXT NOT NULL DEFAULT "extra_bill", description VARCHAR(255) NOT NULL, amount DECIMAL(10,2) NOT NULL CHECK (amount > 0), expense_date DATE NOT NULL, status TEXT NOT NULL DEFAULT "active", created_by INTEGER NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_by INTEGER NULL, updated_at DATETIME NULL, reversed_by INTEGER NULL, reversed_at DATETIME NULL, reversal_reason VARCHAR(255) NULL, FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE, FOREIGN KEY (user_id) REFERENCES users(id), FOREIGN KEY (financial_period_id) REFERENCES financial_periods(id) ON DELETE SET NULL)');
        $pdo->exec('CREATE TABLE audit_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER NOT NULL, actor_user_id INTEGER NOT NULL, entity_type VARCHAR(40) NOT NULL, entity_id INTEGER NOT NULL, action VARCHAR(40) NOT NULL, target_user_id INTEGER NULL, before_state TEXT NULL, after_state TEXT NULL, reason VARCHAR(255) NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE)');
        $pdo->exec('CREATE TABLE notifications (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, group_id INTEGER NOT NULL, notification_type VARCHAR(50) NOT NULL, title VARCHAR(140) NOT NULL, message VARCHAR(500) NOT NULL, related_entity_type VARCHAR(40) NULL, related_entity_id INTEGER NULL, is_read INTEGER NOT NULL DEFAULT 0, read_at DATETIME NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE, FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE)');

        return $pdo;
    }

    private function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        if ($expected !== $actual) {
            throw new RuntimeException(
                sprintf('%s (expected %s, got %s)', $message, var_export($expected, true), var_export($actual, true))
            );
        }
    }

    private function assertTrue(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new RuntimeException($message);
        }
    }

    private function assertThrowsStatus(int $status, callable $fn, string $message): void
    {
        try {
            $fn();
        } catch (HttpException $e) {
            $this->assertSame($status, $e->getStatus(), $message);
            return;
        }
        throw new RuntimeException($message . ' (no HttpException thrown)');
    }

    private function seedScenario(PDO $pdo): array
    {
        $users = new User($pdo);
        $alice = $users->create('Alice Admin', 'alice@example.com', password_hash('Secret123', PASSWORD_DEFAULT));
        $bob = $users->create('Bob Member', 'bob@example.com', password_hash('Secret123', PASSWORD_DEFAULT));
        $carol = $users->create('Carol Member', 'carol@example.com', password_hash('Secret123', PASSWORD_DEFAULT));
        $eve = $users->create('Eve Outsider', 'eve@example.com', password_hash('Secret123', PASSWORD_DEFAULT));

        $groups = new Group($pdo);
        $members = new GroupMember($pdo);
        $gs = new GroupService($groups, $members, $users);
        $gid = (int) $gs->create($alice, ['name' => 'Mess Hall', 'group_type' => 'monthly', 'start_date' => '2026-01-01'])['group_id'];
        $gs->addMember($gid, $alice, 'bob@example.com', '2026-01-01');
        $gs->addMember($gid, $alice, 'carol@example.com', '2026-01-01');

        $fps = new FinancialPeriodService(null, $groups, $gs, null, null, null, null, null, $pdo);
        $audit = new AuditService(new AuditLog($pdo), $gs);
        $notif = new NotificationService(new Notification($pdo), $members);
        $ds = new DepositService(new GroupDeposit($pdo), $groups, $members, $gs, $fps, $audit, $notif);
        $es = new ExpenseService(new Expense($pdo), new ExpenseSplit($pdo), $members, $gs, new SplitService(), new GroupDeposit($pdo), $groups, $fps, $audit, $notif);
        $ies = new IndividualExpenseService(new IndividualExpense($pdo), $groups, $members, $gs, $fps, $audit, $notif);
        $dash = new DashboardService($pdo, $groups, $gs, $fps);
        $export = new ExportService($gs, new Expense($pdo), new ExpenseSplit($pdo), new Settlement($pdo), new GroupDeposit($pdo), new IndividualExpense($pdo));

        // Jan: Deposits Alice $200 + Bob $100; Expenses Food $90 + Gas $30; Individual Bob fine $15 + Carol penalty $25
        $ds->create($gid, $alice, ['user_id' => (string) $alice, 'amount' => '200.00', 'deposit_date' => '2026-01-02', 'payment_method' => 'Bank']);
        $ds->create($gid, $alice, ['user_id' => (string) $bob, 'amount' => '100.00', 'deposit_date' => '2026-01-03', 'payment_method' => 'Cash']);

        $es->create($gid, $alice, ['description' => 'Rice & Groceries', 'category' => 'food', 'amount' => '90.00', 'expense_date' => '2026-01-05', 'paid_by' => '', 'participants' => [(string) $alice, (string) $bob, (string) $carol]]);
        $es->create($gid, $alice, ['description' => 'Cooking Gas', 'category' => 'gas', 'amount' => '30.00', 'expense_date' => '2026-01-06', 'paid_by' => '', 'participants' => [(string) $alice, (string) $bob, (string) $carol]]);

        $ies->create($gid, $alice, ['user_id' => (string) $bob, 'expense_type' => 'fine', 'description' => 'Bob fine', 'amount' => '15.00', 'expense_date' => '2026-01-10']);
        $ies->create($gid, $alice, ['user_id' => (string) $carol, 'expense_type' => 'penalty', 'description' => 'Carol penalty', 'amount' => '25.00', 'expense_date' => '2026-01-12']);

        return compact('alice', 'bob', 'carol', 'eve', 'gid', 'gs', 'fps', 'ds', 'es', 'ies', 'dash', 'export', 'audit');
    }

    private function testGroupDashboardMetricsPrivacyAndCategorySummary(PDO $pdo): void
    {
        $s = $this->seedScenario($pdo);
        $gid = $s['gid'];

        // Admin view
        $adminDash = $s['dash']->groupDashboard($gid, $s['alice']);
        $this->assertSame(30000, $adminDash['stats']['total_deposit_cents'], 'Total deposits = $300');
        $this->assertSame(12000, $adminDash['stats']['total_group_expense_cents'], 'Total group expenses = $120');
        $this->assertSame(18000, $adminDash['stats']['current_group_balance_cents'], 'Current Group Balance = $300 - $120 = $180');
        $this->assertSame(4000, $adminDash['stats']['total_individual_expense_cents'], 'Total individual expenses = $40');
        $this->assertSame(3, $adminDash['stats']['total_members'], '3 active members');
        $this->assertSame('food', $adminDash['category_chart'][0]['category'], 'Highest spend category is food ($90)');
        $this->assertSame(2, count($adminDash['recent_individual_expenses']), 'Admin sees all individual charges');

        // Member Bob view: sees group deposits/expenses, his own individual charge ($15), NOT Carol's ($25)
        $bobDash = $s['dash']->groupDashboard($gid, $s['bob']);
        $this->assertSame(30000, $bobDash['stats']['total_deposit_cents'], 'Member sees total group deposits');
        $this->assertSame(18000, $bobDash['stats']['current_group_balance_cents'], 'Member sees group balance');
        $this->assertSame(1500, $bobDash['stats']['total_individual_expense_cents'], 'Member individual summary shows only Bob $15');
        $this->assertSame(1, count($bobDash['recent_individual_expenses']), 'Member recent individual list shows only Bob');

        $bobById = [];
        foreach ($bobDash['member_summary'] as $m) {
            $bobById[$m['user_id']] = $m;
        }
        $this->assertSame(10000, $bobById[$s['bob']]['total_deposit_cents'], 'Bob sees deposit total');
        $this->assertSame(1500, $bobById[$s['bob']]['individual_charges_cents'], 'Bob sees his own individual charge total');
        $this->assertSame(null, $bobById[$s['carol']]['individual_charges_cents'], 'Bob cannot see Carol individual charges');

        // Outsider blocked
        $this->assertThrowsStatus(403, fn () => $s['dash']->groupDashboard($gid, $s['eve']), 'Outsider blocked from group dashboard');
    }

    private function testReversalsExcludedFromDashboardsAndCsvExport(PDO $pdo): void
    {
        $s = $this->seedScenario($pdo);
        $gid = $s['gid'];

        // Record extra deposit $50 & expense $10, then soft-reverse both
        $extraDep = (int) $s['ds']->create($gid, $s['alice'], ['user_id' => (string) $s['carol'], 'amount' => '50.00', 'deposit_date' => '2026-01-15'])['deposit_id'];
        $extraExp = (int) $s['es']->create($gid, $s['alice'], ['description' => 'Wrong Snack', 'category' => 'food', 'amount' => '10.00', 'expense_date' => '2026-01-15', 'paid_by' => '', 'participants' => [(string) $s['alice']]])['expense_id'];

        $s['ds']->reverse($gid, $extraDep, $s['alice'], 'Reversed test deposit');
        $s['es']->reverse($gid, $extraExp, $s['alice'], 'Reversed test expense');

        // Global summary for Alice must ignore reversed deposit & expense
        $global = $s['dash']->summary($s['alice'], 6, new DateTimeImmutable('2026-01-31'));
        $this->assertSame(20000, $global['stats']['total_paid_cents'], 'Global dashboard excludes reversed deposit');

        // Group dashboard must stay strictly $300 deposit, $120 expense, $180 balance
        $gDash = $s['dash']->groupDashboard($gid, $s['alice']);
        $this->assertSame(30000, $gDash['stats']['total_deposit_cents'], 'Group dashboard excludes reversed deposit');
        $this->assertSame(12000, $gDash['stats']['total_group_expense_cents'], 'Group dashboard excludes reversed expense');
        $this->assertSame(18000, $gDash['stats']['current_group_balance_cents'], 'Group balance unchanged');

        // CSV Export must not emit reversed items
        $csv = $s['export']->buildGroupCsv($gid, $s['alice'], '2026-01-31');
        $this->assertTrue(!str_contains($csv['content'], 'Wrong Snack'), 'CSV excludes reversed expense');
        $this->assertSame(6, $csv['row_count'], 'Admin CSV contains 2 deposits + 2 expenses + 2 individual charges');
    }

    private function testPeriodFilterAndMemberPrivacyInCsvExport(PDO $pdo): void
    {
        $s = $this->seedScenario($pdo);
        $gid = $s['gid'];

        // Add February 2026 activity
        $s['ds']->create($gid, $s['alice'], ['user_id' => (string) $s['carol'], 'amount' => '75.00', 'deposit_date' => '2026-02-01']);
        $s['es']->create($gid, $s['alice'], ['description' => 'Feb Internet', 'category' => 'internet', 'amount' => '25.00', 'expense_date' => '2026-02-02', 'paid_by' => '', 'participants' => [(string) $s['alice'], (string) $s['bob'], (string) $s['carol']]]);

        $periods = $s['fps']->listSummariesForGroup($gid, $s['alice']);
        $febPeriodId = null;
        foreach ($periods as $p) {
            if ($p['period_key'] === '2026-02') {
                $febPeriodId = (int) $p['id'];
            }
        }
        $this->assertTrue($febPeriodId !== null, 'Feb period created');

        $febDash = $s['dash']->groupDashboard($gid, $s['alice'], $febPeriodId);
        $this->assertSame(7500, $febDash['stats']['total_deposit_cents'], 'Period filter limits deposits to Feb ($75)');
        $this->assertSame(2500, $febDash['stats']['total_group_expense_cents'], 'Period filter limits expenses to Feb ($25)');
        $this->assertSame(5000, $febDash['stats']['current_group_balance_cents'], 'Period filter balance = $50');

        // Bob's CSV export contains Bob fine, must NOT expose Carol's private penalty
        $bobCsv = $s['export']->buildGroupCsv($gid, $s['bob'], '2026-02-10');
        $this->assertTrue(str_contains($bobCsv['content'], 'Bob fine'), 'Bob CSV includes Bob fine');
        $this->assertTrue(!str_contains($bobCsv['content'], 'Carol penalty'), 'Bob CSV must NOT leak Carol private penalty');
    }

    private function testDashboardAndAuditJsonApiControllers(PDO $pdo): void
    {
        $s = $this->seedScenario($pdo);
        $gid = $s['gid'];

        $dashCtrl = new DashboardController($s['dash']);
        $auditCtrl = new AuditController($s['audit']);

        // Unauthenticated requests blocked with 401
        $this->assertThrowsStatus(401, fn () => $dashCtrl->apiGroupDashboard(new Request('GET', "/api/groups/{$gid}/dashboard", '', [], [], []), (string) $gid), 'Unauthenticated group dashboard API blocked');
        $this->assertThrowsStatus(401, fn () => $auditCtrl->apiIndex(new Request('GET', "/api/groups/{$gid}/audit-logs", '', [], [], []), (string) $gid), 'Unauthenticated audit API blocked');

        // Authenticate as Bob -> succeeds cleanly
        Auth::login($s['bob']);

        ob_start();
        $dashCtrl->apiGroupDashboard(new Request('GET', "/api/groups/{$gid}/dashboard", '', [], [], []), (string) $gid);
        $dashJson = json_decode((string) ob_get_clean(), true);
        $this->assertTrue($dashJson['success'] === true, 'Group dashboard API returns success');
        $this->assertSame(30000, $dashJson['data']['stats']['total_deposit_cents'], 'Group dashboard JSON deposits exact');

        ob_start();
        $auditCtrl->apiIndex(new Request('GET', "/api/groups/{$gid}/audit-logs", '', [], [], []), (string) $gid);
        $auditJson = json_decode((string) ob_get_clean(), true);
        $this->assertTrue($auditJson['success'] === true, 'Audit logs API returns success');
        $this->assertTrue(count($auditJson['data']['logs']) >= 6, 'Audit trail includes group, member, deposit, and expense events');

        foreach ($auditJson['data']['logs'] as $logRow) {
            if (($logRow['entity_type'] ?? '') === 'individual_expense') {
                $this->assertSame($s['bob'], (int) ($logRow['target_user_id'] ?? 0), 'Non-admin member audit API never exposes other members private fines');
            }
        }
    }
}

exit((new GroupFinancialDashboardAndExportTestRunner())->run());
