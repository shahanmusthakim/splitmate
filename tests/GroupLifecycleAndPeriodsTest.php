<?php

declare(strict_types=1);

/**
 * Automated tests for Major Upgrade Phase 3:
 * Group Types (one_time / monthly), Close & Reopen Lifecycle,
 * Financial Periods & Monthly Reports, and Late-Joining Member History.
 *
 * Run: php tests/GroupLifecycleAndPeriodsTest.php
 */

define('SPLITMATE_TESTING', true);
define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/app/Core/Autoloader.php';
App\Core\Autoloader::register(BASE_PATH . '/app');

use App\Core\Database;
use App\Core\HttpException;
use App\Models\Expense;
use App\Models\FinancialPeriod;
use App\Models\Group;
use App\Models\GroupDeposit;
use App\Models\GroupMember;
use App\Models\IndividualExpense;
use App\Models\MembershipHistory;
use App\Models\Notification;
use App\Models\User;
use App\Services\FinancialPeriodService;
use App\Services\GroupService;
use App\Services\NotificationService;

final class GroupLifecycleAndPeriodsTestRunner
{
    private int $passed = 0;
    private int $failed = 0;

    public function run(): int
    {
        $tests = [
            'testOneTimeAndMonthlyGroupCreationWithValidation',
            'testCloseAndReopenLifecycleEnforcesReadOnlyAndNotifiesMembers',
            'testLateJoinerEffectiveDateAndHistoryWindowTracking',
            'testFinancialPeriodCreateCloseReopenAndWriteLock',
            'testMonthlyReportTotalsPartialMonthFlagAndPublishNotification',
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
        $pdo->exec('CREATE TABLE membership_history (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER NOT NULL, user_id INTEGER NOT NULL, role TEXT NOT NULL DEFAULT "member", effective_from DATE NOT NULL, effective_to DATE NULL, added_by INTEGER NULL, removed_by INTEGER NULL, note VARCHAR(255) NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE)');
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

    private function seedUsers(PDO $pdo): array
    {
        $users = new User($pdo);
        $alice = $users->create('Alice Admin', 'alice@example.com', password_hash('Secret123', PASSWORD_DEFAULT));
        $bob = $users->create('Bob Member', 'bob@example.com', password_hash('Secret123', PASSWORD_DEFAULT));
        $carol = $users->create('Carol Late', 'carol@example.com', password_hash('Secret123', PASSWORD_DEFAULT));

        return [$alice, $bob, $carol, new GroupService(new Group($pdo), new GroupMember($pdo), $users)];
    }

    private function testOneTimeAndMonthlyGroupCreationWithValidation(PDO $pdo): void
    {
        [$alice, , , $gs] = $this->seedUsers($pdo);

        // End date earlier than start date rejected
        $bad = $gs->create($alice, [
            'name'          => 'Coxs Bazar Tour',
            'currency_code' => 'BDT',
            'group_type'    => 'one_time',
            'start_date'    => '2026-05-10',
            'end_date'      => '2026-05-05',
        ]);
        $this->assertTrue(!$bad['success'], 'End date before start date fails');
        $this->assertTrue(isset($bad['errors']['end_date']), 'end_date error reported');

        // Valid one-time tour group creates initial membership_history and starting period
        $tourRes = $gs->create($alice, [
            'name'          => 'Sylhet Trip',
            'currency_code' => 'BDT',
            'group_type'    => 'one_time',
            'start_date'    => '2026-05-01',
            'end_date'      => '2026-05-04',
        ]);
        $this->assertTrue($tourRes['success'], 'Valid one-time group created');
        $tourId = (int) $tourRes['group_id'];

        $details = $gs->details($tourId, $alice);
        $this->assertSame('one_time', $details['group']['group_type'], 'Group type persisted');
        $this->assertSame('2026-05-01', $details['members'][0]['effective_from'], 'Founder membership stint starts on group start_date');

        $periods = (new FinancialPeriod($pdo))->listForGroup($tourId);
        $this->assertSame(1, count($periods), 'Starting period created automatically');
        $this->assertSame('2026-05', $periods[0]['period_key'], 'Starting period matches start_date month');
    }

    private function testCloseAndReopenLifecycleEnforcesReadOnlyAndNotifiesMembers(PDO $pdo): void
    {
        [$alice, $bob, $carol, $gs] = $this->seedUsers($pdo);
        $notif = new NotificationService(new Notification($pdo), new GroupMember($pdo));
        $fps = new FinancialPeriodService(null, null, $gs, null, null, null, null, $notif, $pdo);

        $gid = (int) $gs->create($alice, ['name' => 'Picnic', 'group_type' => 'one_time', 'start_date' => '2026-03-01'])['group_id'];
        $gs->addMember($gid, $alice, 'bob@example.com', '2026-03-01');

        // Non-admin cannot close group
        $this->assertThrowsStatus(403, fn () => $gs->closeGroup($gid, $bob), 'Regular member cannot close group');

        // Admin closes group
        $closed = $gs->closeGroup($gid, $alice, 'Picnic completed');
        $this->assertTrue($closed['success'], 'Admin can close group');
        $this->assertSame(1, $notif->unreadCount($bob), 'Active member receives group closed notification');

        // Closed group blocks updates, adding members, and period writes
        $editBlocked = $gs->update($gid, $alice, ['name' => 'Renamed']);
        $this->assertSame(409, $editBlocked['status'], 'Editing closed group returns 409');

        $addBlocked = $gs->addMember($gid, $alice, 'carol@example.com');
        $this->assertSame(409, $addBlocked['status'], 'Adding member to closed group returns 409');

        $this->assertThrowsStatus(409, fn () => $fps->resolveOpenPeriodForDate($gid, '2026-03-10', $alice), 'Closed group rejects writable period resolution');

        // Admin reopens group
        $reopened = $gs->reopenGroup($gid, $alice, 'Settling late receipt');
        $this->assertTrue($reopened['success'], 'Admin can reopen group');
        $this->assertSame(2, $notif->unreadCount($bob), 'Active member receives group reopened notification');

        $addOk = $gs->addMember($gid, $alice, 'carol@example.com', '2026-03-05');
        $this->assertTrue($addOk['success'], 'Adding member succeeds after reopen');
    }

    private function testLateJoinerEffectiveDateAndHistoryWindowTracking(PDO $pdo): void
    {
        [$alice, $bob, $carol, $gs] = $this->seedUsers($pdo);

        $gid = (int) $gs->create($alice, [
            'name'       => 'Mess 302',
            'group_type' => 'monthly',
            'start_date' => '2026-01-01',
        ])['group_id'];

        $gs->addMember($gid, $alice, 'bob@example.com', '2026-01-01');

        // Reject join date earlier than group start date
        $tooEarly = $gs->addMember($gid, $alice, 'carol@example.com', '2025-12-25');
        $this->assertTrue(!$tooEarly['success'], 'Join date prior to group start rejected');
        $this->assertTrue(isset($tooEarly['errors']['effective_from']), 'effective_from error set');

        // Carol joins mid-month on Jan 15
        $joined = $gs->addMember($gid, $alice, 'carol@example.com', '2026-01-15');
        $this->assertTrue($joined['success'], 'Late joiner added with explicit effective date');
        $this->assertSame('2026-01-15', $joined['member']['effective_from'], 'Join date returned');

        // Eligibility checks before vs on/after Jan 15
        $eligibleJan10 = array_map('intval', array_column($gs->eligibleMembersOnDate($gid, '2026-01-10'), 'user_id'));
        $this->assertTrue(in_array($alice, $eligibleJan10, true) && in_array($bob, $eligibleJan10, true), 'Original members eligible Jan 10');
        $this->assertTrue(!in_array($carol, $eligibleJan10, true), 'Late joiner NOT eligible for Jan 10 expenses');

        $eligibleJan15 = array_map('intval', array_column($gs->eligibleMembersOnDate($gid, '2026-01-15'), 'user_id'));
        $this->assertTrue(in_array($carol, $eligibleJan15, true), 'Late joiner eligible starting Jan 15');

        // Remove and re-add Carol cleanly tracks separate stints in history
        $gs->removeMember($gid, $alice, $carol, '2026-01-20');
        $this->assertTrue(!$gs->isUserEligibleOnDate($gid, $carol, '2026-01-25'), 'Removed member ineligible after effective_to');

        $gs->addMember($gid, $alice, 'carol@example.com', '2026-02-01');
        $details = $gs->details($gid, $alice);
        $carolStints = array_values(array_filter($details['membershipHistory'], static fn (array $r): bool => (int) $r['user_id'] === $carol));
        $this->assertSame(2, count($carolStints), 'Two membership history stints preserved across rejoin');
    }

    private function testFinancialPeriodCreateCloseReopenAndWriteLock(PDO $pdo): void
    {
        [$alice, $bob, , $gs] = $this->seedUsers($pdo);
        $fps = new FinancialPeriodService(null, null, $gs, null, null, null, null, null, $pdo);

        $gid = (int) $gs->create($alice, ['name' => 'Apartment', 'group_type' => 'monthly', 'start_date' => '2026-01-01'])['group_id'];
        $gs->addMember($gid, $alice, 'bob@example.com', '2026-01-01');

        $created = $fps->createPeriod($gid, $alice, '2026-02');
        $this->assertTrue($created['success'], 'Admin opens Feb 2026 period');
        $febId = (int) $created['period']['id'];

        $dup = $fps->createPeriod($gid, $alice, '2026-02');
        $this->assertSame(409, $dup['status'], 'Duplicate month rejected');

        // Non-admin blocked from period mutations
        $this->assertThrowsStatus(403, fn () => $fps->closePeriod($gid, $bob, $febId), 'Member cannot close period');

        // Closed period rejects resolveOpenPeriodForDate until reopened
        $fps->closePeriod($gid, $alice, $febId);
        $this->assertThrowsStatus(409, fn () => $fps->resolveOpenPeriodForDate($gid, '2026-02-14', $alice), 'Closed period blocks writes');

        $reopen = $fps->reopenPeriod($gid, $alice, $febId);
        $this->assertTrue($reopen['success'], 'Reopening period restores writes');
        $resolved = $fps->resolveOpenPeriodForDate($gid, '2026-02-14', $alice);
        $this->assertSame($febId, (int) $resolved['id'], 'Reopened period accepts writes');
    }

    private function testMonthlyReportTotalsPartialMonthFlagAndPublishNotification(PDO $pdo): void
    {
        [$alice, $bob, $carol, $gs] = $this->seedUsers($pdo);
        $notif = new NotificationService(new Notification($pdo), new GroupMember($pdo));
        $fps = new FinancialPeriodService(null, null, $gs, null, null, null, null, $notif, $pdo);

        $gid = (int) $gs->create($alice, ['name' => 'Hostel North', 'group_type' => 'monthly', 'start_date' => '2026-01-01'])['group_id'];
        $gs->addMember($gid, $alice, 'bob@example.com', '2026-01-01');
        $gs->addMember($gid, $alice, 'carol@example.com', '2026-01-15');

        $jan = $fps->resolveOpenPeriodForDate($gid, '2026-01-10', $alice);
        $janId = (int) $jan['id'];

        $depModel = new GroupDeposit($pdo);
        $depModel->create($gid, $alice, '300.00', 'Bank', '2026-01-02', $alice, $janId, 'Bank');
        $depModel->create($gid, $bob, '200.00', 'Cash', '2026-01-03', $alice, $janId, 'Cash');
        $depModel->create($gid, $carol, '100.00', 'Half month deposit', '2026-01-15', $alice, $janId, 'bKash');

        $expModel = new Expense($pdo);
        $expModel->create($gid, null, 'Rent & Utilities', '450.00', '2026-01-05', $alice, $janId, 'rent');

        $indModel = new IndividualExpense($pdo);
        $indModel->create($gid, $bob, $janId, IndividualExpense::TYPE_FINE, 'Late cleaning', '25.00', '2026-01-18', $alice);
        $indModel->create($gid, $carol, $janId, IndividualExpense::TYPE_PENALTY, 'Carol private penalty', '40.00', '2026-01-19', $alice);

        $report = $fps->report($gid, $bob, $janId);
        $this->assertSame(60000, $report['summary']['total_deposits_cents'], 'Monthly report deposit total exact');
        $this->assertSame(45000, $report['summary']['total_group_expenses_cents'], 'Monthly report expense total exact');
        $this->assertSame(15000, $report['summary']['net_balance_cents'], 'Monthly report balance exact');
        $this->assertSame(2500, $report['summary']['total_individual_expenses_cents'], 'Member monthly report shows only own individual charges');
        $this->assertSame(1, count($report['individual_expenses']), 'Member monthly report filters out Carol private fine');

        $byUid = [];
        foreach ($report['members'] as $m) {
            $byUid[(int) $m['user_id']] = $m;
        }
        $this->assertSame(null, $byUid[$carol]['individual_charges_cents'], 'Member monthly report masks other members private charges');
        $this->assertTrue(!$byUid[$bob]['is_partial_month'], 'Full-month member flagged false for partial_month');
        $this->assertTrue($byUid[$carol]['is_partial_month'], 'Mid-month joiner flagged true for partial_month');

        $adminReport = $fps->report($gid, $alice, $janId);
        $this->assertSame(6500, $adminReport['summary']['total_individual_expenses_cents'], 'Admin monthly report shows total group individual charges');
        $this->assertSame(2, count($adminReport['individual_expenses']), 'Admin monthly report lists all individual charges');

        // Publishing report notifies active members Bob and Carol
        $pub = $fps->publishReport($gid, $alice, $janId);
        $this->assertTrue($pub['success'], 'Admin publishes monthly report');
        $this->assertSame(1, $notif->unreadCount($bob), 'Bob notified on publish');
        $this->assertSame(1, $notif->unreadCount($carol), 'Carol notified on publish');
    }
}

exit((new GroupLifecycleAndPeriodsTestRunner())->run());
