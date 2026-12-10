-- ============================================================
-- SplitMate Major Upgrade Migration
-- Group Types, Financial Periods, Membership History, Deposits
-- & Expenses Audit/Reversal, Individual Expenses, Audit Logs,
-- and In-App Notifications.
--
-- Non-destructive upgrade for MySQL 8.0+ and MariaDB 10.4+.
-- For idempotent repeated runs (recommended), execute:
--   php database/migrate.php
-- ============================================================

-- 1. Extend groups with group_type, lifecycle dates, and close tracking
ALTER TABLE `groups`
    ADD COLUMN `group_type` ENUM('one_time', 'monthly') NOT NULL DEFAULT 'one_time' AFTER `currency_code`,
    ADD COLUMN `start_date` DATE NULL DEFAULT NULL AFTER `group_type`,
    ADD COLUMN `end_date` DATE NULL DEFAULT NULL AFTER `start_date`,
    ADD COLUMN `status` ENUM('active', 'closed') NOT NULL DEFAULT 'active' AFTER `end_date`,
    ADD COLUMN `closed_at` DATETIME NULL DEFAULT NULL AFTER `status`,
    ADD COLUMN `closed_by` INT UNSIGNED NULL DEFAULT NULL AFTER `closed_at`,
    ADD CONSTRAINT `fk_groups_closed_by`
        FOREIGN KEY (`closed_by`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    ADD INDEX `idx_groups_type_status` (`group_type`, `status`);

UPDATE `groups`
   SET `start_date` = DATE(`created_at`)
 WHERE `start_date` IS NULL;

ALTER TABLE `groups`
    MODIFY COLUMN `start_date` DATE NOT NULL;

-- 2. Create new supporting tables
CREATE TABLE IF NOT EXISTS `membership_history` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `financial_periods` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Extend expenses and group_deposits with financial period, metadata, and soft-reversal audit fields
ALTER TABLE `expenses`
    ADD COLUMN `financial_period_id` INT UNSIGNED NULL DEFAULT NULL AFTER `paid_by`,
    ADD COLUMN `category` VARCHAR(50) NOT NULL DEFAULT 'other' AFTER `financial_period_id`,
    ADD COLUMN `status` ENUM('active', 'reversed') NOT NULL DEFAULT 'active' AFTER `expense_date`,
    ADD COLUMN `updated_by` INT UNSIGNED NULL DEFAULT NULL AFTER `created_at`,
    ADD COLUMN `updated_at` DATETIME NULL DEFAULT NULL AFTER `updated_by`,
    ADD COLUMN `reversed_by` INT UNSIGNED NULL DEFAULT NULL AFTER `updated_at`,
    ADD COLUMN `reversed_at` DATETIME NULL DEFAULT NULL AFTER `reversed_by`,
    ADD COLUMN `reversal_reason` VARCHAR(255) NULL DEFAULT NULL AFTER `reversed_at`,
    ADD CONSTRAINT `fk_expenses_period` FOREIGN KEY (`financial_period_id`) REFERENCES `financial_periods` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    ADD CONSTRAINT `fk_expenses_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    ADD CONSTRAINT `fk_expenses_reversed_by` FOREIGN KEY (`reversed_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    ADD INDEX `idx_expenses_period` (`financial_period_id`),
    ADD INDEX `idx_expenses_group_status_date` (`group_id`, `status`, `expense_date`),
    ADD INDEX `idx_expenses_category` (`category`);

ALTER TABLE `group_deposits`
    ADD COLUMN `financial_period_id` INT UNSIGNED NULL DEFAULT NULL AFTER `user_id`,
    ADD COLUMN `payment_method` VARCHAR(50) NULL DEFAULT NULL AFTER `amount`,
    ADD COLUMN `status` ENUM('active', 'reversed') NOT NULL DEFAULT 'active' AFTER `deposit_date`,
    ADD COLUMN `updated_by` INT UNSIGNED NULL DEFAULT NULL AFTER `created_at`,
    ADD COLUMN `updated_at` DATETIME NULL DEFAULT NULL AFTER `updated_by`,
    ADD COLUMN `reversed_by` INT UNSIGNED NULL DEFAULT NULL AFTER `updated_at`,
    ADD COLUMN `reversed_at` DATETIME NULL DEFAULT NULL AFTER `reversed_by`,
    ADD COLUMN `reversal_reason` VARCHAR(255) NULL DEFAULT NULL AFTER `reversed_at`,
    ADD CONSTRAINT `fk_group_deposits_period` FOREIGN KEY (`financial_period_id`) REFERENCES `financial_periods` (`id`) ON DELETE SET NULL ON UPDATE CASCADE,
    ADD CONSTRAINT `fk_group_deposits_updated_by` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    ADD CONSTRAINT `fk_group_deposits_reversed_by` FOREIGN KEY (`reversed_by`) REFERENCES `users` (`id`) ON DELETE RESTRICT ON UPDATE CASCADE,
    ADD INDEX `idx_group_deposits_period` (`financial_period_id`),
    ADD INDEX `idx_group_deposits_group_status_date` (`group_id`, `status`, `deposit_date`);

CREATE TABLE IF NOT EXISTS `individual_expenses` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `audit_logs` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `notifications` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Idempotent Backfill for existing SplitMate data
-- 4a. Seed membership_history for every existing group_members row if absent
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
 );

-- 4b. Seed financial_periods for all months referenced by groups, expenses, or deposits
INSERT INTO `financial_periods` (
    `group_id`, `period_key`, `label`, `start_date`, `end_date`, `status`, `created_by`
)
SELECT src.group_id,
       src.period_key,
       DATE_FORMAT(STR_TO_DATE(CONCAT(src.period_key, '-01'), '%Y-%m-%d'), '%M %Y') AS label,
       STR_TO_DATE(CONCAT(src.period_key, '-01'), '%Y-%m-%d') AS start_date,
       LAST_DAY(STR_TO_DATE(CONCAT(src.period_key, '-01'), '%Y-%m-%d')) AS end_date,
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
 );

-- 4c. Link existing expenses and deposits to their matching financial period
UPDATE `expenses` e
INNER JOIN `financial_periods` fp
        ON fp.group_id = e.group_id
       AND fp.period_key = DATE_FORMAT(e.expense_date, '%Y-%m')
   SET e.financial_period_id = fp.id
 WHERE e.financial_period_id IS NULL;

UPDATE `group_deposits` d
INNER JOIN `financial_periods` fp
        ON fp.group_id = d.group_id
       AND fp.period_key = DATE_FORMAT(d.deposit_date, '%Y-%m')
   SET d.financial_period_id = fp.id
 WHERE d.financial_period_id IS NULL;
