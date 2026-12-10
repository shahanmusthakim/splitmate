<?php

declare(strict_types=1);

/**
 * Automated tests for Group Balance Pool, Admin-Only Deposits, and Optional Individual Payer.
 *
 * Run: php tests/GroupPoolDepositTest.php
 */

define('SPLITMATE_TESTING', true);
define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/app/Core/Autoloader.php';
App\Core\Autoloader::register(BASE_PATH . '/app');

use App\Core\Database;
use App\Core\HttpException;
use App\Models\Expense;
use App\Models\ExpenseSplit;
use App\Models\Group;
use App\Models\GroupDeposit;
use App\Models\GroupMember;
use App\Models\Settlement;
use App\Models\User;
use App\Services\BalanceService;
use App\Services\DashboardService;
use App\Services\DepositService;
use App\Services\ExpenseService;
use App\Services\ExportService;
use App\Services\GroupService;
use App\Services\SplitService;

if (!isset($_SESSION)) {
    $_SESSION = [];
}

final class GroupPoolDepositTestRunner
{
    private int $passed = 0;
    private int $failed = 0;

    public function run(): int
    {
        $tests = [
            'testOnlyAdminCanCreateOrDeleteDeposits',
            'testPoolExpenseOverdraftIsRejected',
            'testDepositsPoolExpensesAndUnifiedMemberNetConservation',
            'testEditAndSwitchBetweenPoolAndOptionalIndividualPayer',
            'testDeleteDepositBlocksIfPoolAlreadySpentAndAllowsSafeDelete',
            'testDashboardExportAndFilterWithDepositsAndPoolExpenses',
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

        $pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, full_name VARCHAR(100) NOT NULL, email VARCHAR(255) NOT NULL UNIQUE, password_hash VARCHAR(255) NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)');
        $pdo->exec('CREATE TABLE `groups` (id INTEGER PRIMARY KEY AUTOINCREMENT, name VARCHAR(100) NOT NULL, description VARCHAR(500) NULL, created_by INTEGER NOT NULL, currency_code CHAR(3) NOT NULL DEFAULT "USD", group_type TEXT NOT NULL DEFAULT "one_time", start_date DATE NOT NULL DEFAULT "2026-01-01", end_date DATE NULL, status TEXT NOT NULL DEFAULT "active", closed_at DATETIME NULL, closed_by INTEGER NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT, FOREIGN KEY (closed_by) REFERENCES users(id) ON DELETE RESTRICT)');
        $pdo->exec('CREATE TABLE group_members (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER NOT NULL, user_id INTEGER NOT NULL, role TEXT NOT NULL DEFAULT "member", status TEXT NOT NULL DEFAULT "active", joined_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE (group_id, user_id), FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE, FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT)');
        $pdo->exec('CREATE TABLE financial_periods (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER NOT NULL, period_key CHAR(7) NOT NULL, label VARCHAR(100) NOT NULL, start_date DATE NOT NULL, end_date DATE NOT NULL, status TEXT NOT NULL DEFAULT "open", published_at DATETIME NULL, published_by INTEGER NULL, closed_at DATETIME NULL, closed_by INTEGER NULL, created_by INTEGER NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE (group_id, period_key), FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE)');
        $pdo->exec('CREATE TABLE expenses (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER NOT NULL, paid_by INTEGER NULL, financial_period_id INTEGER NULL, category VARCHAR(50) NOT NULL DEFAULT "other", description VARCHAR(255) NOT NULL, amount DECIMAL(10,2) NOT NULL CHECK (amount > 0), expense_date DATE NOT NULL, status TEXT NOT NULL DEFAULT "active", created_by INTEGER NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_by INTEGER NULL, updated_at DATETIME NULL, reversed_by INTEGER NULL, reversed_at DATETIME NULL, reversal_reason VARCHAR(255) NULL, FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE, FOREIGN KEY (paid_by) REFERENCES users(id) ON DELETE RESTRICT, FOREIGN KEY (financial_period_id) REFERENCES financial_periods(id) ON DELETE SET NULL, FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT)');
        $pdo->exec('CREATE TABLE expense_splits (id INTEGER PRIMARY KEY AUTOINCREMENT, expense_id INTEGER NOT NULL, user_id INTEGER NOT NULL, amount DECIMAL(10,2) NOT NULL CHECK (amount > 0), UNIQUE (expense_id, user_id), FOREIGN KEY (expense_id) REFERENCES expenses(id) ON DELETE CASCADE, FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT)');
        $pdo->exec('CREATE TABLE settlements (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER NOT NULL, paid_by INTEGER NOT NULL, paid_to INTEGER NOT NULL, amount DECIMAL(10,2) NOT NULL CHECK (amount > 0), settlement_date DATE NOT NULL, created_by INTEGER NOT NULL, status TEXT NOT NULL DEFAULT "confirmed", created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, CHECK (paid_by != paid_to), FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE)');
        $pdo->exec('CREATE TABLE group_deposits (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER NOT NULL, user_id INTEGER NOT NULL, financial_period_id INTEGER NULL, amount DECIMAL(10,2) NOT NULL CHECK (amount > 0), payment_method VARCHAR(50) NULL, note VARCHAR(255) NULL, deposit_date DATE NOT NULL, status TEXT NOT NULL DEFAULT "active", created_by INTEGER NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_by INTEGER NULL, updated_at DATETIME NULL, reversed_by INTEGER NULL, reversed_at DATETIME NULL, reversal_reason VARCHAR(255) NULL, FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE, FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT, FOREIGN KEY (financial_period_id) REFERENCES financial_periods(id) ON DELETE SET NULL, FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT)');
        $pdo->exec('CREATE TABLE individual_expenses (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER NOT NULL, user_id INTEGER NOT NULL, financial_period_id INTEGER NULL, expense_type TEXT NOT NULL DEFAULT "extra_bill", description VARCHAR(255) NOT NULL, amount DECIMAL(10,2) NOT NULL CHECK (amount > 0), expense_date DATE NOT NULL, status TEXT NOT NULL DEFAULT "active", created_by INTEGER NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_by INTEGER NULL, updated_at DATETIME NULL, reversed_by INTEGER NULL, reversed_at DATETIME NULL, reversal_reason VARCHAR(255) NULL, FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE, FOREIGN KEY (user_id) REFERENCES users(id), FOREIGN KEY (financial_period_id) REFERENCES financial_periods(id) ON DELETE SET NULL)');
        $pdo->exec('CREATE TABLE membership_history (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER NOT NULL, user_id INTEGER NOT NULL, role TEXT NOT NULL DEFAULT "member", effective_from DATE NOT NULL, effective_to DATE NULL, added_by INTEGER NULL, removed_by INTEGER NULL, note VARCHAR(255) NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE)');
        $pdo->exec('CREATE TABLE audit_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER NOT NULL, actor_user_id INTEGER NOT NULL, entity_type VARCHAR(40) NOT NULL, entity_id INTEGER NOT NULL, action VARCHAR(40) NOT NULL, target_user_id INTEGER NULL, before_state TEXT NULL, after_state TEXT NULL, reason VARCHAR(255) NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE)');
        $pdo->exec('CREATE TABLE notifications (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, group_id INTEGER NOT NULL, notification_type VARCHAR(50) NOT NULL, title VARCHAR(140) NOT NULL, message VARCHAR(500) NOT NULL, related_entity_type VARCHAR(40) NULL, related_entity_id INTEGER NULL, is_read INTEGER NOT NULL DEFAULT 0, read_at DATETIME NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE, FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE)');

        return $pdo;
    }

    private function seedGroup(PDO $pdo): array
    {
        $users = new User($pdo);
        $alice = $users->create('Alice Admin', 'alice@example.com', password_hash('Secret123', PASSWORD_DEFAULT));
        $bob = $users->create('Bob Member', 'bob@example.com', password_hash('Secret123', PASSWORD_DEFAULT));
        $eve = $users->create('Eve Outsider', 'eve@example.com', password_hash('Secret123', PASSWORD_DEFAULT));

        $gs = new GroupService(new Group($pdo), new GroupMember($pdo), $users);
        $gid = (int) $gs->create($alice, ['name' => 'Flat 4B', 'currency_code' => 'USD', 'start_date' => '2026-12-01'])['group_id'];
        $gs->addMember($gid, $alice, 'bob@example.com', '2026-12-01');

        $ds = new DepositService(new GroupDeposit($pdo), new Group($pdo), new GroupMember($pdo), $gs);
        $es = new ExpenseService(
            new Expense($pdo),
            new ExpenseSplit($pdo),
            new GroupMember($pdo),
            $gs,
            new SplitService(),
            new GroupDeposit($pdo),
            new Group($pdo)
        );
        $bs = new BalanceService($pdo, $gs, new GroupMember($pdo));

        return [$alice, $bob, $eve, $gid, $ds, $es, $bs, $gs];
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

    private function testOnlyAdminCanCreateOrDeleteDeposits(PDO $pdo): void
    {
        [$alice, $bob, $eve, $gid, $ds] = $this->seedGroup($pdo);

        // Non-admin member cannot add deposit
        $this->assertThrowsStatus(403, fn () => $ds->create($gid, $bob, [
            'user_id'      => (string) $bob,
            'amount'       => '50.00',
            'deposit_date' => '2026-12-10',
        ]), 'Regular member cannot create deposit');

        // Outsider cannot add deposit
        $this->assertThrowsStatus(403, fn () => $ds->create($gid, $eve, [
            'user_id'      => (string) $alice,
            'amount'       => '50.00',
            'deposit_date' => '2026-12-10',
        ]), 'Outsider cannot create deposit');

        // Admin can add deposit for active member
        $created = $ds->create($gid, $alice, [
            'user_id'      => (string) $bob,
            'amount'       => '100.00',
            'deposit_date' => '2026-12-10',
            'note'         => 'December fund',
        ]);
        $this->assertTrue($created['success'], 'Admin can record deposit');
        $this->assertSame(10000, $created['pool_balance_cents'], 'Group balance becomes $100.00');

        // Regular member cannot delete admin-recorded deposit
        $this->assertThrowsStatus(403, fn () => $ds->delete($gid, (int) $created['deposit_id'], $bob), 'Regular member cannot delete deposit');

        // Regular member CAN view pool summary & deposits
        $listed = $ds->forGroup($gid, $bob);
        $this->assertSame(1, count($listed['items']), 'Member sees deposit history');
        $this->assertSame(10000, $listed['summary']['available_cents'], 'Member sees $100.00 available');
    }

    private function testPoolExpenseOverdraftIsRejected(PDO $pdo): void
    {
        [$alice, $bob, , $gid, $ds, $es] = $this->seedGroup($pdo);

        // Regular member Bob cannot create group expense
        $this->assertThrowsStatus(403, fn () => $es->create($gid, $bob, [
            'description'  => 'Groceries',
            'amount'       => '25.00',
            'expense_date' => '2026-12-10',
            'paid_by'      => '',
            'participants' => [(string) $alice, (string) $bob],
        ]), 'Regular member cannot create pool expense');

        // Empty pool rejects group-paid expense (paid_by = '')
        $emptyFail = $es->create($gid, $alice, [
            'description'  => 'Groceries',
            'amount'       => '25.00',
            'expense_date' => '2026-12-10',
            'paid_by'      => '',
            'participants' => [(string) $alice, (string) $bob],
        ]);
        $this->assertTrue(!$emptyFail['success'] && isset($emptyFail['errors']['amount']), 'Pool expense rejected when pool balance is $0.00');

        // Admin deposits $40.00; $40.01 pool expense rejected, $40.00 allowed
        $ds->create($gid, $alice, ['user_id' => (string) $alice, 'amount' => '40.00', 'deposit_date' => '2026-12-10']);

        $overFail = $es->create($gid, $alice, [
            'description'  => 'Over limit',
            'amount'       => '40.01',
            'expense_date' => '2026-12-10',
            'paid_by'      => 'group',
            'participants' => [(string) $alice, (string) $bob],
        ]);
        $this->assertTrue(!$overFail['success'] && isset($overFail['errors']['amount']), 'Pool expense exceeding available $40.00 rejected');

        $ok = $es->create($gid, $alice, [
            'description'  => 'Internet bill',
            'amount'       => '40.00',
            'expense_date' => '2026-12-10',
            'paid_by'      => '',
            'participants' => [(string) $alice, (string) $bob],
        ]);
        $this->assertTrue($ok['success'], 'Exact pool balance expense succeeds');
        $this->assertSame(0, $ds->forGroup($gid, $alice)['summary']['available_cents'], 'Pool balance is now $0.00');
    }

    private function testDepositsPoolExpensesAndUnifiedMemberNetConservation(PDO $pdo): void
    {
        [$alice, $bob, , $gid, $ds, $es, $bs] = $this->seedGroup($pdo);

        // Alice deposits $100, Bob deposits $50 => Pool = $150
        $ds->create($gid, $alice, ['user_id' => (string) $alice, 'amount' => '100.00', 'deposit_date' => '2026-12-01']);
        $ds->create($gid, $alice, ['user_id' => (string) $bob, 'amount' => '50.00', 'deposit_date' => '2026-12-02']);

        // Shared $80 paid from Group Balance ($40 each) => Remaining Pool = $70
        $es->create($gid, $alice, [
            'description'  => 'Groceries',
            'amount'       => '80.00',
            'expense_date' => '2026-12-03',
            'paid_by'      => '',
            'participants' => [(string) $alice, (string) $bob],
        ]);

        // Optional individual payer expense recorded by admin Alice: Bob pays $30 out of pocket ($15 each) => Pool stays $70
        $es->create($gid, $alice, [
            'description'  => 'Taxi',
            'amount'       => '30.00',
            'expense_date' => '2026-12-04',
            'paid_by'      => (string) $bob,
            'participants' => [(string) $alice, (string) $bob],
        ]);

        $summary = $bs->groupSummary($gid, $alice);
        $this->assertSame(7000, $summary['group_balance_cents'], 'Group balance = $150 - $80 = $70');
        $this->assertSame(7000, $summary['net_sum_cents'], 'Member nets sum strictly to remaining Group Balance');

        $byId = [];
        foreach ($summary['members'] as $m) {
            $byId[$m['user_id']] = $m;
        }
        // Alice: deposited 10000 + paid 0 - shares (4000+1500=5500) = +4500 ($45.00)
        // Bob: deposited 5000 + paid 3000 - shares (4000+1500=5500) = +2500 ($25.00); +4500 + 2500 = +7000!
        $this->assertSame(4500, $byId[$alice]['net_cents'], 'Alice unified net = +$45.00');
        $this->assertSame(2500, $byId[$bob]['net_cents'], 'Bob unified net = +$25.00');
        $this->assertSame(6000, $byId[$alice]['pool_balance_cents'], 'Alice pool contribution balance = $100 - $40 = $60');
        $this->assertSame(1000, $byId[$bob]['pool_balance_cents'], 'Bob pool contribution balance = $50 - $40 = $10');

        // Pairwise debt only reflects optional direct expense: Alice owes Bob $15.00
        $this->assertSame(1, count($summary['pairwise_debts']), 'One direct pairwise debt from optional individual expense');
        $this->assertSame(1500, $summary['pairwise_debts'][0]['amount_cents'], 'Alice owes Bob $15.00 from Taxi');
    }

    private function testEditAndSwitchBetweenPoolAndOptionalIndividualPayer(PDO $pdo): void
    {
        [$alice, $bob, , $gid, $ds, $es] = $this->seedGroup($pdo);

        $ds->create($gid, $alice, ['user_id' => (string) $alice, 'amount' => '100.00', 'deposit_date' => '2026-12-01']);

        $created = $es->create($gid, $alice, [
            'description'  => 'Water bill',
            'amount'       => '60.00',
            'expense_date' => '2026-12-02',
            'paid_by'      => '',
            'participants' => [(string) $alice, (string) $bob],
        ]);
        $expId = (int) $created['expense_id'];
        $this->assertSame(4000, $ds->forGroup($gid, $alice)['summary']['available_cents'], 'Available $40.00 after $60 expense');

        // Editing the existing $60 pool expense up to $90 is within the $100 pool budget
        $upOk = $es->update($gid, $expId, $alice, [
            'description'  => 'Water bill updated',
            'amount'       => '90.00',
            'expense_date' => '2026-12-02',
            'paid_by'      => '',
            'participants' => [(string) $alice, (string) $bob],
        ]);
        $this->assertTrue($upOk['success'], 'Updating existing pool expense to $90.00 fits inside $100.00 pool');
        $this->assertSame(1000, $ds->forGroup($gid, $alice)['summary']['available_cents'], 'Available $10.00 after updating to $90');

        // Switching the expense to optional individual payer Bob frees pool back to $100.00
        $switchOk = $es->update($gid, $expId, $alice, [
            'description'  => 'Water bill updated',
            'amount'       => '150.00',
            'expense_date' => '2026-12-02',
            'paid_by'      => (string) $bob,
            'participants' => [(string) $alice, (string) $bob],
        ]);
        $this->assertTrue($switchOk['success'], 'Optional individual payer allows $150 expense independent of pool');
        $this->assertSame(10000, $ds->forGroup($gid, $alice)['summary']['available_cents'], 'Pool restores to $100.00');
    }

    private function testDeleteDepositBlocksIfPoolAlreadySpentAndAllowsSafeDelete(PDO $pdo): void
    {
        [$alice, $bob, , $gid, $ds, $es] = $this->seedGroup($pdo);

        $dep1 = $ds->create($gid, $alice, ['user_id' => (string) $alice, 'amount' => '100.00', 'deposit_date' => '2026-12-01']);
        $dep2 = $ds->create($gid, $alice, ['user_id' => (string) $bob, 'amount' => '50.00', 'deposit_date' => '2026-12-02']);

        $es->create($gid, $alice, [
            'description'  => 'Supplies',
            'amount'       => '70.00',
            'expense_date' => '2026-12-03',
            'paid_by'      => '',
            'participants' => [(string) $alice, (string) $bob],
        ]);

        // Pool remaining is $80.00: cannot delete $100 deposit (-$20)
        $fail = $ds->delete($gid, (int) $dep1['deposit_id'], $alice);
        $this->assertTrue(!$fail['success'], 'Deleting $100 deposit blocked because $20 was already spent');

        // Can safely delete $50 deposit ($80 - $50 = $30 remaining >= $0)
        $ok = $ds->delete($gid, (int) $dep2['deposit_id'], $alice);
        $this->assertTrue($ok['success'], 'Deleting unused $50 deposit succeeds');
        $this->assertSame(3000, $ds->forGroup($gid, $alice)['summary']['available_cents'], 'Pool balance reduced to $30.00');
    }

    private function testDashboardExportAndFilterWithDepositsAndPoolExpenses(PDO $pdo): void
    {
        [$alice, $bob, , $gid, $ds, $es] = $this->seedGroup($pdo);
        $today = date('Y-m-d');

        // Only Alice deposits $100; pool pays $60 split equally ($30 each)
        $ds->create($gid, $alice, [
            'user_id'      => (string) $alice,
            'amount'       => '100.00',
            'deposit_date' => $today,
            'note'         => '=SUM(A1:A2)',
        ]);
        $es->create($gid, $alice, [
            'description'  => 'Shared Wifi',
            'amount'       => '60.00',
            'expense_date' => $today,
            'paid_by'      => '',
            'participants' => [(string) $alice, (string) $bob],
        ]);

        // Filter 'group' returns pool expense labeled 'Group Balance'
        $filtered = $es->listForGroup($gid, $bob, ['paid_by' => 'group']);
        $this->assertSame(1, $filtered['total'], 'Filter paid_by=group returns 1 pool expense');
        $this->assertTrue($filtered['items'][0]['is_pool_expense'], 'Expense marked as pool expense');
        $this->assertSame('Group Balance', $filtered['items'][0]['paid_by_name'], 'Paid by label is Group Balance');

        // Dashboard reflects Alice's $100 deposit in You Paid and Bob's $30 pool shortfall in You Owe
        $dashSvc = new DashboardService($pdo);
        $aliceDash = $dashSvc->summary($alice);
        $this->assertSame(10000, $aliceDash['stats']['total_paid_cents'], 'Alice dashboard You paid includes $100 deposit');
        $this->assertTrue($aliceDash['recent_expenses'][0]['is_pool_expense'], 'Recent expense flagged as pool expense');

        $bobDash = $dashSvc->summary($bob);
        $this->assertSame(3000, $bobDash['stats']['you_owe_cents'], 'Bob dashboard You owe shows $30 pool shortfall');

        // CSV Export includes Deposit & Expense with formula neutralization & 'Group Balance'
        $exportSvc = new ExportService(null, new Expense($pdo), new ExpenseSplit($pdo), new Settlement($pdo), new GroupDeposit($pdo));
        $csvData = $exportSvc->buildGroupCsv($gid, $alice, '2026-12-10');
        $this->assertSame(2, $csvData['row_count'], 'Export contains 1 Deposit + 1 Expense');
        $this->assertTrue(str_contains($csvData['content'], "'=SUM(A1:A2)"), 'Deposit note formula neutralized in CSV');
        $this->assertTrue(str_contains($csvData['content'], 'Group Balance'), 'Pool expenses/deposits show Group Balance in CSV');
    }
}

exit((new GroupPoolDepositTestRunner())->run());
