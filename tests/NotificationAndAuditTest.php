<?php

declare(strict_types=1);

/**
 * Automated tests for Major Upgrade Phase 2: AuditService, NotificationService,
 * and NotificationController HTTP/JSON API endpoints.
 *
 * Run: php tests/NotificationAndAuditTest.php
 */

define('SPLITMATE_TESTING', true);
define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/app/Core/Autoloader.php';
App\Core\Autoloader::register(BASE_PATH . '/app');

use App\Controllers\NotificationController;
use App\Core\Auth;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Core\Url;
use App\Models\AuditLog;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Notification;
use App\Models\User;
use App\Services\AuditService;
use App\Services\GroupService;
use App\Services\NotificationService;

if (!isset($_SESSION)) {
    $_SESSION = [];
}

final class NotificationAndAuditTestRunner
{
    private int $passed = 0;
    private int $failed = 0;

    public function run(): int
    {
        $tests = [
            'testAuditServiceRecordsAndAuthorizesGroupFeed',
            'testDepositAndIndividualNotificationsTargetOnlyAffectedMember',
            'testBroadcastNotificationsNotifyActiveMembersAndExcludeInactive',
            'testUserIsolationAndIdorBlockedOnNotificationActions',
            'testNotificationControllerApiRequiresAuthAndReturnsExpectedJson',
            'testTransactionRollbackPreventsOrphanedNotifications',
        ];

        foreach ($tests as $test) {
            $pdo = $this->createInMemoryDb();
            Database::setConnection($pdo);
            $_SESSION = [];
            Auth::resetCache();
            Url::setBasePath('');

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
        $pdo->exec('CREATE TABLE `groups` (id INTEGER PRIMARY KEY AUTOINCREMENT, name VARCHAR(100) NOT NULL, description VARCHAR(500) NULL, created_by INTEGER NOT NULL, currency_code CHAR(3) NOT NULL DEFAULT "USD", group_type TEXT NOT NULL DEFAULT "one_time", start_date DATE NOT NULL DEFAULT "2026-01-01", end_date DATE NULL, status TEXT NOT NULL DEFAULT "active", closed_at DATETIME NULL, closed_by INTEGER NULL, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, FOREIGN KEY (created_by) REFERENCES users(id))');
        $pdo->exec('CREATE TABLE group_members (id INTEGER PRIMARY KEY AUTOINCREMENT, group_id INTEGER NOT NULL, user_id INTEGER NOT NULL, role TEXT NOT NULL DEFAULT "member", status TEXT NOT NULL DEFAULT "active", joined_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP, UNIQUE (group_id, user_id), FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE, FOREIGN KEY (user_id) REFERENCES users(id))');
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

    private function seedGroup(PDO $pdo): array
    {
        $users = new User($pdo);
        $alice = $users->create('Alice Admin', 'alice@example.com', password_hash('Secret123', PASSWORD_DEFAULT));
        $bob = $users->create('Bob Member', 'bob@example.com', password_hash('Secret123', PASSWORD_DEFAULT));
        $carol = $users->create('Carol Inactive', 'carol@example.com', password_hash('Secret123', PASSWORD_DEFAULT));
        $eve = $users->create('Eve Outsider', 'eve@example.com', password_hash('Secret123', PASSWORD_DEFAULT));

        $groups = new Group($pdo);
        $gid = $groups->create('Hostel Mess', 'Monthly hostel fund', $alice, 'USD', Group::TYPE_MONTHLY, '2026-12-01');

        $members = new GroupMember($pdo);
        $members->add($gid, $alice, GroupMember::ROLE_ADMIN);
        $members->add($gid, $bob, GroupMember::ROLE_MEMBER);
        $members->add($gid, $carol, GroupMember::ROLE_MEMBER);
        $members->deactivate($gid, $carol);

        $gs = new GroupService($groups, $members, $users);
        $audit = new AuditService(new AuditLog($pdo), $gs);
        $notif = new NotificationService(new Notification($pdo), $members);

        return [$alice, $bob, $carol, $eve, $gid, $audit, $notif];
    }

    private function testAuditServiceRecordsAndAuthorizesGroupFeed(PDO $pdo): void
    {
        [$alice, $bob, , $eve, $gid, $audit] = $this->seedGroup($pdo);

        $audit->recordCreate($gid, $alice, AuditLog::ENTITY_DEPOSIT, 10, ['amount' => '100.00'], $bob);
        $audit->recordUpdate($gid, $alice, AuditLog::ENTITY_DEPOSIT, 10, ['amount' => '100.00'], ['amount' => '120.00'], $bob, 'Receipt corrected');
        $audit->recordReverse($gid, $alice, AuditLog::ENTITY_DEPOSIT, 10, ['status' => 'active'], ['status' => 'reversed'], $bob, 'Duplicate deposit');

        $bobFeed = $audit->groupFeed($gid, $bob);
        $this->assertSame(3, count($bobFeed), 'Active member can inspect group audit trail');
        $this->assertSame(AuditLog::ACTION_REVERSE, $bobFeed[0]['action'], 'Latest audit action ordered first');

        $this->assertThrowsStatus(403, fn () => $audit->groupFeed($gid, $eve), 'Outsider blocked from audit trail');
    }

    private function testDepositAndIndividualNotificationsTargetOnlyAffectedMember(PDO $pdo): void
    {
        [$alice, $bob, , , $gid, , $notif] = $this->seedGroup($pdo);

        $notif->notifyDepositChanged($gid, 'Hostel Mess', 'USD', $bob, 1, 'created', 15000, '2026-12-10');
        $notif->notifyDepositChanged($gid, 'Hostel Mess', 'USD', $bob, 1, 'updated', 17500, '2026-12-10');
        $notif->notifyIndividualExpenseChanged($gid, 'Hostel Mess', 'USD', $bob, 5, 'created', 'fine', 2500, 'Late payment fine', '2026-12-10');

        $bobList = $notif->listForUser($bob);
        $aliceList = $notif->listForUser($alice);
        $this->assertSame(3, $bobList['unread_count'], 'Affected member received 3 notifications');
        $this->assertSame(0, $aliceList['unread_count'], 'Unaffected admin receives no member deposit alert');
        $this->assertTrue(str_contains((string) $bobList['items'][0]['message'], '$25.00'), 'Individual charge message contains formatted amount');
    }

    private function testBroadcastNotificationsNotifyActiveMembersAndExcludeInactive(PDO $pdo): void
    {
        [$alice, $bob, $carol, $eve, $gid, , $notif] = $this->seedGroup($pdo);

        $sentExpenses = $notif->notifyGroupExpenseChanged($gid, 'Hostel Mess', 'USD', 8, 'created', 9000, 'Groceries', '2026-12-10', $alice, true);
        $sentReport = $notif->notifyMonthlyReportPublished($gid, 'Hostel Mess', 3, 'December 2026', $alice, true);

        $this->assertSame(1, $sentExpenses, 'Only active member Bob receives group expense broadcast');
        $this->assertSame(1, $sentReport, 'Only active member Bob receives monthly report alert');
        $this->assertSame(2, $notif->unreadCount($bob), 'Bob has 2 unread broadcasts');
        $this->assertSame(0, $notif->unreadCount($alice), 'Acting admin excluded from broadcast noise');
        $this->assertSame(0, $notif->unreadCount($carol), 'Inactive member does not receive broadcast');
        $this->assertSame(0, $notif->unreadCount($eve), 'Outsider does not receive broadcast');
    }

    private function testUserIsolationAndIdorBlockedOnNotificationActions(PDO $pdo): void
    {
        [$alice, $bob, , , $gid, , $notif] = $this->seedGroup($pdo);
        $bobNotifId = $notif->notifyDepositChanged($gid, 'Hostel Mess', 'USD', $bob, 12, 'created', 5000, '2026-12-10');
        $notif->notifyDepositChanged($gid, 'Hostel Mess', 'USD', $bob, 13, 'created', 6000, '2026-12-10');

        // Alice tries to mark Bob's notification read
        $this->assertThrowsStatus(404, fn () => $notif->markRead($bobNotifId, $alice), 'Cross-user markRead rejected with 404');
        $this->assertSame(2, $notif->unreadCount($bob), 'Bob unread count unchanged after IDOR attempt');

        // Bob marks one read, then marks all read
        $afterOne = $notif->markRead($bobNotifId, $bob);
        $this->assertSame(1, $afterOne['unread_count'], 'Bob unread decrements after markRead');

        $afterAll = $notif->markAllRead($bob);
        $this->assertSame(1, $afterAll['marked_count'], 'Remaining notification marked read');
        $this->assertSame(0, $afterAll['unread_count'], 'Unread count reaches zero');
    }

    private function testNotificationControllerApiRequiresAuthAndReturnsExpectedJson(PDO $pdo): void
    {
        [, $bob, , , $gid, , $notif] = $this->seedGroup($pdo);
        $nId = $notif->notifyDepositChanged($gid, 'Hostel Mess', 'USD', $bob, 21, 'created', 8000, '2026-12-10');

        $controller = new NotificationController($notif);

        // Unauthenticated request rejected with 401
        $this->assertThrowsStatus(
            401,
            fn () => $controller->apiIndex(new Request('GET', '/api/notifications', '', [], [], [])),
            'Unauthenticated API notification list rejected'
        );

        // Authenticate as Bob
        Auth::login($bob);

        ob_start();
        $controller->apiIndex(new Request('GET', '/api/notifications', '', ['limit' => '10'], [], []));
        $json = (string) ob_get_clean();

        $decoded = json_decode($json, true);
        $this->assertTrue($decoded['success'] === true, 'API list returns success payload');
        $this->assertSame(1, $decoded['data']['unread_count'], 'API returns unread_count');
        $this->assertSame('/groups/' . $gid, $decoded['data']['items'][0]['group_url'], 'Item contains group URL');
        $this->assertSame('/api/notifications/' . $nId . '/read', $decoded['data']['items'][0]['mark_read_url'], 'Item contains mark read URL');

        ob_start();
        $controller->markRead(new Request('POST', '/api/notifications/' . $nId . '/read', '', [], [], []), (string) $nId);
        $markJson = (string) ob_get_clean();
        $markDecoded = json_decode($markJson, true);
        $this->assertTrue($markDecoded['success'] === true, 'API markRead succeeds');
        $this->assertSame(0, $markDecoded['data']['unread_count'], 'Unread count becomes zero in JSON');
    }

    private function testTransactionRollbackPreventsOrphanedNotifications(PDO $pdo): void
    {
        [$alice, $bob, , , $gid, , $notif] = $this->seedGroup($pdo);

        $caught = false;
        try {
            Database::transaction(function () use ($gid, $bob, $notif): void {
                $notif->notifyDepositChanged($gid, 'Hostel Mess', 'USD', $bob, 99, 'created', 4000, '2026-12-10');
                throw new RuntimeException('Simulated failure during deposit save');
            });
        } catch (RuntimeException) {
            $caught = true;
        }

        $this->assertTrue($caught, 'Simulated failure surfaced');
        $this->assertSame(0, $notif->unreadCount($bob), 'Rolled-back transaction leaves zero orphaned notifications');
    }
}

exit((new NotificationAndAuditTestRunner())->run());
