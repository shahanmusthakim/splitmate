<?php

declare(strict_types=1);

/**
 * Automated tests for BalanceService calculations after removal of Settlements:
 *  - Current Group Balance = Total Deposits - Total Group Expenses
 *  - Pool balance conservation across active & historical members
 *  - Pairwise debt tracking for optional out-of-pocket expenses
 *  - Reversed expenses/deposits excluded; individual fines kept separate
 *  - Authorization & invalid group guards
 *
 * Run: php tests/BalanceCalculationTest.php
 */

define('SPLITMATE_TESTING', true);
define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/app/Core/Autoloader.php';
App\Core\Autoloader::register(BASE_PATH . '/app');

use App\Core\Database;
use App\Core\HttpException;
use App\Models\Expense;
use App\Models\ExpenseSplit;
use App\Models\FinancialPeriod;
use App\Models\Group;
use App\Models\GroupDeposit;
use App\Models\GroupMember;
use App\Models\User;
use App\Services\BalanceService;
use App\Services\DepositService;
use App\Services\ExpenseService;
use App\Services\GroupService;
use App\Services\SplitService;

final class BalanceCalculationTestRunner
{
    private int $passed = 0;
    private int $failed = 0;

    public function run(): int
    {
        $tests = [
            'testCurrentGroupBalanceAndPoolConservationFormula',
            'testOutOfPocketExpensesComputeNetAndPairwiseBalances',
            'testReversedExpensesExcludedAndInactiveMembersConserveSum',
            'testUnauthorizedAndInvalidGroupRejected',
        ];

        foreach ($tests as $test) {
            $pdo = $this->createInMemoryDb();
            Database::setConnection($pdo);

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
        $pdo->exec('CREATE TABLE `groups` (id INTEGER PRIMARY KEY AUTOINCREMENT, name VARCHAR(100) NOT NULL, description VARCHAR(500) NULL, created_by INTEGER NOT NULL, currency_code CHAR(3) NOT NULL DEFAULT "USD", group_type TEXT NOT NULL DEFAULT "monthly", start_date DATE NOT NULL DEFAULT "2026-01-01", end_date DATE NULL, status TEXT NOT NULL DEFAULT "active", closed_at DATETIME NULL, closed_by INTEGER NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (created_by) REFERENCES users(id))');
        $pdo->exec('CREATE TABLE group_members (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER NOT NULL, user_id INTEGER NOT NULL, role TEXT NOT NULL DEFAULT "member", status TEXT NOT NULL DEFAULT "active", joined_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE (group_id, user_id), FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE, FOREIGN KEY (user_id) REFERENCES users(id))');
        $pdo->exec('CREATE TABLE membership_history (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER NOT NULL, user_id INTEGER NOT NULL, role TEXT NOT NULL DEFAULT "member", effective_from DATE NOT NULL, effective_to DATE NULL, added_by INTEGER NULL, removed_by INTEGER NULL, note VARCHAR(255) NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE)');
        $pdo->exec('CREATE TABLE financial_periods (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER NOT NULL, period_key CHAR(7) NOT NULL, label VARCHAR(100) NOT NULL, start_date DATE NOT NULL, end_date DATE NOT NULL, status TEXT NOT NULL DEFAULT "open", published_at DATETIME NULL, published_by INTEGER NULL, closed_at DATETIME NULL, closed_by INTEGER NULL, created_by INTEGER NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE (group_id, period_key), FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE)');
        $pdo->exec('CREATE TABLE expenses (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER NOT NULL, paid_by INTEGER NULL, financial_period_id INTEGER NULL, category VARCHAR(50) NOT NULL DEFAULT "other", description VARCHAR(255) NOT NULL, amount DECIMAL(10,2) NOT NULL CHECK (amount > 0), expense_date DATE NOT NULL, status TEXT NOT NULL DEFAULT "active", created_by INTEGER NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_by INTEGER NULL, updated_at DATETIME NULL, reversed_by INTEGER NULL, reversed_at DATETIME NULL, reversal_reason VARCHAR(255) NULL, FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE, FOREIGN KEY (financial_period_id) REFERENCES financial_periods(id) ON DELETE SET NULL)');
        $pdo->exec('CREATE TABLE expense_splits (id INTEGER PRIMARY KEY AUTOINCREMENT, expense_id INTEGER NOT NULL, user_id INTEGER NOT NULL, amount DECIMAL(10,2) NOT NULL CHECK (amount > 0), UNIQUE (expense_id, user_id), FOREIGN KEY (expense_id) REFERENCES expenses(id) ON DELETE CASCADE)');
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

    private function assertThrowsStatus(int $expectedStatus, callable $fn, string $message): void
    {
        try {
            $fn();
        } catch (HttpException $e) {
            $this->assertSame($expectedStatus, $e->getStatus(), $message);
            return;
        }
        throw new RuntimeException($message . ' (no HttpException thrown)');
    }

    private function seedServices(PDO $pdo): array
    {
        $users = new User($pdo);
        $alice = $users->create('Alice Admin', 'alice@example.com', password_hash('Secret123', PASSWORD_DEFAULT));
        $bob = $users->create('Bob Member', 'bob@example.com', password_hash('Secret123', PASSWORD_DEFAULT));
        $carol = $users->create('Carol Member', 'carol@example.com', password_hash('Secret123', PASSWORD_DEFAULT));
        $eve = $users->create('Eve Outsider', 'eve@example.com', password_hash('Secret123', PASSWORD_DEFAULT));

        $groups = new Group($pdo);
        $members = new GroupMember($pdo);
        $gs = new GroupService($groups, $members, $users);
        $gid = (int) $gs->create($alice, ['name' => 'Hostel Fund', 'group_type' => 'monthly', 'start_date' => '2026-01-01'])['group_id'];
        $gs->addMember($gid, $alice, 'bob@example.com', '2026-01-01');
        $gs->addMember($gid, $alice, 'carol@example.com', '2026-01-01');

        $ds = new DepositService(new GroupDeposit($pdo), $groups, $members, $gs);
        $es = new ExpenseService(new Expense($pdo), new ExpenseSplit($pdo), $members, $gs, new SplitService(), new GroupDeposit($pdo), $groups);
        $bs = new BalanceService($pdo, $gs, $members);

        return [$alice, $bob, $carol, $eve, $gid, $gs, $ds, $es, $bs];
    }

    private function testCurrentGroupBalanceAndPoolConservationFormula(PDO $pdo): void
    {
        [$alice, $bob, $carol, , $gid, , $ds, $es, $bs] = $this->seedServices($pdo);

        $ds->create($gid, $alice, ['user_id' => (string) $alice, 'amount' => '200.00', 'deposit_date' => '2026-01-02']);
        $ds->create($gid, $alice, ['user_id' => (string) $bob, 'amount' => '100.00', 'deposit_date' => '2026-01-03']);

        // Pool expense $90 + out-of-pocket expense by Carol $30
        $es->create($gid, $alice, [
            'description' => 'Food Pool', 'category' => 'food', 'amount' => '90.00',
            'expense_date' => '2026-01-05', 'paid_by' => '', 'participants' => [(string) $alice, (string) $bob, (string) $carol],
        ]);
        $es->create($gid, $alice, [
            'description' => 'Electric Direct', 'category' => 'electricity', 'amount' => '30.00',
            'expense_date' => '2026-01-06', 'paid_by' => (string) $carol, 'participants' => [(string) $alice, (string) $bob, (string) $carol],
        ]);

        $summary = $bs->groupSummary($gid, $bob);
        $this->assertSame(30000, $summary['total_deposits_cents'], 'Total deposits = $300.00');
        $this->assertSame(12000, $summary['total_group_expenses_cents'], 'Total group expenses = $120.00');
        $this->assertSame(18000, $summary['current_group_balance_cents'], 'Current Balance = Total Deposits ($300) - Total Group Expenses ($120) = $180');
        $this->assertSame(21000, $summary['group_balance_cents'], 'Available pool balance = $300 - $90 pool = $210');
        $this->assertSame(21000, $summary['net_sum_cents'], 'Member net sum conserves pool balance ($210)');
    }

    private function testOutOfPocketExpensesComputeNetAndPairwiseBalances(PDO $pdo): void
    {
        [$alice, $bob, $carol, , $gid, , , $es, $bs] = $this->seedServices($pdo);

        $es->create($gid, $alice, [
            'description' => 'Groceries', 'amount' => '60.00', 'expense_date' => '2026-01-05',
            'paid_by' => (string) $alice, 'participants' => [(string) $alice, (string) $bob, (string) $carol],
        ]);
        $es->create($gid, $alice, [
            'description' => 'Internet', 'amount' => '30.00', 'expense_date' => '2026-01-06',
            'paid_by' => (string) $bob, 'participants' => [(string) $alice, (string) $bob, (string) $carol],
        ]);

        $bobSum = $bs->groupSummary($gid, $bob);
        // Zero deposits, no pool expenses -> net sum = 0
        $this->assertSame(0, $bobSum['net_sum_cents'], 'Pure out-of-pocket expenses conserve zero sum');
        // Alice <-> Bob: Bob owes Alice $20, Alice owes Bob $10 -> net Bob owes Alice $10
        $this->assertSame(1, count($bobSum['user_owes']), 'Bob owes Alice');
        $this->assertSame(1000, $bobSum['user_owes'][0]['amount_cents'], 'Bob net owes Alice $10');
        $this->assertSame(1000, $bobSum['owed_to_user'][0]['amount_cents'], 'Carol owes Bob $10');
    }

    private function testReversedExpensesExcludedAndInactiveMembersConserveSum(PDO $pdo): void
    {
        [$alice, $bob, , , $gid, $gs, $ds, $es, $bs] = $this->seedServices($pdo);

        $ds->create($gid, $alice, ['user_id' => (string) $bob, 'amount' => '50.00', 'deposit_date' => '2026-01-02']);
        $expId = (int) $es->create($gid, $alice, [
            'description' => 'Erroneous Bill', 'amount' => '30.00', 'expense_date' => '2026-01-04',
            'paid_by' => '', 'participants' => [(string) $alice, (string) $bob],
        ])['expense_id'];

        $gs->removeMember($gid, $alice, $bob, '2026-01-10');
        $es->reverse($gid, $expId, $alice, 'Cancelled');

        $summary = $bs->groupSummary($gid, $alice);
        $this->assertSame(5000, $summary['current_group_balance_cents'], 'Reversed expense restores balance to $50');
        $this->assertSame(5000, $summary['net_sum_cents'], 'Inactive member deposit preserved in sum');
    }

    private function testUnauthorizedAndInvalidGroupRejected(PDO $pdo): void
    {
        [$alice, , , $eve, $gid, , , , $bs] = $this->seedServices($pdo);

        $this->assertThrowsStatus(403, fn () => $bs->groupSummary($gid, $eve), 'Outsider blocked from balance summary');
        $this->assertThrowsStatus(404, fn () => $bs->groupSummary(99999, $alice), 'Missing group returns 404');
    }
}

exit((new BalanceCalculationTestRunner())->run());
