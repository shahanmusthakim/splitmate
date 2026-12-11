<?php

declare(strict_types=1);

/**
 * Idempotent CLI migration runner for SplitMate.
 *
 * Safely upgrades an existing MySQL 8.0+ or MariaDB 10.4+ database without
 * failing on already-applied columns, indexes, or foreign keys, and preserves
 * all historical user, group, deposit, expense, and membership data.
 *
 * Usage: php database/migrate.php
 */

define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/app/Core/Autoloader.php';
App\Core\Autoloader::register(BASE_PATH . '/app');

App\Core\Logger::init(BASE_PATH . '/storage/logs');
App\Core\Env::load(BASE_PATH . '/.env');
App\Core\Config::load(BASE_PATH . '/config');

$pdo = App\Core\Database::connection();
$dbName = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();

if ($dbName === '') {
    fwrite(STDERR, "No active database selected.\n");
    exit(1);
}

$tableExists = static function (string $table) use ($pdo, $dbName): bool {
    $stmt = $pdo->prepare(
        'SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = :db AND TABLE_NAME = :tbl LIMIT 1'
    );
    $stmt->execute(['db' => $dbName, 'tbl' => $table]);

    return $stmt->fetchColumn() !== false;
};

$columnExists = static function (string $table, string $column) use ($pdo, $dbName): bool {
    $stmt = $pdo->prepare(
        'SELECT 1 FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = :db AND TABLE_NAME = :tbl AND COLUMN_NAME = :col LIMIT 1'
    );
    $stmt->execute(['db' => $dbName, 'tbl' => $table, 'col' => $column]);

    return $stmt->fetchColumn() !== false;
};

$indexExists = static function (string $table, string $index) use ($pdo, $dbName): bool {
    $stmt = $pdo->prepare(
        'SELECT 1 FROM INFORMATION_SCHEMA.STATISTICS WHERE TABLE_SCHEMA = :db AND TABLE_NAME = :tbl AND INDEX_NAME = :idx LIMIT 1'
    );
    $stmt->execute(['db' => $dbName, 'tbl' => $table, 'idx' => $index]);

    return $stmt->fetchColumn() !== false;
};

$fkExists = static function (string $table, string $constraint) use ($pdo, $dbName): bool {
    $stmt = $pdo->prepare(
        'SELECT 1
           FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS
          WHERE CONSTRAINT_SCHEMA = :db
            AND TABLE_NAME = :tbl
            AND CONSTRAINT_NAME = :con
            AND CONSTRAINT_TYPE = \'FOREIGN KEY\'
          LIMIT 1'
    );
    $stmt->execute(['db' => $dbName, 'tbl' => $table, 'con' => $constraint]);

    return $stmt->fetchColumn() !== false;
};

$apply = static function (string $label, string $sql) use ($pdo): void {
    $pdo->exec($sql);
    echo "[OK] {$label}\n";
};

echo "Running SplitMate major upgrade migration on database '{$dbName}'...\n";

// Ensure base prerequisite migration (2026_12_10_group_deposits.sql) is also satisfied
if (!$tableExists('sessions')) {
    $apply('Create sessions table', "
        CREATE TABLE `sessions` (
            `id`            VARCHAR(128) NOT NULL,
            `payload`       MEDIUMTEXT   NOT NULL,
            `last_activity` INT UNSIGNED NOT NULL,
            PRIMARY KEY (`id`),
            INDEX `idx_sessions_last_activity` (`last_activity`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

if (!$tableExists('group_deposits')) {
    $apply('Create baseline group_deposits table', "
        CREATE TABLE `group_deposits` (
            `id`           INT UNSIGNED  NOT NULL AUTO_INCREMENT,
            `group_id`     INT UNSIGNED  NOT NULL,
            `user_id`      INT UNSIGNED  NOT NULL,
            `amount`       DECIMAL(10,2) NOT NULL,
            `note`         VARCHAR(255)  NULL,
            `deposit_date` DATE          NOT NULL,
            `created_by`   INT UNSIGNED  NOT NULL,
            `created_at`   TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            CONSTRAINT `chk_group_deposits_amount_positive` CHECK (`amount` > 0),
            CONSTRAINT `fk_group_deposits_group` FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
            CONSTRAINT `fk_group_deposits_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
            CONSTRAINT `fk_group_deposits_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
            INDEX `idx_group_deposits_group` (`group_id`),
            INDEX `idx_group_deposits_user` (`user_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

// 1. Upgrade `groups`
$groupColumns = [
    'group_type' => "ADD COLUMN `group_type` ENUM('one_time', 'monthly') NOT NULL DEFAULT 'one_time' AFTER `currency_code`",
    'start_date' => "ADD COLUMN `start_date` DATE NULL DEFAULT NULL AFTER `group_type`",
    'end_date'   => "ADD COLUMN `end_date` DATE NULL DEFAULT NULL AFTER `start_date`",
    'status'     => "ADD COLUMN `status` ENUM('active', 'closed') NOT NULL DEFAULT 'active' AFTER `end_date`",
    'closed_at'  => "ADD COLUMN `closed_at` DATETIME NULL DEFAULT NULL AFTER `status`",
    'closed_by'  => "ADD COLUMN `closed_by` INT UNSIGNED NULL DEFAULT NULL AFTER `closed_at`",
];
foreach ($groupColumns as $col => $ddl) {
    if (!$columnExists('groups', $col)) {
        $apply("groups.{$col}", "ALTER TABLE `groups` {$ddl}");
    }
}

$updatedStartDates = $pdo->exec('UPDATE `groups` SET `start_date` = DATE(`created_at`) WHERE `start_date` IS NULL');
if ($updatedStartDates > 0) {
    echo "[OK] Backfilled {$updatedStartDates} group start_date values\n";
}
$apply('Enforce NOT NULL on groups.start_date', 'ALTER TABLE `groups` MODIFY COLUMN `start_date` DATE NOT NULL');

if (!$fkExists('groups', 'fk_groups_closed_by')) {
    $apply('fk_groups_closed_by', 'ALTER TABLE `groups` ADD CONSTRAINT `fk_groups_closed_by` FOREIGN KEY (`closed_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE');
}
if (!$indexExists('groups', 'idx_groups_type_status')) {
    $apply('idx_groups_type_status', 'ALTER TABLE `groups` ADD INDEX `idx_groups_type_status` (`group_type`, `status`)');
}

// 2. Create `membership_history` and `financial_periods`
if (!$tableExists('membership_history')) {
    $apply('Create membership_history table', "
        CREATE TABLE `membership_history` (
            `id`             INT UNSIGNED            NOT NULL AUTO_INCREMENT,
            `group_id`       INT UNSIGNED            NOT NULL,
            `user_id`        INT UNSIGNED            NOT NULL,
            `role`           ENUM('admin', 'member') NOT NULL DEFAULT 'member',
            `effective_from` DATE                    NOT NULL,
            `effective_to`   DATE                    NULL DEFAULT NULL,
            `added_by`       INT UNSIGNED            NULL DEFAULT NULL,
            `removed_by`     INT UNSIGNED            NULL DEFAULT NULL,
            `note`           VARCHAR(255)            NULL DEFAULT NULL,
            `created_at`     TIMESTAMP               NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            CONSTRAINT `chk_membership_history_dates` CHECK (`effective_to` IS NULL OR `effective_to` >= `effective_from`),
            CONSTRAINT `fk_membership_history_group` FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
            CONSTRAINT `fk_membership_history_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
            CONSTRAINT `fk_membership_history_added_by` FOREIGN KEY (`added_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
            CONSTRAINT `fk_membership_history_removed_by` FOREIGN KEY (`removed_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
            INDEX `idx_membership_history_eligibility` (`group_id`, `effective_from`, `effective_to`),
            INDEX `idx_membership_history_group_user` (`group_id`, `user_id`, `effective_from`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

if (!$tableExists('financial_periods')) {
    $apply('Create financial_periods table', "
        CREATE TABLE `financial_periods` (
            `id`           INT UNSIGNED           NOT NULL AUTO_INCREMENT,
            `group_id`     INT UNSIGNED           NOT NULL,
            `period_key`   CHAR(7)                NOT NULL,
            `label`        VARCHAR(100)           NOT NULL,
            `start_date`   DATE                   NOT NULL,
            `end_date`     DATE                   NOT NULL,
            `status`       ENUM('open', 'closed') NOT NULL DEFAULT 'open',
            `published_at` DATETIME               NULL DEFAULT NULL,
            `published_by` INT UNSIGNED           NULL DEFAULT NULL,
            `closed_at`    DATETIME               NULL DEFAULT NULL,
            `closed_by`    INT UNSIGNED           NULL DEFAULT NULL,
            `created_by`   INT UNSIGNED           NOT NULL,
            `created_at`   TIMESTAMP              NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uk_financial_periods_group_key` (`group_id`, `period_key`),
            CONSTRAINT `chk_financial_periods_dates` CHECK (`end_date` >= `start_date`),
            CONSTRAINT `fk_financial_periods_group` FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
            CONSTRAINT `fk_financial_periods_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
            CONSTRAINT `fk_financial_periods_published_by` FOREIGN KEY (`published_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
            CONSTRAINT `fk_financial_periods_closed_by` FOREIGN KEY (`closed_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
            INDEX `idx_financial_periods_group_dates` (`group_id`, `start_date`, `end_date`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

// 3. Extend `expenses`
$expenseColumns = [
    'financial_period_id' => 'ADD COLUMN `financial_period_id` INT UNSIGNED NULL DEFAULT NULL AFTER `paid_by`',
    'category'            => "ADD COLUMN `category` VARCHAR(50) NOT NULL DEFAULT 'other' AFTER `financial_period_id`",
    'status'              => "ADD COLUMN `status` ENUM('active', 'reversed') NOT NULL DEFAULT 'active' AFTER `expense_date`",
    'updated_by'          => 'ADD COLUMN `updated_by` INT UNSIGNED NULL DEFAULT NULL AFTER `created_at`',
    'updated_at'          => 'ADD COLUMN `updated_at` DATETIME NULL DEFAULT NULL AFTER `updated_by`',
    'reversed_by'         => 'ADD COLUMN `reversed_by` INT UNSIGNED NULL DEFAULT NULL AFTER `updated_at`',
    'reversed_at'         => 'ADD COLUMN `reversed_at` DATETIME NULL DEFAULT NULL AFTER `reversed_by`',
    'reversal_reason'     => 'ADD COLUMN `reversal_reason` VARCHAR(255) NULL DEFAULT NULL AFTER `reversed_at`',
];
foreach ($expenseColumns as $col => $ddl) {
    if (!$columnExists('expenses', $col)) {
        $apply("expenses.{$col}", "ALTER TABLE `expenses` {$ddl}");
    }
}
if (!$fkExists('expenses', 'fk_expenses_period')) {
    $apply('fk_expenses_period', 'ALTER TABLE `expenses` ADD CONSTRAINT `fk_expenses_period` FOREIGN KEY (`financial_period_id`) REFERENCES `financial_periods` (`id`) ON DELETE SET NULL ON UPDATE CASCADE');
}
if (!$fkExists('expenses', 'fk_expenses_updated_by')) {
    $apply('fk_expenses_updated_by', 'ALTER TABLE `expenses` ADD CONSTRAINT `fk_expenses_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE');
}
if (!$fkExists('expenses', 'fk_expenses_reversed_by')) {
    $apply('fk_expenses_reversed_by', 'ALTER TABLE `expenses` ADD CONSTRAINT `fk_expenses_reversed_by` FOREIGN KEY (`reversed_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE');
}
if (!$indexExists('expenses', 'idx_expenses_period')) {
    $apply('idx_expenses_period', 'ALTER TABLE `expenses` ADD INDEX `idx_expenses_period` (`financial_period_id`)');
}
if (!$indexExists('expenses', 'idx_expenses_group_status_date')) {
    $apply('idx_expenses_group_status_date', 'ALTER TABLE `expenses` ADD INDEX `idx_expenses_group_status_date` (`group_id`, `status`, `expense_date`)');
}
if (!$indexExists('expenses', 'idx_expenses_category')) {
    $apply('idx_expenses_category', 'ALTER TABLE `expenses` ADD INDEX `idx_expenses_category` (`category`)');
}

// 4. Extend `group_deposits`
$depositColumns = [
    'financial_period_id' => 'ADD COLUMN `financial_period_id` INT UNSIGNED NULL DEFAULT NULL AFTER `user_id`',
    'payment_method'      => 'ADD COLUMN `payment_method` VARCHAR(50) NULL DEFAULT NULL AFTER `amount`',
    'status'              => "ADD COLUMN `status` ENUM('active', 'reversed') NOT NULL DEFAULT 'active' AFTER `deposit_date`",
    'updated_by'          => 'ADD COLUMN `updated_by` INT UNSIGNED NULL DEFAULT NULL AFTER `created_at`',
    'updated_at'          => 'ADD COLUMN `updated_at` DATETIME NULL DEFAULT NULL AFTER `updated_by`',
    'reversed_by'         => 'ADD COLUMN `reversed_by` INT UNSIGNED NULL DEFAULT NULL AFTER `updated_at`',
    'reversed_at'         => 'ADD COLUMN `reversed_at` DATETIME NULL DEFAULT NULL AFTER `reversed_by`',
    'reversal_reason'     => 'ADD COLUMN `reversal_reason` VARCHAR(255) NULL DEFAULT NULL AFTER `reversed_at`',
];
foreach ($depositColumns as $col => $ddl) {
    if (!$columnExists('group_deposits', $col)) {
        $apply("group_deposits.{$col}", "ALTER TABLE `group_deposits` {$ddl}");
    }
}
if (!$fkExists('group_deposits', 'fk_group_deposits_period')) {
    $apply('fk_group_deposits_period', 'ALTER TABLE `group_deposits` ADD CONSTRAINT `fk_group_deposits_period` FOREIGN KEY (`financial_period_id`) REFERENCES `financial_periods` (`id`) ON DELETE SET NULL ON UPDATE CASCADE');
}
if (!$fkExists('group_deposits', 'fk_group_deposits_updated_by')) {
    $apply('fk_group_deposits_updated_by', 'ALTER TABLE `group_deposits` ADD CONSTRAINT `fk_group_deposits_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE');
}
if (!$fkExists('group_deposits', 'fk_group_deposits_reversed_by')) {
    $apply('fk_group_deposits_reversed_by', 'ALTER TABLE `group_deposits` ADD CONSTRAINT `fk_group_deposits_reversed_by` FOREIGN KEY (`reversed_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE');
}
if (!$indexExists('group_deposits', 'idx_group_deposits_period')) {
    $apply('idx_group_deposits_period', 'ALTER TABLE `group_deposits` ADD INDEX `idx_group_deposits_period` (`financial_period_id`)');
}
if (!$indexExists('group_deposits', 'idx_group_deposits_group_status_date')) {
    $apply('idx_group_deposits_group_status_date', 'ALTER TABLE `group_deposits` ADD INDEX `idx_group_deposits_group_status_date` (`group_id`, `status`, `deposit_date`)');
}

// 5. Create `individual_expenses`, `audit_logs`, `notifications`
if (!$tableExists('individual_expenses')) {
    $apply('Create individual_expenses table', "
        CREATE TABLE `individual_expenses` (
            `id`                  INT UNSIGNED                                    NOT NULL AUTO_INCREMENT,
            `group_id`            INT UNSIGNED                                    NOT NULL,
            `user_id`             INT UNSIGNED                                    NOT NULL,
            `financial_period_id` INT UNSIGNED                                    NULL DEFAULT NULL,
            `expense_type`        ENUM('fine', 'penalty', 'extra_bill', 'custom') NOT NULL DEFAULT 'extra_bill',
            `description`         VARCHAR(255)                                    NOT NULL,
            `amount`              DECIMAL(10,2)                                   NOT NULL,
            `expense_date`        DATE                                            NOT NULL,
            `status`              ENUM('active', 'reversed')                      NOT NULL DEFAULT 'active',
            `created_by`          INT UNSIGNED                                    NOT NULL,
            `created_at`          TIMESTAMP                                       NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_by`          INT UNSIGNED                                    NULL DEFAULT NULL,
            `updated_at`          DATETIME                                        NULL DEFAULT NULL,
            `reversed_by`         INT UNSIGNED                                    NULL DEFAULT NULL,
            `reversed_at`         DATETIME                                        NULL DEFAULT NULL,
            `reversal_reason`     VARCHAR(255)                                    NULL DEFAULT NULL,
            PRIMARY KEY (`id`),
            CONSTRAINT `chk_individual_expenses_amount_positive` CHECK (`amount` > 0),
            CONSTRAINT `fk_individual_expenses_group` FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
            CONSTRAINT `fk_individual_expenses_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
            CONSTRAINT `fk_individual_expenses_period` FOREIGN KEY (`financial_period_id`) REFERENCES `financial_periods` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
            CONSTRAINT `fk_individual_expenses_created_by` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
            CONSTRAINT `fk_individual_expenses_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
            CONSTRAINT `fk_individual_expenses_reversed_by` FOREIGN KEY (`reversed_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
            INDEX `idx_individual_expenses_group_user` (`group_id`, `user_id`, `status`),
            INDEX `idx_individual_expenses_group_date` (`group_id`, `expense_date`, `status`),
            INDEX `idx_individual_expenses_period` (`financial_period_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

if (!$tableExists('audit_logs')) {
    $apply('Create audit_logs table', "
        CREATE TABLE `audit_logs` (
            `id`             INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `group_id`       INT UNSIGNED NOT NULL,
            `actor_user_id`  INT UNSIGNED NOT NULL,
            `entity_type`    VARCHAR(40)  NOT NULL,
            `entity_id`      INT UNSIGNED NOT NULL,
            `action`         VARCHAR(40)  NOT NULL,
            `target_user_id` INT UNSIGNED NULL DEFAULT NULL,
            `before_state`   MEDIUMTEXT   NULL,
            `after_state`    MEDIUMTEXT   NULL,
            `reason`         VARCHAR(255) NULL DEFAULT NULL,
            `created_at`     TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            CONSTRAINT `fk_audit_logs_group` FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
            CONSTRAINT `fk_audit_logs_actor` FOREIGN KEY (`actor_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
            CONSTRAINT `fk_audit_logs_target_user` FOREIGN KEY (`target_user_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
            INDEX `idx_audit_logs_group_created` (`group_id`, `created_at`),
            INDEX `idx_audit_logs_entity` (`entity_type`, `entity_id`),
            INDEX `idx_audit_logs_actor` (`actor_user_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

if (!$tableExists('notifications')) {
    $apply('Create notifications table', "
        CREATE TABLE `notifications` (
            `id`                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `user_id`             INT UNSIGNED NOT NULL,
            `group_id`            INT UNSIGNED NOT NULL,
            `notification_type`   VARCHAR(50)  NOT NULL,
            `title`               VARCHAR(140) NOT NULL,
            `message`             VARCHAR(500) NOT NULL,
            `related_entity_type` VARCHAR(40)  NULL DEFAULT NULL,
            `related_entity_id`   INT UNSIGNED NULL DEFAULT NULL,
            `is_read`             TINYINT(1)   NOT NULL DEFAULT 0,
            `read_at`             DATETIME     NULL DEFAULT NULL,
            `created_at`          TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            CONSTRAINT `fk_notifications_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
            CONSTRAINT `fk_notifications_group` FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
            INDEX `idx_notifications_user_read_created` (`user_id`, `is_read`, `created_at`),
            INDEX `idx_notifications_group_created` (`group_id`, `created_at`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
}

// 6. Idempotent Backfill (transactionally updates rows only where needed)
$pdo->beginTransaction();
try {
    $mhCount = $pdo->exec("
        INSERT INTO `membership_history` (
            `group_id`, `user_id`, `role`, `effective_from`, `effective_to`, `added_by`, `note`
        )
        SELECT gm.group_id,
               gm.user_id,
               gm.role,
               DATE(gm.joined_at),
               CASE WHEN gm.status = 'active' THEN NULL ELSE DATE(gm.joined_at) END,
               g.created_by,
               'Initial migration backfill'
          FROM `group_members` gm
          INNER JOIN `groups` g ON g.id = gm.group_id
         WHERE NOT EXISTS (
             SELECT 1
               FROM `membership_history` mh
              WHERE mh.group_id = gm.group_id
                AND mh.user_id = gm.user_id
         )
    ");

    $fpCount = $pdo->exec("
        INSERT INTO `financial_periods` (
            `group_id`, `period_key`, `label`, `start_date`, `end_date`, `status`, `created_by`
        )
        SELECT src.group_id,
               src.period_key,
               DATE_FORMAT(STR_TO_DATE(CONCAT(src.period_key, '-01'), '%Y-%m-%d'), '%M %Y'),
               STR_TO_DATE(CONCAT(src.period_key, '-01'), '%Y-%m-%d'),
               LAST_DAY(STR_TO_DATE(CONCAT(src.period_key, '-01'), '%Y-%m-%d')),
               'open',
               g.created_by
          FROM (
              SELECT id AS group_id, DATE_FORMAT(start_date, '%Y-%m') AS period_key FROM `groups`
              UNION
              SELECT group_id, DATE_FORMAT(expense_date, '%Y-%m') AS period_key FROM `expenses`
              UNION
              SELECT group_id, DATE_FORMAT(deposit_date, '%Y-%m') AS period_key FROM `group_deposits`
          ) src
          INNER JOIN `groups` g ON g.id = src.group_id
         WHERE NOT EXISTS (
             SELECT 1
               FROM `financial_periods` fp
              WHERE fp.group_id = src.group_id
                AND fp.period_key = src.period_key
         )
    ");

    $expLinked = $pdo->exec("
        UPDATE `expenses` e
        INNER JOIN `financial_periods` fp
                ON fp.group_id = e.group_id
               AND fp.period_key = DATE_FORMAT(e.expense_date, '%Y-%m')
           SET e.financial_period_id = fp.id
         WHERE e.financial_period_id IS NULL
    ");

    $depLinked = $pdo->exec("
        UPDATE `group_deposits` d
        INNER JOIN `financial_periods` fp
                ON fp.group_id = d.group_id
               AND fp.period_key = DATE_FORMAT(d.deposit_date, '%Y-%m')
           SET d.financial_period_id = fp.id
         WHERE d.financial_period_id IS NULL
    ");

    $pdo->commit();
    echo "[OK] Backfill complete (membership_history: +{$mhCount}, financial_periods: +{$fpCount}, expenses linked: {$expLinked}, deposits linked: {$depLinked}).\n";
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, "[FAIL] Backfill failed: " . $e->getMessage() . "\n");
    exit(1);
}

// 7. Safely remove settlements table (archive rows first if any non-empty historical rows exist)
if ($tableExists('settlements')) {
    $sCount = (int) $pdo->query('SELECT COUNT(*) FROM `settlements`')->fetchColumn();
    if ($sCount > 0) {
        $pdo->exec('CREATE TABLE IF NOT EXISTS `_archived_settlements` LIKE `settlements`');
        $pdo->exec('INSERT IGNORE INTO `_archived_settlements` SELECT * FROM `settlements`');
        echo "[OK] Archived {$sCount} settlement row(s) into `_archived_settlements`.\n";
    }
    $pdo->exec('DROP TABLE `settlements`');
    echo "[OK] Dropped `settlements` table cleanly.\n";
} else {
    echo "[SKIP] `settlements` table already removed.\n";
}

// 8. Google OAuth 2.0 schema additions (nullable password_hash + oauth_accounts)
$colStmt = $pdo->prepare(
    'SELECT IS_NULLABLE FROM INFORMATION_SCHEMA.COLUMNS
     WHERE TABLE_SCHEMA = :db AND TABLE_NAME = :tbl AND COLUMN_NAME = :col'
);
$colStmt->execute(['db' => $dbName, 'tbl' => 'users', 'col' => 'password_hash']);
if ($colStmt->fetchColumn() === 'NO') {
    $pdo->exec('ALTER TABLE `users` MODIFY COLUMN `password_hash` VARCHAR(255) NULL DEFAULT NULL');
    echo "[OK] Altered `users.password_hash` to allow NULL for OAuth accounts.\n";
} else {
    echo "[SKIP] `users.password_hash` already allows NULL.\n";
}

if (!$tableExists('oauth_accounts')) {
    $pdo->exec(
        "CREATE TABLE `oauth_accounts` (
            `id`               INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `user_id`          INT UNSIGNED NOT NULL,
            `provider`         VARCHAR(32)  NOT NULL DEFAULT 'google',
            `provider_user_id` VARCHAR(255) NOT NULL,
            `provider_email`   VARCHAR(255) NOT NULL,
            `created_at`       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at`       TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uk_oauth_provider_user` (`provider`, `provider_user_id`),
            UNIQUE KEY `uk_oauth_user_provider` (`user_id`, `provider`),
            INDEX `idx_oauth_user_id` (`user_id`),
            CONSTRAINT `fk_oauth_accounts_user`
                FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
                ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    echo "[OK] Created `oauth_accounts` table.\n";
} else {
    echo "[SKIP] `oauth_accounts` table already exists.\n";
}

echo "Migration finished successfully.\n";
