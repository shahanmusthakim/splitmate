<?php

declare(strict_types=1);

/**
 * Automated tests for Major Upgrade Phase 1 Models & Extended Core Repositories.
 *
 * Run: php tests/MajorUpgradeModelsTest.php
 */

define('SPLITMATE_TESTING', true);
define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/app/Core/Autoloader.php';
App\Core\Autoloader::register(BASE_PATH . '/app');

use App\Core\Database;
use App\Helpers\Money;
use App\Models\AuditLog;
use App\Models\Expense;
use App\Models\FinancialPeriod;
use App\Models\Group;
use App\Models\GroupDeposit;
use App\Models\GroupMember;
use App\Models\IndividualExpense;
use App\Models\MembershipHistory;
use App\Models\Notification;
use App\Models\User;

final class MajorUpgradeModelsTestRunner
{
    private int $passed = 0;
    private int $failed = 0;

    public function run(): int
    {
        $tests = [
            'testGroupLifecycleFieldsCloseAndReopen',
            'testFinancialPeriodCreateResolvePublishAndClose',
            'testMembershipHistoryDateEligibilityAndRejoinStints',
            'testGroupDepositUpdateReverseAndPoolExclusion',
            'testExpenseCategoryPeriodFilterUpdateAndReverse',
            'testIndividualExpenseCrudTotalsAndReversal',
            'testAuditLogJsonSnapshots',
            'testNotificationsUserIsolationAndMarkRead',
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
        $pdo->exec('CREATE TABLE `groups` (id INTEGER PRIMARY KEY AUTOINCREMENT, name VARCHAR(100) NOT NULL, description VARCHAR(500) NULL, created_by INTEGER NOT NULL, currency_code CHAR(3) NOT NULL DEFAULT "USD", group_type TEXT NOT NULL DEFAULT "one_time", start_date DATE NOT NULL DEFAULT "2026-01-01", end_date DATE NULL, status TEXT NOT NULL DEFAULT "active", closed_at DATETIME NULL, closed_by INTEGER NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (created_by) REFERENCES users(id), FOREIGN KEY (closed_by) REFERENCES users(id))');
        $pdo->exec('CREATE TABLE group_members (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER NOT NULL, user_id INTEGER NOT NULL, role TEXT NOT NULL DEFAULT "member", status TEXT NOT NULL DEFAULT "active", joined_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE (group_id, user_id), FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE, FOREIGN KEY (user_id) REFERENCES users(id))');
        $pdo->exec('CREATE TABLE membership_history (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER NOT NULL, user_id INTEGER NOT NULL, role TEXT NOT NULL DEFAULT "member", effective_from DATE NOT NULL, effective_to DATE NULL, added_by INTEGER NULL, removed_by INTEGER NULL, note VARCHAR(255) NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE, FOREIGN KEY (user_id) REFERENCES users(id))');
        $pdo->exec('CREATE TABLE financial_periods (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER NOT NULL, period_key CHAR(7) NOT NULL, label VARCHAR(100) NOT NULL, start_date DATE NOT NULL, end_date DATE NOT NULL, status TEXT NOT NULL DEFAULT "open", published_at DATETIME NULL, published_by INTEGER NULL, closed_at DATETIME NULL, closed_by INTEGER NULL, created_by INTEGER NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE (group_id, period_key), FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE)');
        $pdo->exec('CREATE TABLE expenses (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER NOT NULL, paid_by INTEGER NULL, financial_period_id INTEGER NULL, category VARCHAR(50) NOT NULL DEFAULT "other", description VARCHAR(255) NOT NULL, amount DECIMAL(10,2) NOT NULL CHECK (amount > 0), expense_date DATE NOT NULL, status TEXT NOT NULL DEFAULT "active", created_by INTEGER NOT NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, updated_by INTEGER NULL, updated_at DATETIME NULL, reversed_by INTEGER NULL, reversed_at DATETIME NULL, reversal_reason VARCHAR(255) NULL, FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE, FOREIGN KEY (financial_period_id) REFERENCES financial_periods(id) ON DELETE SET NULL)');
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

    private function seedBase(PDO $pdo): array
    {
        $users = new User($pdo);
        $alice = $users->create('Alice Admin', 'alice@example.com', password_hash('Secret123', PASSWORD_DEFAULT));
        $bob = $users->create('Bob Member', 'bob@example.com', password_hash('Secret123', PASSWORD_DEFAULT));
        $carol = $users->create('Carol Late', 'carol@example.com', password_hash('Secret123', PASSWORD_DEFAULT));

        $groups = new Group($pdo);
        $gid = $groups->create('Hostel Mess', 'Monthly hostel fund', $alice, 'BDT', Group::TYPE_MONTHLY, '2026-01-01', null);

        $members = new GroupMember($pdo);
        $members->add($gid, $alice, GroupMember::ROLE_ADMIN);
        $members->add($gid, $bob, GroupMember::ROLE_MEMBER);
        $members->add($gid, $carol, GroupMember::ROLE_MEMBER);

        return [$alice, $bob, $carol, $gid, $groups];
    }

    private function testGroupLifecycleFieldsCloseAndReopen(PDO $pdo): void
    {
        [$alice, , , $gid, $groups] = $this->seedBase($pdo);

        $row = $groups->findById($gid);
        $this->assertTrue($row !== null, 'Created group exists');
        $this->assertSame('monthly', $row['group_type'], 'Group type persisted');
        $this->assertSame('2026-01-01', $row['start_date'], 'Start date persisted');
        $this->assertSame('active', $row['status'], 'Group starts active');

        $groups->updateLifecycle($gid, 'Hostel Mess Updated', 'Updated notes', '2026-12-31');
        $updated = $groups->findById($gid);
        $this->assertSame('2026-12-31', $updated['end_date'], 'End date updated');

        $groups->close($gid, $alice);
        $closed = $groups->findById($gid);
        $this->assertSame('closed', $closed['status'], 'Group status switches to closed');
        $this->assertSame($alice, (int) $closed['closed_by'], 'closed_by recorded');

        $groups->reopen($gid);
        $reopened = $groups->findById($gid);
        $this->assertSame('active', $reopened['status'], 'Reopened group becomes active');
        $this->assertSame(null, $reopened['closed_by'], 'closed_by cleared on reopen');
    }

    private function testFinancialPeriodCreateResolvePublishAndClose(PDO $pdo): void
    {
        [$alice, , , $gid] = $this->seedBase($pdo);
        $periods = new FinancialPeriod($pdo);

        $jan = $periods->findOrCreateForDate($gid, '2026-01-14', $alice);
        $janAgain = $periods->findOrCreateForDate($gid, '2026-01-29', $alice);
        $this->assertSame((int) $jan['id'], (int) $janAgain['id'], 'Same month resolves to same financial period');
        $this->assertSame('January 2026', $jan['label'], 'Period label generated accurately');
        $this->assertSame('2026-01-31', $jan['end_date'], 'Period end date resolves month end');

        $periods->markPublished((int) $jan['id'], $alice);
        $periods->close((int) $jan['id'], $alice);
        $loaded = $periods->findById((int) $jan['id']);
        $this->assertSame('closed', $loaded['status'], 'Period can be closed');
        $this->assertSame($alice, (int) $loaded['published_by'], 'Publisher recorded');

        $periods->reopen((int) $jan['id']);
        $this->assertSame('open', $periods->findById((int) $jan['id'])['status'], 'Period can be reopened');
    }

    private function testMembershipHistoryDateEligibilityAndRejoinStints(PDO $pdo): void
    {
        [$alice, $bob, $carol, $gid] = $this->seedBase($pdo);
        $history = new MembershipHistory($pdo);

        $history->recordJoin($gid, $alice, 'admin', '2026-01-01', $alice, 'Founder');
        $history->recordJoin($gid, $bob, 'member', '2026-01-01', $alice, 'Initial member');
        $history->recordJoin($gid, $carol, 'member', '2026-01-15', $alice, 'Late joiner');

        // On Jan 10, only Alice and Bob are eligible
        $this->assertTrue(!$history->isEligibleOnDate($gid, $carol, '2026-01-10'), 'Late joiner ineligible before join date');
        $eligibleJan10 = array_column($history->eligibleUsersOnDate($gid, '2026-01-10'), 'user_id');
        $this->assertSame(2, count($eligibleJan10), 'Only 2 eligible members on Jan 10');

        // On Jan 15, Carol becomes eligible
        $this->assertTrue($history->isEligibleOnDate($gid, $carol, '2026-01-15'), 'Late joiner eligible starting on join date');
        $eligibleJan15 = array_column($history->eligibleUsersOnDate($gid, '2026-01-15'), 'user_id');
        $this->assertSame(3, count($eligibleJan15), 'All 3 eligible on Jan 15');

        // Carol leaves on Jan 20 and rejoins Feb 01
        $history->closeActiveStint($gid, $carol, '2026-01-20', $alice, 'Temporary departure');
        $this->assertTrue(!$history->isEligibleOnDate($gid, $carol, '2026-01-25'), 'Former member ineligible during gap');
        $history->recordJoin($gid, $carol, 'member', '2026-02-01', $alice, 'Rejoined');
        $this->assertTrue($history->isEligibleOnDate($gid, $carol, '2026-02-05'), 'Rejoined member eligible during second stint');
    }

    private function testGroupDepositUpdateReverseAndPoolExclusion(PDO $pdo): void
    {
        [$alice, $bob, , $gid] = $this->seedBase($pdo);
        $periods = new FinancialPeriod($pdo);
        $jan = $periods->findOrCreateForDate($gid, '2026-01-05', $alice);

        $deposits = new GroupDeposit($pdo);
        $d1 = $deposits->create($gid, $alice, '100.00', 'Initial bank transfer', '2026-01-02', $alice, (int) $jan['id'], 'Bank Transfer');
        $d2 = $deposits->create($gid, $bob, '50.00', 'Cash', '2026-01-03', $alice, (int) $jan['id'], 'Cash');

        $deposits->update($d2, $bob, '75.25', '2026-01-04', $alice, (int) $jan['id'], 'bKash', 'Updated amount');
        $updated = $deposits->findById($d2);
        $this->assertSame(7525, Money::fromDecimalString((string) $updated['amount']), 'Deposit updated accurately');
        $this->assertSame('bKash', $updated['payment_method'], 'Payment method persisted');

        $deposits->reverse($d1, $alice, 'Duplicate entry');
        $summary = $deposits->poolSummary($gid);
        $this->assertSame(7525, $summary['total_deposits_cents'], 'Reversed deposit excluded from active pool total');

        $byMember = $deposits->memberTotalsForGroup($gid, (int) $jan['id']);
        $this->assertSame(7525, $byMember[$bob] ?? 0, 'Member total reflects active deposits only');
        $this->assertSame(0, $byMember[$alice] ?? 0, 'Reversed deposit zeroed in active member totals');
    }

    private function testExpenseCategoryPeriodFilterUpdateAndReverse(PDO $pdo): void
    {
        [$alice, , , $gid] = $this->seedBase($pdo);
        $periods = new FinancialPeriod($pdo);
        $jan = $periods->findOrCreateForDate($gid, '2026-01-10', $alice);

        $expenses = new Expense($pdo);
        $e1 = $expenses->create($gid, null, 'Rice & Vegetables', '42.50', '2026-01-10', $alice, (int) $jan['id'], 'food');
        $e2 = $expenses->create($gid, null, 'DESCO Bill', '60.00', '2026-01-11', $alice, (int) $jan['id'], 'electricity');

        $foodFiltered = $expenses->paginateForGroup($gid, ['category' => 'food']);
        $this->assertSame(1, $foodFiltered['total'], 'Category filter matches food expense');
        $this->assertSame('food', $foodFiltered['items'][0]['category'], 'Category column selected');

        $expenses->reverse($e2, $alice, 'Entered twice');
        $activeAfterReverse = $expenses->paginateForGroup($gid, []);
        $this->assertSame(1, $activeAfterReverse['total'], 'Reversed expense excluded from default list');
        $withReversed = $expenses->paginateForGroup($gid, ['include_reversed' => true]);
        $this->assertSame(2, $withReversed['total'], 'Include reversed shows audit history rows');
    }

    private function testIndividualExpenseCrudTotalsAndReversal(PDO $pdo): void
    {
        [$alice, $bob, $carol, $gid] = $this->seedBase($pdo);
        $periods = new FinancialPeriod($pdo);
        $jan = $periods->findOrCreateForDate($gid, '2026-01-12', $alice);

        $ind = new IndividualExpense($pdo);
        $f1 = $ind->create($gid, $bob, (int) $jan['id'], IndividualExpense::TYPE_FINE, 'Late mess payment fine', '10.00', '2026-01-12', $alice);
        $f2 = $ind->create($gid, $carol, (int) $jan['id'], IndividualExpense::TYPE_EXTRA_BILL, 'Private heater charge', '25.50', '2026-01-15', $alice);

        $ind->update($f1, $bob, (int) $jan['id'], IndividualExpense::TYPE_PENALTY, 'Late fee adjusted', '15.25', '2026-01-13', $alice);
        $row1 = $ind->findById($f1);
        $this->assertSame('penalty', $row1['expense_type'], 'Expense type updated');
        $this->assertSame(1525, Money::fromDecimalString((string) $row1['amount']), 'Amount updated');

        $this->assertSame(4075, $ind->sumActiveForGroup($gid), 'Active individual expense sum exact in cents');
        $ind->reverse($f2, $alice, 'Waived by admin');
        $this->assertSame(1525, $ind->sumActiveForGroup($gid), 'Reversal excludes charge from active sum');
    }

    private function testAuditLogJsonSnapshots(PDO $pdo): void
    {
        [$alice, $bob, , $gid] = $this->seedBase($pdo);
        $audit = new AuditLog($pdo);

        $auditId = $audit->record(
            $gid,
            $alice,
            AuditLog::ENTITY_DEPOSIT,
            99,
            AuditLog::ACTION_UPDATE,
            $bob,
            ['amount' => '50.00'],
            ['amount' => '75.00'],
            'Corrected receipt value'
        );

        $this->assertTrue($auditId > 0, 'Audit log inserted');
        $entityLogs = $audit->listForEntity(AuditLog::ENTITY_DEPOSIT, 99);
        $this->assertSame(1, count($entityLogs), 'Entity audit history fetched');
        $decodedAfter = json_decode((string) $entityLogs[0]['after_state'], true);
        $this->assertSame('75.00', $decodedAfter['amount'], 'JSON after_state preserved cleanly');
    }

    private function testNotificationsUserIsolationAndMarkRead(PDO $pdo): void
    {
        [$alice, $bob, $carol, $gid] = $this->seedBase($pdo);
        $notif = new Notification($pdo);

        $n1 = $notif->create($bob, $gid, Notification::TYPE_DEPOSIT_CREATED, 'Deposit Recorded', 'Added 100.00 to your fund.', 'deposit', 1);
        $notif->createForUsers([$bob, $carol, $bob], $gid, Notification::TYPE_GROUP_EXPENSE_CREATED, 'Group Expense', 'Shared grocery purchase.', 'expense', 2);

        $this->assertSame(2, $notif->unreadCountForUser($bob), 'Bob has 2 unread notifications (deduplicated)');
        $this->assertSame(1, $notif->unreadCountForUser($carol), 'Carol has 1 unread notification');

        // IDOR check: Carol cannot mark Bob's notification read
        $this->assertTrue(!$notif->markRead($n1, $carol), 'Other user cannot mark Bob notification read');
        $this->assertSame(2, $notif->unreadCountForUser($bob), 'Bob unread count untouched');

        $this->assertTrue($notif->markRead($n1, $bob), 'Owner can mark notification read');
        $this->assertSame(1, $notif->unreadCountForUser($bob), 'Bob unread count drops to 1');

        $cleared = $notif->markAllRead($bob);
        $this->assertSame(1, $cleared, 'Mark all read clears remaining unread');
        $this->assertSame(0, $notif->unreadCountForUser($bob), 'Zero unread after markAllRead');
    }
}

exit((new MajorUpgradeModelsTestRunner())->run());
