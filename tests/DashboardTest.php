<?php

declare(strict_types=1);

/**
 * Automated tests for Phase 9A Dashboard & Analytics calculations.
 *
 * Uses an isolated in-memory SQLite PDO instance matching database/schema.sql.
 * Run: php tests/DashboardTest.php
 */

define('SPLITMATE_TESTING', true);
define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/app/Core/Autoloader.php';
App\Core\Autoloader::register(BASE_PATH . '/app');

use App\Core\Database;
use App\Models\Expense;
use App\Models\ExpenseSplit;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Settlement;
use App\Models\User;
use App\Services\BalanceService;
use App\Services\DashboardService;
use App\Services\ExpenseService;
use App\Services\GroupService;
use App\Services\SettlementService;
use App\Services\SplitService;

if (!isset($_SESSION)) {
    $_SESSION = [];
}

final class DashboardTestRunner
{
    private int $passed = 0;
    private int $failed = 0;

    public function run(): int
    {
        $tests = [
            'testEmptyDashboardForNewUser',
            'testBobDashboardMatchesSeedSqlAndBalanceServiceExactly',
            'testGroupIsolationAndNoPrivateDataLeakage',
            'testLeavingGroupRemovesItFromDashboardStats',
            'testMonthlyAndGroupChartsAcrossMultipleMonths',
            'testPendingSettlementsDoNotReduceDashboardDebtsAndRecentLimitIsFive',
        ];

        foreach ($tests as $test) {
            $pdo = $this->createInMemoryDb();
            Database::setConnection($pdo);
            $_SESSION = [];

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

        $pdo->exec(
            'CREATE TABLE users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                full_name VARCHAR(100) NOT NULL,
                email VARCHAR(255) NOT NULL UNIQUE,
                password_hash VARCHAR(255) NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            )'
        );
        $pdo->exec(
            'CREATE TABLE `groups` (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name VARCHAR(100) NOT NULL,
                description VARCHAR(500) NULL,
                created_by INTEGER NOT NULL,
                currency_code CHAR(3) NOT NULL DEFAULT "USD",
                group_type TEXT NOT NULL DEFAULT "one_time",
                start_date DATE NOT NULL DEFAULT "2026-01-01",
                end_date DATE NULL,
                status TEXT NOT NULL DEFAULT "active",
                closed_at DATETIME NULL,
                closed_by INTEGER NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT,
                FOREIGN KEY (closed_by) REFERENCES users(id) ON DELETE RESTRICT
            )'
        );
        $pdo->exec(
            'CREATE TABLE group_members (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                group_id INTEGER NOT NULL,
                user_id INTEGER NOT NULL,
                role TEXT NOT NULL DEFAULT "member",
                status TEXT NOT NULL DEFAULT "active",
                joined_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE (group_id, user_id),
                FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT
            )'
        );
        $pdo->exec(
            'CREATE TABLE financial_periods (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                group_id INTEGER NOT NULL,
                period_key CHAR(7) NOT NULL,
                label VARCHAR(100) NOT NULL,
                start_date DATE NOT NULL,
                end_date DATE NOT NULL,
                status TEXT NOT NULL DEFAULT "open",
                published_at DATETIME NULL,
                published_by INTEGER NULL,
                closed_at DATETIME NULL,
                closed_by INTEGER NULL,
                created_by INTEGER NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE (group_id, period_key),
                FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE
            )'
        );
        $pdo->exec(
            'CREATE TABLE expenses (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                group_id INTEGER NOT NULL,
                paid_by INTEGER NULL,
                financial_period_id INTEGER NULL,
                category VARCHAR(50) NOT NULL DEFAULT "other",
                description VARCHAR(255) NOT NULL,
                amount DECIMAL(10,2) NOT NULL CHECK (amount > 0),
                expense_date DATE NOT NULL,
                status TEXT NOT NULL DEFAULT "active",
                created_by INTEGER NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_by INTEGER NULL,
                updated_at DATETIME NULL,
                reversed_by INTEGER NULL,
                reversed_at DATETIME NULL,
                reversal_reason VARCHAR(255) NULL,
                FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE,
                FOREIGN KEY (paid_by) REFERENCES users(id) ON DELETE RESTRICT,
                FOREIGN KEY (financial_period_id) REFERENCES financial_periods(id) ON DELETE SET NULL,
                FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
            )'
        );
        $pdo->exec(
            'CREATE TABLE group_deposits (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                group_id INTEGER NOT NULL,
                user_id INTEGER NOT NULL,
                financial_period_id INTEGER NULL,
                amount DECIMAL(10,2) NOT NULL CHECK (amount > 0),
                payment_method VARCHAR(50) NULL,
                note VARCHAR(255) NULL,
                deposit_date DATE NOT NULL,
                status TEXT NOT NULL DEFAULT "active",
                created_by INTEGER NOT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                updated_by INTEGER NULL,
                updated_at DATETIME NULL,
                reversed_by INTEGER NULL,
                reversed_at DATETIME NULL,
                reversal_reason VARCHAR(255) NULL,
                FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT,
                FOREIGN KEY (financial_period_id) REFERENCES financial_periods(id) ON DELETE SET NULL,
                FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
            )'
        );
        $pdo->exec(
            'CREATE TABLE expense_splits (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                expense_id INTEGER NOT NULL,
                user_id INTEGER NOT NULL,
                amount DECIMAL(10,2) NOT NULL CHECK (amount > 0),
                UNIQUE (expense_id, user_id),
                FOREIGN KEY (expense_id) REFERENCES expenses(id) ON DELETE CASCADE,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT
            )'
        );
        $pdo->exec(
            'CREATE TABLE settlements (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                group_id INTEGER NOT NULL,
                paid_by INTEGER NOT NULL,
                paid_to INTEGER NOT NULL,
                amount DECIMAL(10,2) NOT NULL CHECK (amount > 0),
                settlement_date DATE NOT NULL,
                created_by INTEGER NOT NULL,
                status TEXT NOT NULL DEFAULT "confirmed",
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                CHECK (paid_by != paid_to),
                FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE,
                FOREIGN KEY (paid_by) REFERENCES users(id) ON DELETE RESTRICT,
                FOREIGN KEY (paid_to) REFERENCES users(id) ON DELETE RESTRICT,
                FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
            )'
        );
        $pdo->exec('CREATE TABLE individual_expenses (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER NOT NULL, user_id INTEGER NOT NULL, financial_period_id INTEGER NULL, expense_type TEXT NOT NULL DEFAULT "extra_bill", description VARCHAR(255) NOT NULL, amount DECIMAL(10,2) NOT NULL CHECK (amount > 0), expense_date DATE NOT NULL, status TEXT NOT NULL DEFAULT "active", created_by INTEGER NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_by INTEGER NULL, updated_at DATETIME NULL, reversed_by INTEGER NULL, reversed_at DATETIME NULL, reversal_reason VARCHAR(255) NULL, FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE, FOREIGN KEY (user_id) REFERENCES users(id), FOREIGN KEY (financial_period_id) REFERENCES financial_periods(id) ON DELETE SET NULL)');
        $pdo->exec('CREATE TABLE membership_history (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER NOT NULL, user_id INTEGER NOT NULL, role TEXT NOT NULL DEFAULT "member", effective_from DATE NOT NULL, effective_to DATE NULL, added_by INTEGER NULL, removed_by INTEGER NULL, note VARCHAR(255) NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE)');
        $pdo->exec('CREATE TABLE audit_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER NOT NULL, actor_user_id INTEGER NOT NULL, entity_type VARCHAR(40) NOT NULL, entity_id INTEGER NOT NULL, action VARCHAR(40) NOT NULL, target_user_id INTEGER NULL, before_state TEXT NULL, after_state TEXT NULL, reason VARCHAR(255) NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE)');
        $pdo->exec('CREATE TABLE notifications (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, group_id INTEGER NOT NULL, notification_type VARCHAR(50) NOT NULL, title VARCHAR(140) NOT NULL, message VARCHAR(500) NOT NULL, related_entity_type VARCHAR(40) NULL, related_entity_id INTEGER NULL, is_read INTEGER NOT NULL DEFAULT 0, read_at DATETIME NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE, FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE)');

        return $pdo;
    }

    private function createUser(PDO $pdo, string $name, string $email): int
    {
        return (new User($pdo))->create($name, $email, password_hash('Secret123', PASSWORD_DEFAULT));
    }

    private function makeServices(PDO $pdo): array
    {
        $groups = new Group($pdo);
        $members = new GroupMember($pdo);
        $users = new User($pdo);
        $groupService = new GroupService($groups, $members, $users);
        $expenseService = new ExpenseService(
            new Expense($pdo),
            new ExpenseSplit($pdo),
            $members,
            $groupService,
            new SplitService()
        );
        $balanceService = new BalanceService($pdo, $groupService, $members);
        $settlementService = new SettlementService(
            new Settlement($pdo),
            $groups,
            $members,
            $groupService,
            $balanceService
        );
        $dashboardService = new DashboardService($pdo, $groups);

        return [$groupService, $expenseService, $balanceService, $settlementService, $dashboardService];
    }

    /** Seed the exact multi-group data from database/seed.sql. */
    private function seedTwoGroups(PDO $pdo): array
    {
        $alice = $this->createUser($pdo, 'Alice Johnson', 'alice@example.com');
        $bob = $this->createUser($pdo, 'Bob Smith', 'bob@example.com');
        $charlie = $this->createUser($pdo, 'Charlie Davis', 'charlie@example.com');
        $diana = $this->createUser($pdo, 'Diana Wilson', 'diana@example.com');

        [$gs, $es, , $ss] = $this->makeServices($pdo);

        // Group 1: Apartment 4B
        $g1 = (int) $gs->create($alice, ['name' => 'Apartment 4B', 'currency_code' => 'USD', 'start_date' => '2026-11-01'])['group_id'];
        $gs->addMember($g1, $alice, 'bob@example.com', '2026-11-01');
        $gs->addMember($g1, $alice, 'charlie@example.com', '2026-11-01');

        $g1All = [(string) $alice, (string) $bob, (string) $charlie];
        $es->create($g1, $alice, [
            'description' => 'Weekly groceries', 'amount' => '67.50',
            'expense_date' => '2026-11-20', 'paid_by' => (string) $alice, 'participants' => $g1All,
        ]);
        $es->create($g1, $alice, [
            'description' => 'November electric bill', 'amount' => '95.40',
            'expense_date' => '2026-11-22', 'paid_by' => (string) $bob, 'participants' => $g1All,
        ]);
        $es->create($g1, $alice, [
            'description' => 'Monthly Wi-Fi', 'amount' => '45.99',
            'expense_date' => '2026-11-25', 'paid_by' => (string) $alice, 'participants' => $g1All,
        ]);
        $es->create($g1, $alice, [
            'description' => 'Cleaning supplies', 'amount' => '32.75',
            'expense_date' => '2026-11-27', 'paid_by' => (string) $charlie, 'participants' => $g1All,
        ]);

        // Group 2: Weekend Trip (Bob is admin)
        $g2 = (int) $gs->create($bob, ['name' => 'Weekend Trip', 'currency_code' => 'USD', 'start_date' => '2026-11-01'])['group_id'];
        $gs->addMember($g2, $bob, 'alice@example.com', '2026-11-01');
        $gs->addMember($g2, $bob, 'diana@example.com', '2026-11-01');

        $g2Order = [(string) $bob, (string) $alice, (string) $diana];
        $es->create($g2, $bob, [
            'description' => 'Gas for the trip', 'amount' => '55.00',
            'expense_date' => '2026-11-23', 'paid_by' => (string) $bob, 'participants' => $g2Order,
        ]);
        $es->create($g2, $bob, [
            'description' => 'Hotel room', 'amount' => '240.00',
            'expense_date' => '2026-11-23', 'paid_by' => (string) $alice, 'participants' => $g2Order,
        ]);
        $es->create($g2, $bob, [
            'description' => 'Dinner at Seaside Grill', 'amount' => '78.50',
            'expense_date' => '2026-11-24', 'paid_by' => (string) $diana, 'participants' => $g2Order,
        ]);

        // Settlements (recorded by group admin)
        $ss->record($g1, $alice, ['paid_by' => (string) $charlie, 'paid_to' => (string) $alice, 'amount' => '20.00', 'settlement_date' => '2026-11-28']);
        $ss->record($g2, $bob, ['paid_by' => (string) $diana, 'paid_to' => (string) $alice, 'amount' => '50.00', 'settlement_date' => '2026-11-28']);

        return compact('g1', 'g2', 'alice', 'bob', 'charlie', 'diana');
    }

    private function assertTrue(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new RuntimeException($message);
        }
    }

    private function assertSame(mixed $expected, mixed $actual, string $message): void
    {
        if ($expected !== $actual) {
            throw new RuntimeException(
                sprintf('%s (expected %s, got %s)', $message, var_export($expected, true), var_export($actual, true))
            );
        }
    }

    private function testEmptyDashboardForNewUser(PDO $pdo): void
    {
        $userId = $this->createUser($pdo, 'New User', 'new@example.com');
        [, , , , $ds] = $this->makeServices($pdo);

        $summary = $ds->summary($userId, 6, new DateTimeImmutable('2026-11-30'));
        $this->assertSame(0, $summary['stats']['total_groups'], 'Zero groups');
        $this->assertSame(0, $summary['stats']['total_paid_cents'], 'Zero paid');
        $this->assertSame(0, $summary['stats']['you_owe_cents'], 'Zero owed');
        $this->assertSame(0, $summary['stats']['owed_to_you_cents'], 'Zero owed to user');
        $this->assertSame(6, count($summary['monthly_chart']), '6 month buckets generated even when empty');
        $this->assertSame([], $summary['recent_expenses'], 'No recent expenses');
        $this->assertSame([], $summary['recent_settlements'], 'No recent settlements');
    }

    private function testBobDashboardMatchesSeedSqlAndBalanceServiceExactly(PDO $pdo): void
    {
        $s = $this->seedTwoGroups($pdo);
        [, , $bs, , $ds] = $this->makeServices($pdo);

        $dash = $ds->summary($s['bob'], 6, new DateTimeImmutable('2026-11-30'));

        $this->assertSame(2, $dash['stats']['total_groups'], 'Bob has 2 active groups');
        $this->assertSame(15040, $dash['stats']['total_paid_cents'], 'Bob paid $95.40 + $55.00 = $150.40');
        $this->assertSame('$150.40', $dash['stats']['total_paid_formatted'], 'Formatted paid amount');
        $this->assertSame(7554, $dash['stats']['you_owe_cents'], 'Bob owes $6.03 + $61.67 + $7.84 = $75.54');
        $this->assertSame(2088, $dash['stats']['owed_to_you_cents'], 'Charlie owes Bob $20.88');

        // Cross-check Dashboard totals directly against BalanceService::groupSummary()
        $expectedYouOwe = 0;
        $expectedOwedToYou = 0;
        foreach ([$s['g1'], $s['g2']] as $gid) {
            $gSum = $bs->groupSummary($gid, $s['bob']);
            foreach ($gSum['user_owes'] as $d) {
                $expectedYouOwe += $d['amount_cents'];
            }
            foreach ($gSum['owed_to_user'] as $d) {
                $expectedOwedToYou += $d['amount_cents'];
            }
        }
        $this->assertSame($expectedYouOwe, $dash['stats']['you_owe_cents'], 'Matches BalanceService you_owe');
        $this->assertSame($expectedOwedToYou, $dash['stats']['owed_to_you_cents'], 'Matches BalanceService owed_to_you');

        // Group chart totals: Apartment 4B = $241.64 (24164), Weekend Trip = $373.50 (37350)
        $this->assertSame(2, count($dash['group_chart']), 'Group chart has 2 groups');
        $this->assertSame('Weekend Trip', $dash['group_chart'][0]['group_name'], 'Highest spending group first');
        $this->assertSame(37350, $dash['group_chart'][0]['total_spent_cents'], 'Weekend Trip total = $373.50');
        $this->assertSame(24164, $dash['group_chart'][1]['total_spent_cents'], 'Apartment 4B total = $241.64');
    }

    private function testGroupIsolationAndNoPrivateDataLeakage(PDO $pdo): void
    {
        $s = $this->seedTwoGroups($pdo);
        $outsider = $this->createUser($pdo, 'Eve Secret', 'eve_private@example.com');
        [$gs, $es, , , $ds] = $this->makeServices($pdo);

        // Eve only creates her own small group, never joins g1 or g2
        $gEve = (int) $gs->create($outsider, ['name' => 'Eve Solo', 'currency_code' => 'USD', 'start_date' => '2026-11-01'])['group_id'];
        $es->create($gEve, $outsider, [
            'description' => 'Eve coffee', 'amount' => '5.00', 'expense_date' => '2026-11-30',
            'paid_by' => (string) $outsider, 'participants' => [(string) $outsider],
        ]);

        $eveDash = $ds->summary($outsider, 6, new DateTimeImmutable('2026-11-30'));
        $this->assertSame(1, $eveDash['stats']['total_groups'], 'Eve sees only 1 group');
        $this->assertSame(500, $eveDash['stats']['total_paid_cents'], 'Eve sees only her $5.00');
        $this->assertSame(1, count($eveDash['recent_expenses']), 'Eve sees only her expense');
        $this->assertSame([], $eveDash['recent_settlements'], 'Eve cannot see settlements from g1/g2');

        // Ensure no emails or password hashes leak anywhere in Bob's dashboard payload
        $bobJson = json_encode($ds->summary($s['bob'], 6, new DateTimeImmutable('2026-11-30')));
        $this->assertTrue($bobJson !== false && !str_contains($bobJson, 'alice@example.com'), 'Must not expose other users emails');
        $this->assertTrue(!str_contains((string) $bobJson, 'password_hash'), 'Must not expose password_hash');
    }

    private function testLeavingGroupRemovesItFromDashboardStats(PDO $pdo): void
    {
        $s = $this->seedTwoGroups($pdo);
        [$gs, , , , $ds] = $this->makeServices($pdo);

        // Charlie leaves Apartment 4B
        $gs->leave($s['g1'], $s['charlie']);

        $charlieDash = $ds->summary($s['charlie'], 6, new DateTimeImmutable('2026-11-30'));
        $this->assertSame(0, $charlieDash['stats']['total_groups'], 'Inactive group no longer counted');
        $this->assertSame([], $charlieDash['recent_expenses'], 'Left group expenses no longer shown');
        $this->assertSame([], $charlieDash['group_chart'], 'Left group removed from group chart');
    }

    private function testMonthlyAndGroupChartsAcrossMultipleMonths(PDO $pdo): void
    {
        $alice = $this->createUser($pdo, 'Alice', 'alice@example.com');
        $bob = $this->createUser($pdo, 'Bob', 'bob@example.com');
        [$gs, $es, , , $ds] = $this->makeServices($pdo);

        $gid = (int) $gs->create($alice, ['name' => 'House', 'currency_code' => 'USD', 'start_date' => '2026-09-01'])['group_id'];
        $gs->addMember($gid, $alice, 'bob@example.com', '2026-09-01');

        // Sep 2026 expense: $100 paid by Alice -> Alice share $50, paid $100
        $es->create($gid, $alice, [
            'description' => 'Sep bill', 'amount' => '100.00', 'expense_date' => '2026-09-15',
            'paid_by' => (string) $alice, 'participants' => [(string) $alice, (string) $bob],
        ]);
        // Nov 2026 expense: $40 paid by Bob -> Alice share $20, paid $0
        $es->create($gid, $alice, [
            'description' => 'Nov bill', 'amount' => '40.00', 'expense_date' => '2026-11-10',
            'paid_by' => (string) $bob, 'participants' => [(string) $alice, (string) $bob],
        ]);

        $dash6 = $ds->summary($alice, 6, new DateTimeImmutable('2026-11-30'));
        $this->assertSame(6, count($dash6['monthly_chart']), '6 months returned');

        $byMonth = [];
        foreach ($dash6['monthly_chart'] as $row) {
            $byMonth[$row['month']] = $row;
        }
        $this->assertSame(5000, $byMonth['2026-09']['share_cents'], 'Sep share $50.00');
        $this->assertSame(10000, $byMonth['2026-09']['paid_cents'], 'Sep paid $100.00');
        $this->assertSame(0, $byMonth['2026-10']['share_cents'], 'Oct empty month is 0');
        $this->assertSame(2000, $byMonth['2026-11']['share_cents'], 'Nov share $20.00');
        $this->assertSame(0, $byMonth['2026-11']['paid_cents'], 'Nov paid $0.00');

        $dash12 = $ds->summary($alice, 12, new DateTimeImmutable('2026-11-30'));
        $this->assertSame(12, count($dash12['monthly_chart']), '12 months returned when requested');
    }

    private function testPendingSettlementsDoNotReduceDashboardDebtsAndRecentLimitIsFive(PDO $pdo): void
    {
        $s = $this->seedTwoGroups($pdo);
        [, , , , $ds] = $this->makeServices($pdo);

        // Insert a pending settlement: Bob -> Alice $6.03 (must NOT reduce Bob's $75.54 debt)
        (new Settlement($pdo))->create(
            $s['g1'],
            $s['bob'],
            $s['alice'],
            '6.03',
            '2026-11-29',
            $s['bob'],
            Settlement::STATUS_PENDING
        );

        $dash = $ds->summary($s['bob'], 6, new DateTimeImmutable('2026-11-30'));
        $this->assertSame(7554, $dash['stats']['you_owe_cents'], 'Pending settlement does not reduce you_owe');
        $this->assertSame(5, count($dash['recent_expenses']), 'Recent expenses capped at 5 (of 7 total)');
        $this->assertSame(3, count($dash['recent_settlements']), 'Recent settlements includes all 3 in active groups');
    }
}

exit((new DashboardTestRunner())->run());
