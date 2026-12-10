<?php

declare(strict_types=1);

/**
 * Automated tests for Phase 8 Balance Calculations and Settlements.
 *
 * Uses isolated SQLite PDO instances matching database/schema.sql.
 * Run: php tests/BalanceAndSettlementTest.php
 */

define('SPLITMATE_TESTING', true);
define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/app/Core/Autoloader.php';
App\Core\Autoloader::register(BASE_PATH . '/app');

use App\Core\Database;
use App\Core\HttpException;
use App\Core\Session;
use App\Models\Expense;
use App\Models\ExpenseSplit;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Settlement;
use App\Models\User;
use App\Services\BalanceService;
use App\Services\ExpenseService;
use App\Services\GroupService;
use App\Services\SettlementService;
use App\Services\SplitService;

if (!isset($_SESSION)) {
    $_SESSION = [];
}

final class BalanceAndSettlementTestRunner
{
    private int $passed = 0;
    private int $failed = 0;

    public function run(): int
    {
        $tests = [
            'testCorrectGroupNetBalancesAndZeroSumInvariant',
            'testPendingSettlementsDoNotReduceDebt',
            'testPartialAndFullSettlement',
            'testOverpaymentAndReverseDebtRejected',
            'testSelfSettlementAndInactiveRecipientRejected',
            'testInvalidGroupAndUnauthorizedMemberRejected',
            'testUnauthorizedSpoofedSenderRejected',
            'testSamePaymentSubmissionTokenCannotBeProcessedTwice',
            'testConcurrentSettlementAttemptsPreventOverpayment',
            'testTransactionRollbackPreservesStateAndToken',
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

    private function createSchema(PDO $pdo): void
    {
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

        $pdo->exec('CREATE TABLE membership_history (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER NOT NULL, user_id INTEGER NOT NULL, role TEXT NOT NULL DEFAULT "member", effective_from DATE NOT NULL, effective_to DATE NULL, added_by INTEGER NULL, removed_by INTEGER NULL, note VARCHAR(255) NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE)');
        $pdo->exec('CREATE TABLE audit_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER NOT NULL, actor_user_id INTEGER NOT NULL, entity_type VARCHAR(40) NOT NULL, entity_id INTEGER NOT NULL, action VARCHAR(40) NOT NULL, target_user_id INTEGER NULL, before_state TEXT NULL, after_state TEXT NULL, reason VARCHAR(255) NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE)');
        $pdo->exec('CREATE TABLE notifications (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, group_id INTEGER NOT NULL, notification_type VARCHAR(50) NOT NULL, title VARCHAR(140) NOT NULL, message VARCHAR(500) NOT NULL, related_entity_type VARCHAR(40) NULL, related_entity_id INTEGER NULL, is_read INTEGER NOT NULL DEFAULT 0, read_at DATETIME NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE, FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE)');
    }

    private function createInMemoryDb(): PDO
    {
        $pdo = new PDO('sqlite::memory:', null, null, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
        $this->createSchema($pdo);

        return $pdo;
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

        return [$groupService, $expenseService, $balanceService, $settlementService];
    }

    private function createUser(PDO $pdo, string $name, string $email): int
    {
        return (new User($pdo))->create($name, $email, password_hash('Secret123', PASSWORD_DEFAULT));
    }

    /**
     * Set up Apartment 4B scenario matching database/seed.sql.
     *
     * @return array{gid: int, alice: int, bob: int, charlie: int}
     */
    private function seedApartment4B(PDO $pdo): array
    {
        $alice = $this->createUser($pdo, 'Alice Johnson', 'alice@example.com');
        $bob = $this->createUser($pdo, 'Bob Smith', 'bob@example.com');
        $charlie = $this->createUser($pdo, 'Charlie Davis', 'charlie@example.com');

        [$gs, $es, , $ss] = $this->makeServices($pdo);
        $gid = (int) $gs->create($alice, ['name' => 'Apartment 4B', 'currency_code' => 'USD', 'start_date' => '2026-11-01'])['group_id'];
        $gs->addMember($gid, $alice, 'bob@example.com', '2026-11-01');
        $gs->addMember($gid, $alice, 'charlie@example.com', '2026-11-01');

        $all = [(string) $alice, (string) $bob, (string) $charlie];
        $es->create($gid, $alice, [
            'description' => 'Weekly groceries', 'amount' => '67.50',
            'expense_date' => '2026-11-20', 'paid_by' => (string) $alice, 'participants' => $all,
        ]);
        $es->create($gid, $alice, [
            'description' => 'Electric bill', 'amount' => '95.40',
            'expense_date' => '2026-11-22', 'paid_by' => (string) $bob, 'participants' => $all,
        ]);
        $es->create($gid, $alice, [
            'description' => 'Wi-Fi', 'amount' => '45.99',
            'expense_date' => '2026-11-25', 'paid_by' => (string) $alice, 'participants' => $all,
        ]);
        $es->create($gid, $alice, [
            'description' => 'Cleaning supplies', 'amount' => '32.75',
            'expense_date' => '2026-11-27', 'paid_by' => (string) $charlie, 'participants' => $all,
        ]);

        // Initial partial settlement recorded by Admin: Charlie pays Alice $20.00
        $ss->record($gid, $alice, [
            'paid_by' => (string) $charlie, 'paid_to' => (string) $alice, 'amount' => '20.00', 'settlement_date' => '2026-11-28',
        ]);

        return ['gid' => $gid, 'alice' => $alice, 'bob' => $bob, 'charlie' => $charlie];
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

    private function testCorrectGroupNetBalancesAndZeroSumInvariant(PDO $pdo): void
    {
        $seed = $this->seedApartment4B($pdo);
        [, , $bs] = $this->makeServices($pdo);

        $summary = $bs->groupSummary($seed['gid'], $seed['bob']);
        $this->assertSame(0, $summary['net_sum_cents'], 'Sum of member net balances must be 0');

        $byUser = [];
        foreach ($summary['members'] as $m) {
            $byUser[(int) $m['user_id']] = $m;
        }

        $this->assertSame(1294, $byUser[$seed['alice']]['net_cents'], 'Alice net = +$12.94');
        $this->assertSame(1485, $byUser[$seed['bob']]['net_cents'], 'Bob net = +$14.85');
        $this->assertSame(-2779, $byUser[$seed['charlie']]['net_cents'], 'Charlie net = -$27.79');

        $this->assertSame(603, $bs->pairwiseOwedCents($seed['gid'], $seed['bob'], $seed['alice']), 'Bob owes Alice $6.03');
        $this->assertSame(691, $bs->pairwiseOwedCents($seed['gid'], $seed['charlie'], $seed['alice']), 'Charlie owes Alice $6.91');
        $this->assertSame(2088, $bs->pairwiseOwedCents($seed['gid'], $seed['charlie'], $seed['bob']), 'Charlie owes Bob $20.88');
    }

    private function testPendingSettlementsDoNotReduceDebt(PDO $pdo): void
    {
        $seed = $this->seedApartment4B($pdo);
        [, , $bs] = $this->makeServices($pdo);

        // Insert a pending settlement directly in DB; only confirmed settlements should count.
        (new Settlement($pdo))->create(
            $seed['gid'],
            $seed['charlie'],
            $seed['bob'],
            '20.88',
            '2026-11-29',
            $seed['charlie'],
            Settlement::STATUS_PENDING
        );

        $this->assertSame(
            2088,
            $bs->pairwiseOwedCents($seed['gid'], $seed['charlie'], $seed['bob']),
            'Pending settlement must NOT reduce outstanding debt'
        );
    }

    private function testPartialAndFullSettlement(PDO $pdo): void
    {
        $seed = $this->seedApartment4B($pdo);
        [, , $bs, $ss] = $this->makeServices($pdo);

        // Charlie owes Bob $20.88 -> admin records partial $10.00
        $partial = $ss->record($seed['gid'], $seed['alice'], [
            'paid_by' => (string) $seed['charlie'], 'paid_to' => (string) $seed['bob'], 'amount' => '10.00', 'settlement_date' => '2026-11-29',
        ]);
        $this->assertTrue($partial['success'], 'Partial settlement succeeds');
        $this->assertSame(1088, $partial['remaining_cents'], 'Remaining debt is $10.88');
        $this->assertSame(1088, $bs->pairwiseOwedCents($seed['gid'], $seed['charlie'], $seed['bob']), 'Recalculated debt matches $10.88');

        // Full settlement of remaining $10.88
        $full = $ss->record($seed['gid'], $seed['alice'], [
            'paid_by' => (string) $seed['charlie'], 'paid_to' => (string) $seed['bob'], 'amount' => '10.88', 'settlement_date' => '2026-11-30',
        ]);
        $this->assertTrue($full['success'], 'Full remaining settlement succeeds');
        $this->assertSame(0, $full['remaining_cents'], 'Remaining debt is $0.00');
        $this->assertSame(0, $bs->pairwiseOwedCents($seed['gid'], $seed['charlie'], $seed['bob']), 'Debt cleared to zero');

        // Any further payment between them must be rejected
        $extra = $ss->record($seed['gid'], $seed['alice'], [
            'paid_by' => (string) $seed['charlie'], 'paid_to' => (string) $seed['bob'], 'amount' => '0.01', 'settlement_date' => '2026-11-30',
        ]);
        $this->assertTrue(!$extra['success'], 'Cannot settle when no debt remains');
    }

    private function testOverpaymentAndReverseDebtRejected(PDO $pdo): void
    {
        $seed = $this->seedApartment4B($pdo);
        [, , $bs, $ss] = $this->makeServices($pdo);

        // Bob owes Alice $6.03 -> paying $6.04 must fail
        $overpay = $ss->record($seed['gid'], $seed['alice'], [
            'paid_by' => (string) $seed['bob'], 'paid_to' => (string) $seed['alice'], 'amount' => '6.04', 'settlement_date' => '2026-11-30',
        ]);
        $this->assertTrue(!$overpay['success'] && isset($overpay['errors']['amount']), 'Overpayment by 1 cent rejected');
        $this->assertSame(603, $bs->pairwiseOwedCents($seed['gid'], $seed['bob'], $seed['alice']), 'Balance unchanged after rejected overpayment');

        // Alice does NOT owe Bob -> paying Bob must fail
        $reverse = $ss->record($seed['gid'], $seed['alice'], [
            'paid_by' => (string) $seed['alice'], 'paid_to' => (string) $seed['bob'], 'amount' => '5.00', 'settlement_date' => '2026-11-30',
        ]);
        $this->assertTrue(!$reverse['success'], 'Creditor cannot record a settlement to their debtor');
    }

    private function testSelfSettlementAndInactiveRecipientRejected(PDO $pdo): void
    {
        $seed = $this->seedApartment4B($pdo);
        [$gs, , , $ss] = $this->makeServices($pdo);

        $self = $ss->record($seed['gid'], $seed['alice'], [
            'paid_by' => (string) $seed['bob'], 'paid_to' => (string) $seed['bob'], 'amount' => '5.00', 'settlement_date' => '2026-11-30',
        ]);
        $this->assertTrue(!$self['success'] && isset($self['errors']['paid_to']), 'Self-settlement rejected');

        // Outsider not in group
        $eve = $this->createUser($pdo, 'Eve', 'eve@example.com');
        $outsider = $ss->record($seed['gid'], $seed['alice'], [
            'paid_by' => (string) $seed['bob'], 'paid_to' => (string) $eve, 'amount' => '5.00', 'settlement_date' => '2026-11-30',
        ]);
        $this->assertTrue(!$outsider['success'] && isset($outsider['errors']['paid_to']), 'Non-member recipient rejected');

        // Inactive former member (Charlie removed by admin Alice)
        $gs->removeMember($seed['gid'], $seed['alice'], $seed['charlie']);
        $inactiveCharlie = $ss->record($seed['gid'], $seed['alice'], [
            'paid_by' => (string) $seed['bob'], 'paid_to' => (string) $seed['charlie'], 'amount' => '5.00', 'settlement_date' => '2026-11-30',
        ]);
        $this->assertTrue(!$inactiveCharlie['success'] && isset($inactiveCharlie['errors']['paid_to']), 'Removed member cannot receive settlement');
    }

    private function testInvalidGroupAndUnauthorizedMemberRejected(PDO $pdo): void
    {
        $seed = $this->seedApartment4B($pdo);
        $eve = $this->createUser($pdo, 'Eve', 'eve@example.com');
        [, , $bs, $ss] = $this->makeServices($pdo);

        $this->assertThrowsStatus(404, fn () => $bs->groupSummary(9999, $seed['alice']), 'Missing group returns 404');
        $this->assertThrowsStatus(403, fn () => $bs->groupSummary($seed['gid'], $eve), 'Outsider viewing balances returns 403');
        $this->assertThrowsStatus(403, fn () => $ss->record($seed['gid'], $eve, [
            'paid_to' => (string) $seed['alice'], 'amount' => '1.00', 'settlement_date' => '2026-11-30',
        ]), 'Outsider recording settlement returns 403');
    }

    private function testUnauthorizedSpoofedSenderRejected(PDO $pdo): void
    {
        $seed = $this->seedApartment4B($pdo);
        [, , , $ss] = $this->makeServices($pdo);

        // Regular member Bob cannot perform settlements for himself OR anyone else (§1)
        $this->assertThrowsStatus(403, fn () => $ss->record($seed['gid'], $seed['bob'], [
            'paid_to'         => (string) $seed['alice'],
            'amount'          => '5.00',
            'settlement_date' => '2026-11-30',
        ]), 'Regular member cannot perform own settlement');

        $this->assertThrowsStatus(403, fn () => $ss->record($seed['gid'], $seed['bob'], [
            'paid_by'         => (string) $seed['charlie'],
            'paid_to'         => (string) $seed['alice'],
            'amount'          => '5.00',
            'settlement_date' => '2026-11-30',
        ]), 'Regular member cannot record settlement for someone else');
    }

    private function testSamePaymentSubmissionTokenCannotBeProcessedTwice(PDO $pdo): void
    {
        $seed = $this->seedApartment4B($pdo);
        [, , $bs, $ss] = $this->makeServices($pdo);

        $token = Session::issueSubmissionToken(SettlementService::TOKEN_SCOPE);

        // 1st click: partial $5.00 succeeds
        $first = $ss->record($seed['gid'], $seed['alice'], [
            'paid_by' => (string) $seed['charlie'], 'paid_to' => (string) $seed['bob'], 'amount' => '5.00', 'settlement_date' => '2026-11-30',
        ], $token);
        $this->assertTrue($first['success'], 'First submission with valid token succeeds');

        // 2nd click / duplicate POST with same token: must be rejected (409) even though $15.88 still owed!
        $duplicate = $ss->record($seed['gid'], $seed['alice'], [
            'paid_by' => (string) $seed['charlie'], 'paid_to' => (string) $seed['bob'], 'amount' => '5.00', 'settlement_date' => '2026-11-30',
        ], $token);
        $this->assertTrue(!$duplicate['success'] && $duplicate['status'] === 409, 'Replayed submission token rejected with 409');
        $this->assertSame(1588, $bs->pairwiseOwedCents($seed['gid'], $seed['charlie'], $seed['bob']), 'Only one $5.00 payment applied');
    }

    private function testConcurrentSettlementAttemptsPreventOverpayment(PDO $pdo): void
    {
        $tempDb = tempnam(sys_get_temp_dir(), 'splitmate_conc_') . '.sqlite';

        try {
            $pdo1 = new PDO('sqlite:' . $tempDb, null, null, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            $this->createSchema($pdo1);

            $alice = $this->createUser($pdo1, 'Alice', 'alice@example.com');
            $bob = $this->createUser($pdo1, 'Bob', 'bob@example.com');

            Database::setConnection($pdo1);
            [$gs1, $es1, , $ss1] = $this->makeServices($pdo1);
            $gid = (int) $gs1->create($alice, ['name' => 'Concurrent Trip', 'currency_code' => 'USD', 'start_date' => '2026-11-01'])['group_id'];
            $gs1->addMember($gid, $alice, 'bob@example.com', '2026-11-01');
            $es1->create($gid, $alice, [
                'description' => 'Hotel', 'amount' => '100.00', 'expense_date' => '2026-11-30',
                'paid_by' => (string) $alice, 'participants' => [(string) $alice, (string) $bob],
            ]);
            // Bob owes Alice $50.00. Two separate admin tabs both hold valid tokens and submit $35.00.
            $tokenA = Session::issueSubmissionToken(SettlementService::TOKEN_SCOPE);
            $tokenB = Session::issueSubmissionToken(SettlementService::TOKEN_SCOPE);

            $pdo2 = new PDO('sqlite:' . $tempDb, null, null, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            $pdo2->exec('PRAGMA foreign_keys = ON');

            // Request A succeeds ($35.00 of $50.00)
            $resA = $ss1->record($gid, $alice, [
                'paid_by' => (string) $bob, 'paid_to' => (string) $alice, 'amount' => '35.00', 'settlement_date' => '2026-11-30',
            ], $tokenA);
            $this->assertTrue($resA['success'], 'First concurrent request succeeds');

            // Request B runs on second DB connection with stale $35.00 assumption -> rejected because only $15.00 remains
            Database::setConnection($pdo2);
            [, , $bs2, $ss2] = $this->makeServices($pdo2);
            $resB = $ss2->record($gid, $alice, [
                'paid_by' => (string) $bob, 'paid_to' => (string) $alice, 'amount' => '35.00', 'settlement_date' => '2026-11-30',
            ], $tokenB);

            $this->assertTrue(!$resB['success'], 'Second request attempting $35.00 when $15.00 left must fail');
            $this->assertSame(1500, $bs2->pairwiseOwedCents($gid, $bob, $alice), 'Outstanding debt stays exact $15.00');
        } finally {
            Database::setConnection($pdo);
            @unlink($tempDb);
        }
    }

    private function testTransactionRollbackPreservesStateAndToken(PDO $pdo): void
    {
        $seed = $this->seedApartment4B($pdo);
        [, , $bs, $ss] = $this->makeServices($pdo);

        $beforeCount = (int) $pdo->query('SELECT COUNT(*) FROM settlements')->fetchColumn();
        $token = Session::issueSubmissionToken(SettlementService::TOKEN_SCOPE);

        $pdo->exec(
            "CREATE TRIGGER fail_settlement_insert
             BEFORE INSERT ON settlements
             BEGIN
                 SELECT RAISE(ABORT, 'Simulated settlement DB failure');
             END;"
        );

        $threw = false;
        try {
            $ss->record($seed['gid'], $seed['alice'], [
                'paid_by' => (string) $seed['charlie'], 'paid_to' => (string) $seed['bob'], 'amount' => '10.00', 'settlement_date' => '2026-11-30',
            ], $token);
        } catch (Throwable $e) {
            $threw = true;
        }

        $this->assertTrue($threw, 'Database exception should propagate');
        $afterCount = (int) $pdo->query('SELECT COUNT(*) FROM settlements')->fetchColumn();
        $this->assertSame($beforeCount, $afterCount, 'No partial settlement persisted on rollback');
        $this->assertSame(2088, $bs->pairwiseOwedCents($seed['gid'], $seed['charlie'], $seed['bob']), 'Debt unchanged after rollback');
        $this->assertTrue(Session::hasSubmissionToken(SettlementService::TOKEN_SCOPE, $token), 'Token preserved so user can retry after DB error');
    }
}

exit((new BalanceAndSettlementTestRunner())->run());
