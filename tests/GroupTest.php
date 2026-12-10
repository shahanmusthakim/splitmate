<?php

declare(strict_types=1);

/**
 * Automated tests for Phase 6 Group Management, Roles & Permissions.
 *
 * Uses an isolated in-memory SQLite PDO instance matching database/schema.sql
 * so tests run safely without modifying the local MySQL database.
 *
 * Run: php tests/GroupTest.php
 */

define('SPLITMATE_TESTING', true);
define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/app/Core/Autoloader.php';
App\Core\Autoloader::register(BASE_PATH . '/app');

use App\Controllers\GroupController;
use App\Core\Auth;
use App\Core\Database;
use App\Core\HttpException;
use App\Core\Request;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\User;
use App\Services\GroupService;

if (!isset($_SESSION)) {
    $_SESSION = [];
}

final class GroupTestRunner
{
    private int $passed = 0;
    private int $failed = 0;

    public function run(): int
    {
        $tests = [
            'testCreatorBecomesAdminAndGroupAppearsInList',
            'testGroupValidationRejectsInvalidInput',
            'testNonMemberCannotViewGroupDetails',
            'testNonExistentAndInvalidGroupIdReturn404',
            'testOnlyAdminCanAddMemberAndDuplicateIsPrevented',
            'testAddUnknownEmailFailsGracefully',
            'testNonAdminCannotManageOrDeleteGroup',
            'testCannotRemoveOrDemoteLastAdmin',
            'testLeaveAndRemovePreserveFinancialHistoryAndReactivateSafely',
            'testDeleteGroupRequiresExactNameAndCascades',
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
                amount DECIMAL(10,2) NOT NULL,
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
                FOREIGN KEY (financial_period_id) REFERENCES financial_periods(id) ON DELETE SET NULL
            )'
        );

        $pdo->exec(
            'CREATE TABLE settlements (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                group_id INTEGER NOT NULL,
                paid_by INTEGER NOT NULL,
                paid_to INTEGER NOT NULL,
                amount DECIMAL(10,2) NOT NULL,
                settlement_date DATE NOT NULL,
                created_by INTEGER NOT NULL,
                FOREIGN KEY (group_id) REFERENCES `groups`(id) ON DELETE CASCADE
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

    private function makeService(PDO $pdo): GroupService
    {
        return new GroupService(new Group($pdo), new GroupMember($pdo), new User($pdo));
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

    private function testCreatorBecomesAdminAndGroupAppearsInList(PDO $pdo): void
    {
        $aliceId = $this->createUser($pdo, 'Alice Johnson', 'alice@example.com');
        $service = $this->makeService($pdo);

        $res = $service->create($aliceId, [
            'name'          => 'Apartment 4B',
            'description'   => 'Shared rent and groceries',
            'currency_code' => 'USD',
        ]);

        $this->assertTrue($res['success'], 'Group creation should succeed');
        $groupId = (int) $res['group_id'];

        $list = $service->listForUser($aliceId);
        $this->assertSame(1, count($list), 'Creator should see 1 group');
        $this->assertSame('Apartment 4B', $list[0]['name'], 'Group name should match');
        $this->assertSame('admin', $list[0]['role'], 'Creator must automatically become admin');
        $this->assertSame(1, (int) $list[0]['member_count'], 'Initial member count is 1');

        $details = $service->details($groupId, $aliceId);
        $this->assertSame('admin', $details['membership']['role'], 'Membership role is admin');
    }

    private function testGroupValidationRejectsInvalidInput(PDO $pdo): void
    {
        $aliceId = $this->createUser($pdo, 'Alice Johnson', 'alice@example.com');
        $service = $this->makeService($pdo);

        $short = $service->create($aliceId, ['name' => 'A', 'currency_code' => 'USD']);
        $this->assertTrue(!$short['success'] && isset($short['errors']['name']), 'Short group name rejected');

        $badCurrency = $service->create($aliceId, ['name' => 'Valid Name', 'currency_code' => 'XYZ']);
        $this->assertTrue(!$badCurrency['success'] && isset($badCurrency['errors']['currency_code']), 'Unsupported currency rejected');

        $longDesc = $service->create($aliceId, [
            'name'          => 'Valid Name',
            'description'   => str_repeat('x', 501),
            'currency_code' => 'USD',
        ]);
        $this->assertTrue(!$longDesc['success'] && isset($longDesc['errors']['description']), 'Description > 500 chars rejected');
    }

    private function testNonMemberCannotViewGroupDetails(PDO $pdo): void
    {
        $aliceId = $this->createUser($pdo, 'Alice Johnson', 'alice@example.com');
        $outsiderId = $this->createUser($pdo, 'Eve Outsider', 'eve@example.com');
        $service = $this->makeService($pdo);

        $res = $service->create($aliceId, ['name' => 'Secret Group', 'currency_code' => 'USD']);
        $groupId = (int) $res['group_id'];

        $this->assertSame([], $service->listForUser($outsiderId), 'Outsider must not see group in list');

        $this->assertThrowsStatus(
            403,
            fn () => $service->details($groupId, $outsiderId),
            'Non-member viewing group details by ID must throw 403'
        );
    }

    private function testNonExistentAndInvalidGroupIdReturn404(PDO $pdo): void
    {
        $aliceId = $this->createUser($pdo, 'Alice Johnson', 'alice@example.com');
        $service = $this->makeService($pdo);

        $this->assertThrowsStatus(
            404,
            fn () => $service->details(9999, $aliceId),
            'Missing group ID must throw 404'
        );

        Auth::login($aliceId);
        $controller = new GroupController($service);
        $request = new Request('GET', '/groups/abc', '', [], [], []);

        $this->assertThrowsStatus(
            404,
            fn () => $controller->show($request, 'abc'),
            'Non-numeric group ID in URL must throw 404'
        );
    }

    private function testOnlyAdminCanAddMemberAndDuplicateIsPrevented(PDO $pdo): void
    {
        $aliceId = $this->createUser($pdo, 'Alice Johnson', 'alice@example.com');
        $bobId = $this->createUser($pdo, 'Bob Smith', 'bob@example.com');
        $charlieId = $this->createUser($pdo, 'Charlie Davis', 'charlie@example.com');
        $service = $this->makeService($pdo);

        $groupId = (int) $service->create($aliceId, ['name' => 'Roommates', 'currency_code' => 'USD'])['group_id'];

        $addBob = $service->addMember($groupId, $aliceId, 'BOB@example.com');
        $this->assertTrue($addBob['success'], 'Admin can add registered user');
        $this->assertSame('member', $addBob['member']['role'], 'Added user starts as member');

        $dup = $service->addMember($groupId, $aliceId, 'bob@example.com');
        $this->assertTrue(!$dup['success'], 'Duplicate membership must fail');
        $this->assertSame(409, $dup['status'], 'Duplicate membership returns 409');

        $this->assertThrowsStatus(
            403,
            fn () => $service->addMember($groupId, $bobId, 'charlie@example.com'),
            'Regular member must not be able to add another member'
        );
    }

    private function testAddUnknownEmailFailsGracefully(PDO $pdo): void
    {
        $aliceId = $this->createUser($pdo, 'Alice Johnson', 'alice@example.com');
        $service = $this->makeService($pdo);
        $groupId = (int) $service->create($aliceId, ['name' => 'Roommates', 'currency_code' => 'USD'])['group_id'];

        $res = $service->addMember($groupId, $aliceId, 'nobody@example.com');
        $this->assertTrue(!$res['success'], 'Unknown email must fail');
        $this->assertSame(404, $res['status'], 'Unknown email returns 404');
        $this->assertTrue(isset($res['errors']['email']), 'Email field error should be returned');
    }

    private function testNonAdminCannotManageOrDeleteGroup(PDO $pdo): void
    {
        $aliceId = $this->createUser($pdo, 'Alice Johnson', 'alice@example.com');
        $bobId = $this->createUser($pdo, 'Bob Smith', 'bob@example.com');
        $charlieId = $this->createUser($pdo, 'Charlie Davis', 'charlie@example.com');
        $service = $this->makeService($pdo);

        $groupId = (int) $service->create($aliceId, ['name' => 'Trip', 'currency_code' => 'USD'])['group_id'];
        $service->addMember($groupId, $aliceId, 'bob@example.com');
        $service->addMember($groupId, $aliceId, 'charlie@example.com');

        $this->assertThrowsStatus(
            403,
            fn () => $service->update($groupId, $bobId, ['name' => 'Hacked']),
            'Non-admin cannot update group'
        );
        $this->assertThrowsStatus(
            403,
            fn () => $service->removeMember($groupId, $bobId, $charlieId),
            'Non-admin cannot remove members'
        );
        $this->assertThrowsStatus(
            403,
            fn () => $service->changeRole($groupId, $bobId, $bobId, 'admin'),
            'Non-admin cannot promote themselves'
        );
        $this->assertThrowsStatus(
            403,
            fn () => $service->delete($groupId, $bobId, 'Trip'),
            'Non-admin cannot delete group'
        );
    }

    private function testCannotRemoveOrDemoteLastAdmin(PDO $pdo): void
    {
        $aliceId = $this->createUser($pdo, 'Alice Johnson', 'alice@example.com');
        $bobId = $this->createUser($pdo, 'Bob Smith', 'bob@example.com');
        $service = $this->makeService($pdo);

        $groupId = (int) $service->create($aliceId, ['name' => 'Apartment 4B', 'currency_code' => 'USD'])['group_id'];
        $service->addMember($groupId, $aliceId, 'bob@example.com');

        // Last admin cannot demote themselves or leave.
        $demote = $service->changeRole($groupId, $aliceId, $aliceId, 'member');
        $this->assertTrue(!$demote['success'], 'Last admin cannot be demoted');

        $leaveSoloAdmin = $service->leave($groupId, $aliceId);
        $this->assertTrue(!$leaveSoloAdmin['success'], 'Last admin cannot leave while other members exist');

        // Promote Bob -> now Alice can leave or be demoted safely.
        $promote = $service->changeRole($groupId, $aliceId, $bobId, 'admin');
        $this->assertTrue($promote['success'], 'Admin can promote Bob to admin');

        $leaveOk = $service->leave($groupId, $aliceId);
        $this->assertTrue($leaveOk['success'], 'Admin can leave once another admin exists');
    }

    private function testLeaveAndRemovePreserveFinancialHistoryAndReactivateSafely(PDO $pdo): void
    {
        $aliceId = $this->createUser($pdo, 'Alice Johnson', 'alice@example.com');
        $bobId = $this->createUser($pdo, 'Bob Smith', 'bob@example.com');
        $service = $this->makeService($pdo);

        $groupId = (int) $service->create($aliceId, ['name' => 'Apartment 4B', 'currency_code' => 'USD'])['group_id'];
        $service->addMember($groupId, $aliceId, 'bob@example.com');

        // Insert historical expense and settlement referencing Bob.
        $pdo->prepare('INSERT INTO expenses (group_id, paid_by, description, amount, expense_date, created_by) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$groupId, $bobId, 'Groceries', 50.00, '2026-11-29', $bobId]);
        $pdo->prepare('INSERT INTO settlements (group_id, paid_by, paid_to, amount, settlement_date, created_by) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$groupId, $aliceId, $bobId, 25.00, '2026-11-29', $aliceId]);

        $leave = $service->leave($groupId, $bobId);
        $this->assertTrue($leave['success'], 'Regular member can leave group');

        // Bob loses access after leaving.
        $this->assertThrowsStatus(
            403,
            fn () => $service->details($groupId, $bobId),
            'Inactive member must lose access to group details'
        );

        // Historical financial rows remain intact.
        $expenseCount = (int) $pdo->query("SELECT COUNT(*) FROM expenses WHERE group_id = {$groupId}")->fetchColumn();
        $settlementCount = (int) $pdo->query("SELECT COUNT(*) FROM settlements WHERE group_id = {$groupId}")->fetchColumn();
        $this->assertSame(1, $expenseCount, 'Expense history preserved when member leaves');
        $this->assertSame(1, $settlementCount, 'Settlement history preserved when member leaves');

        // Re-adding Bob reactivates the existing row without duplicate key error.
        $readd = $service->addMember($groupId, $aliceId, 'bob@example.com');
        $this->assertTrue($readd['success'], 'Former member can be re-added cleanly');
        $details = $service->details($groupId, $bobId);
        $this->assertSame(2, count($details['members']), 'Group has 2 active members again');
    }

    private function testDeleteGroupRequiresExactNameAndCascades(PDO $pdo): void
    {
        $aliceId = $this->createUser($pdo, 'Alice Johnson', 'alice@example.com');
        $service = $this->makeService($pdo);

        $groupId = (int) $service->create($aliceId, ['name' => 'Trip 2026', 'currency_code' => 'USD'])['group_id'];

        $wrongConfirm = $service->delete($groupId, $aliceId, 'Wrong Name');
        $this->assertTrue(!$wrongConfirm['success'] && isset($wrongConfirm['errors']['confirm_name']), 'Wrong confirmation name rejected');

        $ok = $service->delete($groupId, $aliceId, 'Trip 2026');
        $this->assertTrue($ok['success'], 'Exact name deletes group');

        $this->assertThrowsStatus(
            404,
            fn () => $service->details($groupId, $aliceId),
            'Deleted group is no longer accessible'
        );
    }
}

exit((new GroupTestRunner())->run());
