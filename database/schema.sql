-- ============================================================
-- SplitMate — Database Schema
-- Group Deposit, Expense, Individual Charge & Fund Management
-- ============================================================
-- Engine:  InnoDB (required for foreign keys and transactions)
-- Charset: utf8mb4 (full Unicode support)
-- ============================================================

-- Drop existing tables in reverse dependency order
DROP TABLE IF EXISTS `notifications`;
DROP TABLE IF EXISTS `audit_logs`;
DROP TABLE IF EXISTS `individual_expenses`;
DROP TABLE IF EXISTS `group_deposits`;
DROP TABLE IF EXISTS `settlements`;
DROP TABLE IF EXISTS `expense_splits`;
DROP TABLE IF EXISTS `expenses`;
DROP TABLE IF EXISTS `membership_history`;
DROP TABLE IF EXISTS `financial_periods`;
DROP TABLE IF EXISTS `group_members`;
DROP TABLE IF EXISTS `groups`;
DROP TABLE IF EXISTS `sessions`;
DROP TABLE IF EXISTS `users`;

-- ============================================================
-- 1. USERS
-- Stores registered user accounts.
-- ============================================================
CREATE TABLE `users` (
    `id`            INT UNSIGNED    NOT NULL AUTO_INCREMENT,
    `full_name`     VARCHAR(100)    NOT NULL,
    `email`         VARCHAR(255)    NOT NULL,
    `password_hash` VARCHAR(255)    NOT NULL,
    `created_at`    TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`    TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_users_email` (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 2. GROUPS
-- Stores expense groups.
-- Note: "groups" is a MySQL reserved word, so backticks are
-- required in all queries referencing this table.
-- ============================================================
CREATE TABLE `groups` (
    `id`            INT UNSIGNED                NOT NULL AUTO_INCREMENT,
    `name`          VARCHAR(100)                NOT NULL,
    `description`   VARCHAR(500)                NULL DEFAULT NULL,
    `created_by`    INT UNSIGNED                NOT NULL,
    `currency_code` CHAR(3)                     NOT NULL DEFAULT 'USD',
    `group_type`    ENUM('one_time', 'monthly') NOT NULL DEFAULT 'one_time',
    `start_date`    DATE                        NOT NULL,
    `end_date`      DATE                        NULL DEFAULT NULL,
    `status`        ENUM('active', 'closed')    NOT NULL DEFAULT 'active',
    `closed_at`     DATETIME                    NULL DEFAULT NULL,
    `closed_by`     INT UNSIGNED                NULL DEFAULT NULL,
    `created_at`    TIMESTAMP                   NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (`id`),

    CONSTRAINT `chk_groups_dates`
        CHECK (`end_date` IS NULL OR `end_date` >= `start_date`),

    -- The user who created this group must exist.
    -- RESTRICT: cannot delete a user who owns groups.
    CONSTRAINT `fk_groups_created_by`
        FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    CONSTRAINT `fk_groups_closed_by`
        FOREIGN KEY (`closed_by`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    INDEX `idx_groups_type_status` (`group_type`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 3. GROUP_MEMBERS
-- Links users to groups with a role (admin or member).
-- ============================================================
CREATE TABLE `group_members` (
    `id`        INT UNSIGNED                NOT NULL AUTO_INCREMENT,
    `group_id`  INT UNSIGNED                NOT NULL,
    `user_id`   INT UNSIGNED                NOT NULL,
    `role`      ENUM('admin', 'member')     NOT NULL DEFAULT 'member',
    `status`    ENUM('active', 'inactive')  NOT NULL DEFAULT 'active',
    `joined_at` TIMESTAMP                   NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (`id`),

    -- Each user can appear only once per group.
    UNIQUE KEY `uk_group_members_group_user` (`group_id`, `user_id`),

    -- Deleting a group removes all memberships (BR-09).
    CONSTRAINT `fk_group_members_group`
        FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE,

    -- Cannot delete a user who is a member of any group.
    CONSTRAINT `fk_group_members_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    -- Index for "find all groups a user belongs to".
    INDEX `idx_group_members_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 3B. MEMBERSHIP_HISTORY
-- Tracks effective membership date intervals for late-joiner
-- expense eligibility and historical stints.
-- ============================================================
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

    CONSTRAINT `chk_membership_history_dates`
        CHECK (`effective_to` IS NULL OR `effective_to` >= `effective_from`),

    CONSTRAINT `fk_membership_history_group`
        FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE,

    CONSTRAINT `fk_membership_history_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    CONSTRAINT `fk_membership_history_added_by`
        FOREIGN KEY (`added_by`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    CONSTRAINT `fk_membership_history_removed_by`
        FOREIGN KEY (`removed_by`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    INDEX `idx_membership_history_eligibility` (`group_id`, `effective_from`, `effective_to`),
    INDEX `idx_membership_history_group_user` (`group_id`, `user_id`, `effective_from`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 3C. FINANCIAL_PERIODS
-- Monthly or lifecycle financial periods per group.
-- ============================================================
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

    CONSTRAINT `chk_financial_periods_dates`
        CHECK (`end_date` >= `start_date`),

    CONSTRAINT `fk_financial_periods_group`
        FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE,

    CONSTRAINT `fk_financial_periods_created_by`
        FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    CONSTRAINT `fk_financial_periods_published_by`
        FOREIGN KEY (`published_by`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    CONSTRAINT `fk_financial_periods_closed_by`
        FOREIGN KEY (`closed_by`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    INDEX `idx_financial_periods_group_dates` (`group_id`, `start_date`, `end_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 4. EXPENSES
-- Stores each shared expense recorded in a group.
-- ============================================================
CREATE TABLE `expenses` (
    `id`                  INT UNSIGNED               NOT NULL AUTO_INCREMENT,
    `group_id`            INT UNSIGNED               NOT NULL,
    `paid_by`             INT UNSIGNED               NULL,
    `financial_period_id` INT UNSIGNED               NULL DEFAULT NULL,
    `category`            VARCHAR(50)                NOT NULL DEFAULT 'other',
    `description`         VARCHAR(255)               NOT NULL,
    `amount`              DECIMAL(10,2)              NOT NULL,
    `expense_date`        DATE                       NOT NULL,
    `status`              ENUM('active', 'reversed') NOT NULL DEFAULT 'active',
    `created_by`          INT UNSIGNED               NOT NULL,
    `created_at`          TIMESTAMP                  NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_by`          INT UNSIGNED               NULL DEFAULT NULL,
    `updated_at`          DATETIME                   NULL DEFAULT NULL,
    `reversed_by`         INT UNSIGNED               NULL DEFAULT NULL,
    `reversed_at`         DATETIME                   NULL DEFAULT NULL,
    `reversal_reason`     VARCHAR(255)               NULL DEFAULT NULL,

    PRIMARY KEY (`id`),

    -- Amount must be positive.
    CONSTRAINT `chk_expenses_amount_positive`
        CHECK (`amount` > 0),

    -- Deleting a group removes all its expenses (BR-09).
    CONSTRAINT `fk_expenses_group`
        FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE,

    -- The payer must be a valid user. RESTRICT prevents deletion.
    CONSTRAINT `fk_expenses_paid_by`
        FOREIGN KEY (`paid_by`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    CONSTRAINT `fk_expenses_period`
        FOREIGN KEY (`financial_period_id`) REFERENCES `financial_periods` (`id`)
        ON DELETE SET NULL
        ON UPDATE CASCADE,

    -- The creator must be a valid user. RESTRICT prevents deletion.
    CONSTRAINT `fk_expenses_created_by`
        FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    CONSTRAINT `fk_expenses_updated_by`
        FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    CONSTRAINT `fk_expenses_reversed_by`
        FOREIGN KEY (`reversed_by`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    -- Index for "find all expenses in a group".
    INDEX `idx_expenses_group` (`group_id`),

    -- Index for "find all expenses paid by a user".
    INDEX `idx_expenses_paid_by` (`paid_by`),

    INDEX `idx_expenses_period` (`financial_period_id`),
    INDEX `idx_expenses_group_status_date` (`group_id`, `status`, `expense_date`),
    INDEX `idx_expenses_category` (`category`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 5. EXPENSE_SPLITS
-- Stores the calculated share for each participant of an expense.
-- ============================================================
CREATE TABLE `expense_splits` (
    `id`            INT UNSIGNED    NOT NULL AUTO_INCREMENT,
    `expense_id`    INT UNSIGNED    NOT NULL,
    `user_id`       INT UNSIGNED    NOT NULL,
    `amount`        DECIMAL(10,2)   NOT NULL,

    PRIMARY KEY (`id`),

    -- Each user can appear only once per expense.
    UNIQUE KEY `uk_expense_splits_expense_user` (`expense_id`, `user_id`),

    -- Share amount must be positive.
    CONSTRAINT `chk_expense_splits_amount_positive`
        CHECK (`amount` > 0),

    -- Deleting an expense removes all its splits.
    CONSTRAINT `fk_expense_splits_expense`
        FOREIGN KEY (`expense_id`) REFERENCES `expenses` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE,

    -- The participant must be a valid user. RESTRICT prevents deletion.
    CONSTRAINT `fk_expense_splits_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    -- Index for "find all splits for a user" (balance calculation).
    INDEX `idx_expense_splits_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 6. SETTLEMENTS
-- Records payments made between group members to settle debts.
-- ============================================================
CREATE TABLE `settlements` (
    `id`              INT UNSIGNED                        NOT NULL AUTO_INCREMENT,
    `group_id`        INT UNSIGNED                        NOT NULL,
    `paid_by`         INT UNSIGNED                        NOT NULL,
    `paid_to`         INT UNSIGNED                        NOT NULL,
    `amount`          DECIMAL(10,2)                       NOT NULL,
    `settlement_date` DATE                                NOT NULL,
    `created_by`      INT UNSIGNED                        NOT NULL,
    `status`          ENUM('confirmed', 'pending')        NOT NULL DEFAULT 'confirmed',
    `created_at`      TIMESTAMP                           NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (`id`),

    -- Settlement amount must be positive.
    CONSTRAINT `chk_settlements_amount_positive`
        CHECK (`amount` > 0),

    -- Payer and recipient must be different people.
    CONSTRAINT `chk_settlements_different_users`
        CHECK (`paid_by` != `paid_to`),

    -- Deleting a group removes all its settlements (BR-09).
    CONSTRAINT `fk_settlements_group`
        FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE,

    -- The payer must be a valid user.
    CONSTRAINT `fk_settlements_paid_by`
        FOREIGN KEY (`paid_by`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    -- The recipient must be a valid user.
    CONSTRAINT `fk_settlements_paid_to`
        FOREIGN KEY (`paid_to`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    -- The creator must be a valid user.
    CONSTRAINT `fk_settlements_created_by`
        FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    -- Index for "find all settlements in a group".
    INDEX `idx_settlements_group` (`group_id`),

    -- Composite index for balance queries between two users in a group.
    INDEX `idx_settlements_group_users` (`group_id`, `paid_by`, `paid_to`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 7. SESSIONS (Database-backed PHP sessions for serverless/Vercel)
-- ============================================================
CREATE TABLE `sessions` (
    `id`            VARCHAR(128) NOT NULL,
    `payload`       MEDIUMTEXT   NOT NULL,
    `last_activity` INT UNSIGNED NOT NULL,

    PRIMARY KEY (`id`),
    INDEX `idx_sessions_last_activity` (`last_activity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 8. GROUP_DEPOSITS
-- Tracks member deposits into a group's shared balance pool.
-- ============================================================
CREATE TABLE `group_deposits` (
    `id`                  INT UNSIGNED               NOT NULL AUTO_INCREMENT,
    `group_id`            INT UNSIGNED               NOT NULL,
    `user_id`             INT UNSIGNED               NOT NULL,
    `financial_period_id` INT UNSIGNED               NULL DEFAULT NULL,
    `amount`              DECIMAL(10,2)              NOT NULL,
    `payment_method`      VARCHAR(50)                NULL DEFAULT NULL,
    `note`                VARCHAR(255)               NULL,
    `deposit_date`        DATE                       NOT NULL,
    `status`              ENUM('active', 'reversed') NOT NULL DEFAULT 'active',
    `created_by`          INT UNSIGNED               NOT NULL,
    `created_at`          TIMESTAMP                  NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_by`          INT UNSIGNED               NULL DEFAULT NULL,
    `updated_at`          DATETIME                   NULL DEFAULT NULL,
    `reversed_by`         INT UNSIGNED               NULL DEFAULT NULL,
    `reversed_at`         DATETIME                   NULL DEFAULT NULL,
    `reversal_reason`     VARCHAR(255)               NULL DEFAULT NULL,

    PRIMARY KEY (`id`),

    CONSTRAINT `chk_group_deposits_amount_positive`
        CHECK (`amount` > 0),

    CONSTRAINT `fk_group_deposits_group`
        FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE,

    CONSTRAINT `fk_group_deposits_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    CONSTRAINT `fk_group_deposits_period`
        FOREIGN KEY (`financial_period_id`) REFERENCES `financial_periods` (`id`)
        ON DELETE SET NULL
        ON UPDATE CASCADE,

    CONSTRAINT `fk_group_deposits_created_by`
        FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    CONSTRAINT `fk_group_deposits_updated_by`
        FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    CONSTRAINT `fk_group_deposits_reversed_by`
        FOREIGN KEY (`reversed_by`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    INDEX `idx_group_deposits_group` (`group_id`),
    INDEX `idx_group_deposits_user` (`user_id`),
    INDEX `idx_group_deposits_period` (`financial_period_id`),
    INDEX `idx_group_deposits_group_status_date` (`group_id`, `status`, `deposit_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 9. INDIVIDUAL_EXPENSES
-- Member-specific fines, penalties, extra bills, or custom charges.
-- ============================================================
CREATE TABLE `individual_expenses` (
    `id`                  INT UNSIGNED                                     NOT NULL AUTO_INCREMENT,
    `group_id`            INT UNSIGNED                                     NOT NULL,
    `user_id`             INT UNSIGNED                                     NOT NULL,
    `financial_period_id` INT UNSIGNED                                     NULL DEFAULT NULL,
    `expense_type`        ENUM('fine', 'penalty', 'extra_bill', 'custom')  NOT NULL DEFAULT 'extra_bill',
    `description`         VARCHAR(255)                                     NOT NULL,
    `amount`              DECIMAL(10,2)                                    NOT NULL,
    `expense_date`        DATE                                             NOT NULL,
    `status`              ENUM('active', 'reversed')                       NOT NULL DEFAULT 'active',
    `created_by`          INT UNSIGNED                                     NOT NULL,
    `created_at`          TIMESTAMP                                        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_by`          INT UNSIGNED                                     NULL DEFAULT NULL,
    `updated_at`          DATETIME                                         NULL DEFAULT NULL,
    `reversed_by`         INT UNSIGNED                                     NULL DEFAULT NULL,
    `reversed_at`         DATETIME                                         NULL DEFAULT NULL,
    `reversal_reason`     VARCHAR(255)                                     NULL DEFAULT NULL,

    PRIMARY KEY (`id`),

    CONSTRAINT `chk_individual_expenses_amount_positive`
        CHECK (`amount` > 0),

    CONSTRAINT `fk_individual_expenses_group`
        FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE,

    CONSTRAINT `fk_individual_expenses_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    CONSTRAINT `fk_individual_expenses_period`
        FOREIGN KEY (`financial_period_id`) REFERENCES `financial_periods` (`id`)
        ON DELETE SET NULL
        ON UPDATE CASCADE,

    CONSTRAINT `fk_individual_expenses_created_by`
        FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    CONSTRAINT `fk_individual_expenses_updated_by`
        FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    CONSTRAINT `fk_individual_expenses_reversed_by`
        FOREIGN KEY (`reversed_by`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    INDEX `idx_individual_expenses_group_user` (`group_id`, `user_id`, `status`),
    INDEX `idx_individual_expenses_group_date` (`group_id`, `expense_date`, `status`),
    INDEX `idx_individual_expenses_period` (`financial_period_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 10. AUDIT_LOGS
-- Immutable trail of financial edits, reversals, and lifecycle actions.
-- ============================================================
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

    CONSTRAINT `fk_audit_logs_group`
        FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE,

    CONSTRAINT `fk_audit_logs_actor`
        FOREIGN KEY (`actor_user_id`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    CONSTRAINT `fk_audit_logs_target_user`
        FOREIGN KEY (`target_user_id`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    INDEX `idx_audit_logs_group_created` (`group_id`, `created_at`),
    INDEX `idx_audit_logs_entity` (`entity_type`, `entity_id`),
    INDEX `idx_audit_logs_actor` (`actor_user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- 11. NOTIFICATIONS
-- In-app notifications scoped strictly to intended recipients.
-- ============================================================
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

    CONSTRAINT `fk_notifications_user`
        FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE,

    CONSTRAINT `fk_notifications_group`
        FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE,

    INDEX `idx_notifications_user_read_created` (`user_id`, `is_read`, `created_at`),
    INDEX `idx_notifications_group_created` (`group_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
