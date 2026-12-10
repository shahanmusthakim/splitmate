-- ============================================================
-- SplitMate — Database Schema
-- Shared Expense and Debt Tracker
-- ============================================================
-- Engine:  InnoDB (required for foreign keys and transactions)
-- Charset: utf8mb4 (full Unicode support)
-- ============================================================

-- Drop existing tables in reverse dependency order
DROP TABLE IF EXISTS `settlements`;
DROP TABLE IF EXISTS `expense_splits`;
DROP TABLE IF EXISTS `expenses`;
DROP TABLE IF EXISTS `group_members`;
DROP TABLE IF EXISTS `groups`;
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
    `id`            INT UNSIGNED    NOT NULL AUTO_INCREMENT,
    `name`          VARCHAR(100)    NOT NULL,
    `description`   VARCHAR(500)    NULL DEFAULT NULL,
    `created_by`    INT UNSIGNED    NOT NULL,
    `currency_code` CHAR(3)         NOT NULL DEFAULT 'USD',
    `created_at`    TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (`id`),

    -- The user who created this group must exist.
    -- RESTRICT: cannot delete a user who owns groups.
    CONSTRAINT `fk_groups_created_by`
        FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE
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
-- 4. EXPENSES
-- Stores each shared expense recorded in a group.
-- ============================================================
CREATE TABLE `expenses` (
    `id`            INT UNSIGNED    NOT NULL AUTO_INCREMENT,
    `group_id`      INT UNSIGNED    NOT NULL,
    `paid_by`       INT UNSIGNED    NULL,
    `description`   VARCHAR(255)    NOT NULL,
    `amount`        DECIMAL(10,2)   NOT NULL,
    `expense_date`  DATE            NOT NULL,
    `created_by`    INT UNSIGNED    NOT NULL,
    `created_at`    TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,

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

    -- The creator must be a valid user. RESTRICT prevents deletion.
    CONSTRAINT `fk_expenses_created_by`
        FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    -- Index for "find all expenses in a group".
    INDEX `idx_expenses_group` (`group_id`),

    -- Index for "find all expenses paid by a user".
    INDEX `idx_expenses_paid_by` (`paid_by`)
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
    `id`           INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    `group_id`     INT UNSIGNED  NOT NULL,
    `user_id`      INT UNSIGNED  NOT NULL,
    `amount`       DECIMAL(10,2) NOT NULL,
    `note`         VARCHAR(255)  NULL,
    `deposit_date` DATE          NOT NULL,
    `created_by`   INT UNSIGNED  NOT NULL,
    `created_at`   TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,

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

    CONSTRAINT `fk_group_deposits_created_by`
        FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    INDEX `idx_group_deposits_group` (`group_id`),
    INDEX `idx_group_deposits_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
