<?php

declare(strict_types=1);

/**
 * Automated tests for Phase 7 Expense Management, Equal Splitting & Transactions.
 *
 * Uses an isolated in-memory SQLite PDO instance matching database/schema.sql.
 * Run: php tests/ExpenseTest.php
 */

define('SPLITMATE_TESTING', true);
define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/app/Core/Autoloader.php';
App\Core\Autoloader::register(BASE_PATH . '/app');

use App\Core\Database;
use App\Core\HttpException;
use App\Helpers\Money;
use App\Models\Expense;
use App\Models\ExpenseSplit;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\User;
use App\Services\ExpenseService;
use App\Services\GroupService;
use App\Services\SplitService;

if (!isset($_SESSION)) {
    $_SESSION = [];
}

final class ExpenseTestRunner
{
    private int $passed = 0;
    private int $failed = 0;

    public function run(): int
    {
        $tests = [
            'testMoneyDecimalParsingAvoidsFloats',
            'testEqualSplittingAndDeterministicRounding',
            'testAmountSmallerThanOneCentPerParticipantRejected',
            'testCreateExpensePersistsDecimalSharesAtomically',
            'testInvalidPayerAndNonMemberParticipantsRejected',
            'testEditAndDeleteExpenseWithAuthorizationChecks',
            'testCrossGroupExpenseAccessReturns404',
            'testTransactionRollsBackWhenSplitInsertFails',
            'testUpdateTransactionRollsBackOnFailurePreservingOldSplits',
            'testSearchFilterAndPagination',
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

        $pdo->exec('CREATE TABLE membership_history (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER NOT NULL, user_id INTEGER NOT NULL, role TEXT NOT NULL DEFAULT "member", effective_from DATE NOT NULL, effective_to DATE NULL, added_by INTEGER NULL, removed_by INTEGER NULL, note VARCHAR(255) NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE)');
        $pdo->exec('CREATE TABLE audit_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER NOT NULL, actor_user_id INTEGER NOT NULL, entity_type VARCHAR(40) NOT NULL, entity_id INTEGER NOT NULL, action VARCHAR(40) NOT NULL, target_user_id INTEGER NULL, before_state TEXT NULL, after_state TEXT NULL, reason VARCHAR(255) NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE)');
        $pdo->exec('CREATE TABLE notifications (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, group_id INTEGER NOT NULL, notification_type VARCHAR(50) NOT NULL, title VARCHAR(140) NOT NULL, message VARCHAR(500) NOT NULL, related_entity_type VARCHAR(40) NULL, related_entity_id INTEGER NULL, is_read INTEGER NOT NULL DEFAULT 0, read_at DATETIME NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE, FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE)');

        return $pdo;
    }

    private function createUser(PDO $pdo, string $name, string $email): int
    {
        return (new User($pdo))->create($name, $email, password_hash('Secret123', PASSWORD_DEFAULT));
    }

    private function makeGroupService(PDO $pdo): GroupService
    {
        return new GroupService(new Group($pdo), new GroupMember($pdo), new User($pdo));
    }

    private function makeExpenseService(PDO $pdo): ExpenseService
    {
        $members = new GroupMember($pdo);
        $groupService = new GroupService(new Group($pdo), $members, new User($pdo));

        return new ExpenseService(
            new Expense($pdo),
            new ExpenseSplit($pdo),
            $members,
            $groupService,
            new SplitService()
        );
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

    private function testMoneyDecimalParsingAvoidsFloats(PDO $pdo): void
    {
        // Classic float-problem numbers like 19.99 and 0.03 must convert cleanly to cents.
        $this->assertSame(1999, Money::parsePositiveCents('19.99'), '19.99 parses to 1999 cents');
        $this->assertSame(3, Money::parsePositiveCents('0.03'), '0.03 parses to 3 cents');
        $this->assertSame(10000, Money::parsePositiveCents('100'), '100 parses to 10000 cents');
        $this->assertSame(99999999, Money::parsePositiveCents('999999.99'), 'Max amount allowed');

        $this->assertSame(null, Money::parsePositiveCents('0'), 'Zero rejected');
        $this->assertSame(null, Money::parsePositiveCents('0.00'), 'Zero decimal rejected');
        $this->assertSame(null, Money::parsePositiveCents('-10.00'), 'Negative rejected');
        $this->assertSame(null, Money::parsePositiveCents('10.999'), '>2 decimal places rejected');
        $this->assertSame(null, Money::parsePositiveCents('1000000.00'), 'Above $999,999.99 rejected');
        $this->assertSame('33.34', Money::toDecimal(3334), 'toDecimal formats exact two decimals');
    }

    private function testEqualSplittingAndDeterministicRounding(PDO $pdo): void
    {
        $splitter = new SplitService();

        // Even split: $67.50 / 3 = $22.50 each
        $even = $splitter->splitEqually(6750, [1, 2, 3]);
        $this->assertSame([1 => 2250, 2 => 2250, 3 => 2250], $even, 'Even 3-way split');
        $this->assertSame(6750, array_sum($even), 'Even sum exact');

        // Remainder 1: $100.00 / 3 = 3334, 3333, 3333
        $r1 = $splitter->splitEqually(10000, [1, 2, 3]);
        $this->assertSame([1 => 3334, 2 => 3333, 3 => 3333], $r1, '$100 / 3 remainder goes to first participant');
        $this->assertSame(10000, array_sum($r1), 'Sum equals 10000 cents');

        // Remainder 2: $32.75 / 3 = 1092, 1092, 1091
        $r2 = $splitter->splitEqually(3275, [1, 2, 3]);
        $this->assertSame([1 => 1092, 2 => 1092, 3 => 1091], $r2, '$32.75 / 3 remainder goes to first two');
        $this->assertSame(3275, array_sum($r2), 'Sum equals 3275 cents');

        // Remainder 1 of 4: $10.01 / 4 = 251, 250, 250, 250
        $r3 = $splitter->splitEqually(1001, [5, 6, 7, 8]);
        $this->assertSame([5 => 251, 6 => 250, 7 => 250, 8 => 250], $r3, '$10.01 / 4');
        $this->assertSame(1001, array_sum($r3), 'Sum equals 1001 cents');
    }

    private function testAmountSmallerThanOneCentPerParticipantRejected(PDO $pdo): void
    {
        $alice = $this->createUser($pdo, 'Alice', 'alice@example.com');
        $bob = $this->createUser($pdo, 'Bob', 'bob@example.com');
        $charlie = $this->createUser($pdo, 'Charlie', 'charlie@example.com');

        $gs = $this->makeGroupService($pdo);
        $gid = (int) $gs->create($alice, ['name' => 'Test Group', 'currency_code' => 'USD', 'start_date' => '2026-11-01'])['group_id'];
        $gs->addMember($gid, $alice, 'bob@example.com', '2026-11-01');
        $gs->addMember($gid, $alice, 'charlie@example.com', '2026-11-01');

        $es = $this->makeExpenseService($pdo);
        $res = $es->create($gid, $alice, [
            'description'  => 'Tiny split',
            'amount'       => '0.02',
            'expense_date' => '2026-11-30',
            'paid_by'      => (string) $alice,
            'participants' => [(string) $alice, (string) $bob, (string) $charlie],
        ]);

        $this->assertTrue(!$res['success'] && isset($res['errors']['amount']), '0.02 split 3 ways must fail validation');
    }

    private function testCreateExpensePersistsDecimalSharesAtomically(PDO $pdo): void
    {
        $alice = $this->createUser($pdo, 'Alice', 'alice@example.com');
        $bob = $this->createUser($pdo, 'Bob', 'bob@example.com');
        $charlie = $this->createUser($pdo, 'Charlie', 'charlie@example.com');

        $gs = $this->makeGroupService($pdo);
        $gid = (int) $gs->create($alice, ['name' => 'Apartment 4B', 'currency_code' => 'USD', 'start_date' => '2026-11-01'])['group_id'];
        $gs->addMember($gid, $alice, 'bob@example.com', '2026-11-01');
        $gs->addMember($gid, $alice, 'charlie@example.com', '2026-11-01');

        $es = $this->makeExpenseService($pdo);
        // Non-admin member Bob cannot add expenses
        $this->assertThrowsStatus(403, fn () => $es->create($gid, $bob, [
            'description'  => 'Unauthorized',
            'amount'       => '10.00',
            'expense_date' => '2026-11-30',
            'paid_by'      => (string) $bob,
            'participants' => [(string) $alice, (string) $bob],
        ]), 'Regular member cannot create group expense');

        // Admin Alice records an expense paid out of pocket by Charlie
        $res = $es->create($gid, $alice, [
            'description'  => 'Cleaning supplies',
            'amount'       => '32.75',
            'expense_date' => '2026-11-30',
            'paid_by'      => (string) $charlie,
            'participants' => [(string) $alice, (string) $bob, (string) $charlie],
        ]);

        $this->assertTrue($res['success'], 'Admin can record expense paid by any active member');
        $splits = (new ExpenseSplit($pdo))->forExpense((int) $res['expense_id']);
        $this->assertSame(3, count($splits), '3 splits created');

        $sumCents = 0;
        foreach ($splits as $split) {
            $sumCents += Money::fromDecimalString((string) $split['amount']);
        }
        $this->assertSame(3275, $sumCents, 'Stored splits sum exactly to 3275 cents');
    }

    private function testInvalidPayerAndNonMemberParticipantsRejected(PDO $pdo): void
    {
        $alice = $this->createUser($pdo, 'Alice', 'alice@example.com');
        $bob = $this->createUser($pdo, 'Bob', 'bob@example.com');
        $outsider = $this->createUser($pdo, 'Eve Outsider', 'eve@example.com');

        $gs = $this->makeGroupService($pdo);
        $gid = (int) $gs->create($alice, ['name' => 'Apartment 4B', 'currency_code' => 'USD', 'start_date' => '2026-11-01'])['group_id'];
        $gs->addMember($gid, $alice, 'bob@example.com', '2026-11-01');

        // Former member who left must also be rejected for new expenses.
        $charlie = $this->createUser($pdo, 'Charlie', 'charlie@example.com');
        $gs->addMember($gid, $alice, 'charlie@example.com', '2026-11-01');
        $gs->leave($gid, $charlie);

        $es = $this->makeExpenseService($pdo);

        $badPayer = $es->create($gid, $alice, [
            'description'  => 'Groceries',
            'amount'       => '30.00',
            'expense_date' => '2026-11-30',
            'paid_by'      => (string) $outsider,
            'participants' => [(string) $alice, (string) $bob],
        ]);
        $this->assertTrue(!$badPayer['success'] && isset($badPayer['errors']['paid_by']), 'Non-member payer rejected');

        $badParticipant = $es->create($gid, $alice, [
            'description'  => 'Groceries',
            'amount'       => '30.00',
            'expense_date' => '2026-11-30',
            'paid_by'      => (string) $alice,
            'participants' => [(string) $alice, (string) $outsider],
        ]);
        $this->assertTrue(!$badParticipant['success'] && isset($badParticipant['errors']['participants']), 'Non-member participant rejected');

        $inactiveParticipant = $es->create($gid, $alice, [
            'description'  => 'Groceries',
            'amount'       => '30.00',
            'expense_date' => '2026-11-30',
            'paid_by'      => (string) $alice,
            'participants' => [(string) $alice, (string) $charlie],
        ]);
        $this->assertTrue(!$inactiveParticipant['success'] && isset($inactiveParticipant['errors']['participants']), 'Inactive former member rejected');
    }

    private function testEditAndDeleteExpenseWithAuthorizationChecks(PDO $pdo): void
    {
        $alice = $this->createUser($pdo, 'Alice', 'alice@example.com'); // admin
        $bob = $this->createUser($pdo, 'Bob', 'bob@example.com');       // member
        $charlie = $this->createUser($pdo, 'Charlie', 'charlie@example.com'); // member
        $outsider = $this->createUser($pdo, 'Eve', 'eve@example.com');

        $gs = $this->makeGroupService($pdo);
        $gid = (int) $gs->create($alice, ['name' => 'Trip', 'currency_code' => 'USD', 'start_date' => '2026-11-01'])['group_id'];
        $gs->addMember($gid, $alice, 'bob@example.com', '2026-11-01');
        $gs->addMember($gid, $alice, 'charlie@example.com', '2026-11-01');

        $es = $this->makeExpenseService($pdo);

        // Outsider and regular members cannot create, edit, or reverse group expenses
        $this->assertThrowsStatus(403, fn () => $es->listForGroup($gid, $outsider), 'Outsider cannot view expenses');
        $this->assertThrowsStatus(403, fn () => $es->create($gid, $outsider, [
            'description'  => 'Hack',
            'amount'       => '10.00',
            'expense_date' => '2026-11-30',
            'paid_by'      => (string) $alice,
            'participants' => [(string) $alice],
        ]), 'Outsider cannot create expense');
        $this->assertThrowsStatus(403, fn () => $es->create($gid, $bob, [
            'description'  => 'Member expense',
            'amount'       => '10.00',
            'expense_date' => '2026-11-30',
            'paid_by'      => (string) $bob,
            'participants' => [(string) $alice, (string) $bob],
        ]), 'Regular member cannot create expense');

        // Admin Alice creates an expense
        $created = $es->create($gid, $alice, [
            'description'  => 'Dinner',
            'category'     => 'food',
            'amount'       => '90.00',
            'expense_date' => '2026-11-30',
            'paid_by'      => (string) $bob,
            'participants' => [(string) $alice, (string) $bob, (string) $charlie],
        ]);
        $expId = (int) $created['expense_id'];

        // Regular members cannot view edit page, update, or delete/reverse expenses
        $this->assertThrowsStatus(403, fn () => $es->getForEdit($gid, $expId, $bob), 'Regular member cannot load edit view');
        $this->assertThrowsStatus(403, fn () => $es->update($gid, $expId, $charlie, [
            'description'  => 'Tampered',
            'amount'       => '90.00',
            'expense_date' => '2026-11-30',
            'paid_by'      => (string) $bob,
            'participants' => [(string) $alice],
        ]), 'Regular member cannot edit expense');

        $this->assertThrowsStatus(403, fn () => $es->delete($gid, $expId, $bob), 'Regular member cannot reverse/delete expense');

        // Admin CAN update expense -> recalculates splits cleanly
        $upd = $es->update($gid, $expId, $alice, [
            'description'  => 'Dinner updated',
            'category'     => 'food',
            'amount'       => '50.00',
            'expense_date' => '2026-11-30',
            'paid_by'      => (string) $bob,
            'participants' => [(string) $alice, (string) $bob],
        ]);
        $this->assertTrue($upd['success'], 'Admin can update expense');
        $splits = (new ExpenseSplit($pdo))->forExpense($expId);
        $this->assertSame(2, count($splits), 'Splits updated from 3 to 2 participants');

        // Admin Alice soft-reverses the expense (preserving audit row, excluding from active list)
        $del = $es->delete($gid, $expId, $alice);
        $this->assertTrue($del['success'], 'Admin can reverse any expense in their group');
        $this->assertSame(0, $es->listForGroup($gid, $alice)['total'], 'Reversed expense excluded from active list');
        $stored = (new Expense($pdo))->findById($expId);
        $this->assertSame('reversed', $stored['status'], 'Expense history preserved with reversed status');
    }

    private function testCrossGroupExpenseAccessReturns404(PDO $pdo): void
    {
        $alice = $this->createUser($pdo, 'Alice', 'alice@example.com');
        $gs = $this->makeGroupService($pdo);
        $g1 = (int) $gs->create($alice, ['name' => 'Group 1', 'currency_code' => 'USD', 'start_date' => '2026-11-01'])['group_id'];
        $g2 = (int) $gs->create($alice, ['name' => 'Group 2', 'currency_code' => 'USD', 'start_date' => '2026-11-01'])['group_id'];

        $es = $this->makeExpenseService($pdo);
        $expG2 = (int) $es->create($g2, $alice, [
            'description'  => 'Group 2 expense',
            'amount'       => '20.00',
            'expense_date' => '2026-11-30',
            'paid_by'      => (string) $alice,
            'participants' => [(string) $alice],
        ])['expense_id'];

        // Accessing Group 2's expense under Group 1's URL must fail with 404
        $this->assertThrowsStatus(
            404,
            fn () => $es->getForEdit($g1, $expG2, $alice),
            'Expense from another group must return 404'
        );
    }

    private function testTransactionRollsBackWhenSplitInsertFails(PDO $pdo): void
    {
        $alice = $this->createUser($pdo, 'Alice', 'alice@example.com');
        $bob = $this->createUser($pdo, 'Bob', 'bob@example.com');
        $gs = $this->makeGroupService($pdo);
        $gid = (int) $gs->create($alice, ['name' => 'Apartment', 'currency_code' => 'USD', 'start_date' => '2026-11-01'])['group_id'];
        $gs->addMember($gid, $alice, 'bob@example.com', '2026-11-01');

        // Simulate a database failure specifically when inserting Bob's split row.
        $pdo->exec(
            "CREATE TRIGGER fail_bob_split
             BEFORE INSERT ON expense_splits
             WHEN NEW.user_id = {$bob}
             BEGIN
                 SELECT RAISE(ABORT, 'Simulated split failure');
             END;"
        );

        $es = $this->makeExpenseService($pdo);
        $threw = false;
        try {
            $es->create($gid, $alice, [
                'description'  => 'Should rollback',
                'amount'       => '40.00',
                'expense_date' => '2026-11-30',
                'paid_by'      => (string) $alice,
                'participants' => [(string) $alice, (string) $bob],
            ]);
        } catch (Throwable $e) {
            $threw = true;
        }

        $this->assertTrue($threw, 'Database error should propagate after rollback');
        $expCount = (int) $pdo->query('SELECT COUNT(*) FROM expenses')->fetchColumn();
        $splitCount = (int) $pdo->query('SELECT COUNT(*) FROM expense_splits')->fetchColumn();
        $this->assertSame(0, $expCount, 'Parent expense row must be rolled back when split fails');
        $this->assertSame(0, $splitCount, 'Alice first split must also be rolled back');
    }

    private function testUpdateTransactionRollsBackOnFailurePreservingOldSplits(PDO $pdo): void
    {
        $alice = $this->createUser($pdo, 'Alice', 'alice@example.com');
        $bob = $this->createUser($pdo, 'Bob', 'bob@example.com');
        $gs = $this->makeGroupService($pdo);
        $gid = (int) $gs->create($alice, ['name' => 'Apartment', 'currency_code' => 'USD', 'start_date' => '2026-11-01'])['group_id'];
        $gs->addMember($gid, $alice, 'bob@example.com', '2026-11-01');

        $es = $this->makeExpenseService($pdo);
        $expId = (int) $es->create($gid, $alice, [
            'description'  => 'Original Rent',
            'amount'       => '100.00',
            'expense_date' => '2026-11-30',
            'paid_by'      => (string) $alice,
            'participants' => [(string) $alice, (string) $bob],
        ])['expense_id'];

        $pdo->exec(
            "CREATE TRIGGER fail_bob_split_update
             BEFORE INSERT ON expense_splits
             WHEN NEW.user_id = {$bob}
             BEGIN
                 SELECT RAISE(ABORT, 'Simulated failure during update');
             END;"
        );

        $threw = false;
        try {
            $es->update($gid, $expId, $alice, [
                'description'  => 'Changed Rent',
                'amount'       => '200.00',
                'expense_date' => '2026-11-30',
                'paid_by'      => (string) $alice,
                'participants' => [(string) $alice, (string) $bob],
            ]);
        } catch (Throwable $e) {
            $threw = true;
        }

        $this->assertTrue($threw, 'Update DB failure should throw');
        $stored = (new Expense($pdo))->findById($expId);
        $splits = (new ExpenseSplit($pdo))->forExpense($expId);
        $this->assertSame('Original Rent', $stored['description'], 'Original description preserved on rollback');
        $this->assertSame(2, count($splits), 'Original 2 splits preserved on rollback');
    }

    private function testSearchFilterAndPagination(PDO $pdo): void
    {
        $alice = $this->createUser($pdo, 'Alice', 'alice@example.com');
        $bob = $this->createUser($pdo, 'Bob', 'bob@example.com');
        $gs = $this->makeGroupService($pdo);
        $gid = (int) $gs->create($alice, ['name' => 'House', 'currency_code' => 'USD', 'start_date' => '2026-11-01'])['group_id'];
        $gs->addMember($gid, $alice, 'bob@example.com', '2026-11-01');

        $es = $this->makeExpenseService($pdo);
        $es->create($gid, $alice, [
            'description' => '100% Organic Coffee', 'amount' => '12.00', 'expense_date' => '2026-11-01',
            'paid_by' => (string) $alice, 'participants' => [(string) $alice, (string) $bob],
        ]);
        $es->create($gid, $alice, [
            'description' => 'Electric bill', 'amount' => '80.00', 'expense_date' => '2026-11-10',
            'paid_by' => (string) $bob, 'participants' => [(string) $alice, (string) $bob],
        ]);
        $es->create($gid, $alice, [
            'description' => 'Coffee beans', 'amount' => '24.00', 'expense_date' => '2026-11-20',
            'paid_by' => (string) $alice, 'participants' => [(string) $alice, (string) $bob],
        ]);

        // Pagination: 3 total, 2 per page
        $page1 = $es->listForGroup($gid, $alice, [], 1, 2);
        $page2 = $es->listForGroup($gid, $alice, [], 2, 2);
        $this->assertSame(3, $page1['total'], 'Total expense count is 3');
        $this->assertSame(11600, $page1['total_cents'], 'Total filtered cents = 11600 ($116.00)');
        $this->assertSame(2, $page1['total_pages'], '2 pages total');
        $this->assertSame(2, count($page1['items']), 'Page 1 has 2 items');
        $this->assertSame(1, count($page2['items']), 'Page 2 has 1 item');

        // Literal % search wildcard escaping
        $percentSearch = $es->listForGroup($gid, $alice, ['q' => '100%'], 1, 10);
        $this->assertSame(1, $percentSearch['total'], 'Literal % matches only "100% Organic Coffee"');

        // Payer + date filter
        $bobOnly = $es->listForGroup($gid, $alice, ['paid_by' => $bob], 1, 10);
        $this->assertSame(1, $bobOnly['total'], 'Filter by payer Bob returns 1 expense');
        $this->assertSame('Electric bill', $bobOnly['items'][0]['description'], 'Matched Bobs expense');
    }
}

exit((new ExpenseTestRunner())->run());
