<?php

declare(strict_types=1);

/**
 * Automated tests for Major Upgrade Phase 4:
 *  - Strict Admin-only financial backend enforcement (Deposits, Group Expenses,
 *    Individual Expenses, Settlements) blocking regular members with HTTP 403
 *  - Closed Group & Closed Period write blocking (HTTP 409)
 *  - Deposit edit & soft-reversal with pool solvency checks, audit logs & alerts
 *  - Group expense category, edit & soft-reversal with BalanceService sync
 *  - Individual expenses (fines, penalties, extra bills) privacy & pool isolation
 *  - Late Joining Member Rule enforced automatically on expense participant splitting
 *
 * Run: php tests/FinancialSecurityAndOperationsTest.php
 */

define('SPLITMATE_TESTING', true);
define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/app/Core/Autoloader.php';
App\Core\Autoloader::register(BASE_PATH . '/app');

use App\Core\Database;
use App\Core\HttpException;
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
use App\Services\BalanceService;
use App\Services\DepositService;
use App\Services\ExpenseService;
use App\Services\FinancialPeriodService;
use App\Services\GroupService;
use App\Services\IndividualExpenseService;
use App\Services\NotificationService;
use App\Services\SettlementService;
use App\Services\SplitService;

final class FinancialSecurityAndOperationsTestRunner
{
    private int $passed = 0;
    private int $failed = 0;

    public function run(): int
    {
        $tests = [
            'testMemberBlockedFromAllFinancialWriteEndpoints',
            'testClosedGroupAndClosedPeriodBlockFinancialMutations',
            'testDepositEditAndSoftReversalWithPoolProtectionAuditAndNotification',
            'testGroupExpenseCategoryUpdateAndSoftReversalPreserveAuditAndBalance',
            'testIndividualExpenseIsolationPrivacyEditReversalAndNotifications',
            'testLateJoinerCannotBeChargedForPriorGroupExpenses',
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

    private function seedServices(PDO $pdo): array
    {
        $users = new User($pdo);
        $alice = $users->create('Alice Admin', 'alice@example.com', password_hash('Secret123', PASSWORD_DEFAULT));
        $bob = $users->create('Bob Member', 'bob@example.com', password_hash('Secret123', PASSWORD_DEFAULT));
        $carol = $users->create('Carol Late', 'carol@example.com', password_hash('Secret123', PASSWORD_DEFAULT));

        $groups = new Group($pdo);
        $members = new GroupMember($pdo);
        $gs = new GroupService($groups, $members, $users);
        $gid = (int) $gs->create($alice, ['name' => 'Flat 5A', 'group_type' => 'monthly', 'start_date' => '2026-01-01'])['group_id'];
        $gs->addMember($gid, $alice, 'bob@example.com', '2026-01-01');
        $gs->addMember($gid, $alice, 'carol@example.com', '2026-01-15');

        $fps = new FinancialPeriodService(null, $groups, $gs, null, null, null, null, null, $pdo);
        $audit = new AuditService(new AuditLog($pdo), $gs);
        $notif = new NotificationService(new Notification($pdo), $members);
        $ds = new DepositService(new GroupDeposit($pdo), $groups, $members, $gs, $fps, $audit, $notif);
        $es = new ExpenseService(new Expense($pdo), new ExpenseSplit($pdo), $members, $gs, new SplitService(), new GroupDeposit($pdo), $groups, $fps, $audit, $notif);
        $ies = new IndividualExpenseService(new IndividualExpense($pdo), $groups, $members, $gs, $fps, $audit, $notif);
        $bs = new BalanceService($pdo, $gs, $members);
        $ss = new SettlementService(new Settlement($pdo), $groups, $members, $gs, $bs, $audit);

        return [$alice, $bob, $carol, $gid, $gs, $fps, $ds, $es, $ies, $ss, $bs, $audit, $notif];
    }

    private function testMemberBlockedFromAllFinancialWriteEndpoints(PDO $pdo): void
    {
        [$alice, $bob, , $gid, , , $ds, $es, $ies, $ss] = $this->seedServices($pdo);

        $depId = (int) $ds->create($gid, $alice, ['user_id' => (string) $bob, 'amount' => '100.00', 'deposit_date' => '2026-01-05'])['deposit_id'];
        $expId = (int) $es->create($gid, $alice, ['description' => 'Food', 'category' => 'food', 'amount' => '50.00', 'expense_date' => '2026-01-10', 'paid_by' => '', 'participants' => [(string) $alice, (string) $bob]])['expense_id'];
        $indId = (int) $ies->create($gid, $alice, ['user_id' => (string) $bob, 'expense_type' => 'fine', 'description' => 'Late fee', 'amount' => '10.00', 'expense_date' => '2026-01-10'])['individual_expense_id'];

        $this->assertThrowsStatus(403, fn () => $ds->create($gid, $bob, ['user_id' => (string) $bob, 'amount' => '20.00', 'deposit_date' => '2026-01-16']), 'Member blocked: create deposit');
        $this->assertThrowsStatus(403, fn () => $ds->update($gid, $depId, $bob, ['user_id' => (string) $bob, 'amount' => '200.00', 'deposit_date' => '2026-01-05']), 'Member blocked: edit deposit');
        $this->assertThrowsStatus(403, fn () => $ds->reverse($gid, $depId, $bob, 'Hack'), 'Member blocked: reverse deposit');

        $this->assertThrowsStatus(403, fn () => $es->create($gid, $bob, ['description' => 'Tea', 'amount' => '10.00', 'expense_date' => '2026-01-16', 'paid_by' => '', 'participants' => [(string) $alice, (string) $bob]]), 'Member blocked: create expense');
        $this->assertThrowsStatus(403, fn () => $es->update($gid, $expId, $bob, ['description' => 'Edit', 'amount' => '10.00', 'expense_date' => '2026-01-10', 'paid_by' => '', 'participants' => [(string) $alice, (string) $bob]]), 'Member blocked: edit expense');
        $this->assertThrowsStatus(403, fn () => $es->reverse($gid, $expId, $bob), 'Member blocked: reverse expense');

        $this->assertThrowsStatus(403, fn () => $ies->create($gid, $bob, ['user_id' => (string) $alice, 'expense_type' => 'fine', 'description' => 'Uno reverse', 'amount' => '5.00', 'expense_date' => '2026-01-16']), 'Member blocked: create individual expense');
        $this->assertThrowsStatus(403, fn () => $ies->update($gid, $indId, $bob, ['user_id' => (string) $bob, 'expense_type' => 'fine', 'description' => 'Cleared', 'amount' => '1.00', 'expense_date' => '2026-01-10']), 'Member blocked: edit individual expense');
        $this->assertThrowsStatus(403, fn () => $ies->reverse($gid, $indId, $bob), 'Member blocked: reverse individual expense');

        $this->assertThrowsStatus(403, fn () => $ss->record($gid, $bob, ['paid_to' => (string) $alice, 'amount' => '5.00', 'settlement_date' => '2026-01-16']), 'Member blocked: perform settlement');
    }

    private function testClosedGroupAndClosedPeriodBlockFinancialMutations(PDO $pdo): void
    {
        [$alice, $bob, , $gid, $gs, $fps, $ds, $es, $ies, $ss] = $this->seedServices($pdo);

        // Close group -> all financial writes return 409
        $gs->closeGroup($gid, $alice, 'End of term');
        $this->assertSame(409, $ds->create($gid, $alice, ['user_id' => (string) $bob, 'amount' => '50.00', 'deposit_date' => '2026-01-05'])['status'], 'Closed group blocks deposit');
        $this->assertSame(409, $es->create($gid, $alice, ['description' => 'Tea', 'amount' => '10.00', 'expense_date' => '2026-01-05', 'paid_by' => (string) $alice, 'participants' => [(string) $alice]])['status'], 'Closed group blocks expense');
        $this->assertSame(409, $ies->create($gid, $alice, ['user_id' => (string) $bob, 'expense_type' => 'fine', 'description' => 'Fine', 'amount' => '5.00', 'expense_date' => '2026-01-05'])['status'], 'Closed group blocks individual expense');
        $this->assertSame(409, $ss->record($gid, $alice, ['paid_by' => (string) $bob, 'paid_to' => (string) $alice, 'amount' => '5.00', 'settlement_date' => '2026-01-05'])['status'], 'Closed group blocks settlement');

        // Reopen group, close January 2026 period -> January writes throw 409 while February succeeds
        $gs->reopenGroup($gid, $alice);
        $jan = $fps->resolveOpenPeriodForDate($gid, '2026-01-05', $alice);
        $fps->closePeriod($gid, $alice, (int) $jan['id']);

        $this->assertThrowsStatus(409, fn () => $ds->create($gid, $alice, ['user_id' => (string) $bob, 'amount' => '50.00', 'deposit_date' => '2026-01-20']), 'Closed period blocks deposit');
        $febOk = $ds->create($gid, $alice, ['user_id' => (string) $bob, 'amount' => '50.00', 'deposit_date' => '2026-02-01']);
        $this->assertTrue($febOk['success'], 'Open February period accepts deposits while January is closed');
    }

    private function testDepositEditAndSoftReversalWithPoolProtectionAuditAndNotification(PDO $pdo): void
    {
        [$alice, $bob, , $gid, , , $ds, $es, , , , $audit, $notif] = $this->seedServices($pdo);

        $dep1 = (int) $ds->create($gid, $alice, [
            'user_id' => (string) $bob, 'amount' => '100.00', 'deposit_date' => '2026-01-02', 'payment_method' => 'bKash', 'note' => 'Jan deposit',
        ])['deposit_id'];

        $es->create($gid, $alice, [
            'description' => 'Groceries', 'category' => 'food', 'amount' => '70.00',
            'expense_date' => '2026-01-03', 'paid_by' => '', 'participants' => [(string) $alice, (string) $bob],
        ]);

        // Reducing $100 deposit to $60 would leave -$10 pool deficit -> must fail!
        $overReduce = $ds->update($gid, $dep1, $alice, [
            'user_id' => (string) $bob, 'amount' => '60.00', 'deposit_date' => '2026-01-02', 'payment_method' => 'Cash',
        ]);
        $this->assertTrue(!$overReduce['success'] && isset($overReduce['errors']['amount']), 'Reducing deposit below spent amount fails');

        // Updating to $120 succeeds -> pool becomes $50 ($120 - $70)
        $updOk = $ds->update($gid, $dep1, $alice, [
            'user_id' => (string) $bob, 'amount' => '120.00', 'deposit_date' => '2026-01-02', 'payment_method' => 'Bank Transfer', 'note' => 'Topped up',
        ]);
        $this->assertTrue($updOk['success'], 'Deposit updated upward');
        $this->assertSame(5000, $updOk['pool_balance_cents'], 'Pool balance adjusted to $50.00');

        // Add unused deposit for Bob, then reverse it (preserves history row + notifies Bob + logs audit)
        $dep2 = (int) $ds->create($gid, $alice, ['user_id' => (string) $bob, 'amount' => '40.00', 'deposit_date' => '2026-01-04'])['deposit_id'];
        $revOk = $ds->reverse($gid, $dep2, $alice, 'Duplicate slip');
        $this->assertTrue($revOk['success'], 'Solvent deposit reversal succeeds');

        $storedDep2 = (new GroupDeposit($pdo))->findById($dep2);
        $this->assertSame('reversed', $storedDep2['status'], 'Reversed deposit row preserved');
        $this->assertSame('Duplicate slip', $storedDep2['reversal_reason'], 'Reversal reason recorded');
        $this->assertSame(5000, $ds->forGroup($gid, $bob)['summary']['available_cents'], 'Reversed deposit excluded from pool');

        $feed = $audit->groupFeed($gid, $alice, AuditLog::ENTITY_DEPOSIT);
        $this->assertTrue(count($feed) >= 4, 'Deposit create/update/reverse audit records exist');
        $this->assertTrue($notif->unreadCount($bob) >= 4, 'Bob received notifications for deposit create/update/reverse');
    }

    private function testGroupExpenseCategoryUpdateAndSoftReversalPreserveAuditAndBalance(PDO $pdo): void
    {
        [$alice, $bob, , $gid, , , , $es, , , $bs, $audit, $notif] = $this->seedServices($pdo);

        $expId = (int) $es->create($gid, $alice, [
            'description'  => 'Electricity Bill',
            'category'     => 'electricity',
            'amount'       => '80.00',
            'expense_date' => '2026-01-10',
            'paid_by'      => (string) $alice,
            'participants' => [(string) $alice, (string) $bob],
        ])['expense_id'];

        $this->assertSame(4000, $bs->pairwiseOwedCents($gid, $bob, $alice), 'Bob owes Alice $40');

        $es->update($gid, $expId, $alice, [
            'description'  => 'Gas & Electricity',
            'category'     => 'gas',
            'amount'       => '60.00',
            'expense_date' => '2026-01-10',
            'paid_by'      => (string) $alice,
            'participants' => [(string) $alice, (string) $bob],
        ]);
        $this->assertSame(3000, $bs->pairwiseOwedCents($gid, $bob, $alice), 'Updated amount updates balance to $30');

        $rev = $es->reverse($gid, $expId, $alice, 'Meter misread');
        $this->assertTrue($rev['success'], 'Admin reverses group expense');
        $this->assertSame(0, $bs->pairwiseOwedCents($gid, $bob, $alice), 'Reversed expense zeroed in BalanceService');

        $expRow = (new Expense($pdo))->findById($expId);
        $this->assertSame('reversed', $expRow['status'], 'Expense record preserved with reversed status');
        $this->assertSame(3, count($audit->groupFeed($gid, $alice, AuditLog::ENTITY_GROUP_EXPENSE)), 'Create, update, reverse audited');
        $this->assertTrue($notif->unreadCount($bob) >= 3, 'Bob notified for group expense create/update/reverse');
    }

    private function testIndividualExpenseIsolationPrivacyEditReversalAndNotifications(PDO $pdo): void
    {
        [$alice, $bob, $carol, $gid, , , $ds, , $ies, , $bs, , $notif] = $this->seedServices($pdo);

        $ds->create($gid, $alice, ['user_id' => (string) $bob, 'amount' => '100.00', 'deposit_date' => '2026-01-05']);

        $bobFine = (int) $ies->create($gid, $alice, [
            'user_id'      => (string) $bob,
            'expense_type' => 'fine',
            'description'  => 'Late rent penalty',
            'amount'       => '15.00',
            'expense_date' => '2026-01-16',
        ])['individual_expense_id'];

        $carolBill = (int) $ies->create($gid, $alice, [
            'user_id'      => (string) $carol,
            'expense_type' => 'extra_bill',
            'description'  => 'Private AC heater',
            'amount'       => '35.00',
            'expense_date' => '2026-01-17',
        ])['individual_expense_id'];

        // Shared pool balance ($100) and zero-sum balance remain completely untouched by individual bills
        $this->assertSame(10000, $ds->forGroup($gid, $alice)['summary']['available_cents'], 'Shared Group Balance unaffected by individual bills');
        $this->assertSame(10000, $bs->groupSummary($gid, $alice)['group_balance_cents'], 'BalanceService shared pool unchanged');

        // Member privacy: Bob sees only his $15 fine, NOT Carol's $35 bill; Admin Alice sees both ($50)
        $bobView = $ies->forGroup($gid, $bob);
        $this->assertSame(1, count($bobView['items']), 'Bob sees only his own individual expense');
        $this->assertSame(1500, $bobView['my_total_cents'], 'Bob individual total = $15.00');

        $adminView = $ies->forGroup($gid, $alice);
        $this->assertSame(2, count($adminView['items']), 'Admin sees all individual charges');
        $this->assertSame(5000, $adminView['total_cents'], 'Group individual charges sum = $50.00');

        // Edit & reverse individual charge notify affected member and exclude reversed charge
        $ies->update($gid, $bobFine, $alice, [
            'user_id' => (string) $bob, 'expense_type' => 'penalty', 'description' => 'Updated penalty', 'amount' => '20.00', 'expense_date' => '2026-01-16',
        ]);
        $this->assertSame(2000, $ies->forGroup($gid, $bob)['my_total_cents'], 'Updated individual total = $20.00');

        $ies->reverse($gid, $bobFine, $alice, 'Waived');
        $this->assertSame(0, $ies->forGroup($gid, $bob)['my_total_cents'], 'Reversed individual fine cleared from active total');
        $this->assertTrue($notif->unreadCount($bob) >= 4, 'Bob received alerts for deposit + individual create/update/reverse');
    }

    private function testLateJoinerCannotBeChargedForPriorGroupExpenses(PDO $pdo): void
    {
        [$alice, $bob, $carol, $gid, , , $ds, $es, $ies] = $this->seedServices($pdo);

        $ds->create($gid, $alice, ['user_id' => (string) $alice, 'amount' => '200.00', 'deposit_date' => '2026-01-01']);

        // Expense on Jan 10 BEFORE Carol joined (Carol joined 2026-01-15) -> must reject Carol in participants
        $blocked = $es->create($gid, $alice, [
            'description'  => 'Jan 10 groceries',
            'category'     => 'food',
            'amount'       => '90.00',
            'expense_date' => '2026-01-10',
            'paid_by'      => '',
            'participants' => [(string) $alice, (string) $bob, (string) $carol],
        ]);
        $this->assertTrue(!$blocked['success'] && isset($blocked['errors']['participants']), 'Late joiner Carol rejected from Jan 10 expense split');

        // Same Jan 10 expense with eligible members [Alice, Bob] succeeds cleanly
        $okPrior = $es->create($gid, $alice, [
            'description'  => 'Jan 10 groceries',
            'category'     => 'food',
            'amount'       => '50.00',
            'expense_date' => '2026-01-10',
            'paid_by'      => '',
            'participants' => [(string) $alice, (string) $bob],
        ]);
        $this->assertTrue($okPrior['success'], 'Pre-join expense succeeds for original members Alice and Bob');
        $this->assertTrue(!isset($okPrior['shares'][$carol]), 'Carol has no share in pre-join expense');

        // Expense on Jan 15 (on Carol's effective join date) CAN include Carol
        $okAfter = $es->create($gid, $alice, [
            'description'  => 'Jan 15 dinner',
            'category'     => 'food',
            'amount'       => '60.00',
            'expense_date' => '2026-01-15',
            'paid_by'      => '',
            'participants' => [(string) $alice, (string) $bob, (string) $carol],
        ]);
        $this->assertTrue($okAfter['success'], 'Expense on/after join date includes Carol cleanly');
        $this->assertSame(2000, $okAfter['shares'][$carol], 'Carol gets $20.00 equal 3-way share on Jan 15');

        // Admin can add a separate agreed partial-month individual bill for Carol
        $agreed = $ies->create($gid, $alice, [
            'user_id'      => (string) $carol,
            'expense_type' => 'extra_bill',
            'description'  => 'Agreed half-month utility fee',
            'amount'       => '25.00',
            'expense_date' => '2026-01-15',
        ]);
        $this->assertTrue($agreed['success'], 'Separate agreed individual charge allowed for late joiner');
    }
}

exit((new FinancialSecurityAndOperationsTestRunner())->run());
