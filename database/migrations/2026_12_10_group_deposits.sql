-- ============================================================
-- SplitMate Migration — Group Deposits & Optional Individual Payer
-- Apply once to an existing SplitMate MySQL 8.0 database without data loss.
-- ============================================================

ALTER TABLE `expenses`
    MODIFY COLUMN `paid_by` INT UNSIGNED NULL;

CREATE TABLE IF NOT EXISTS `group_deposits` (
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

CREATE TABLE IF NOT EXISTS `sessions` (
    `id`            VARCHAR(128) NOT NULL,
    `payload`       MEDIUMTEXT   NOT NULL,
    `last_activity` INT UNSIGNED NOT NULL,

    PRIMARY KEY (`id`),
    INDEX `idx_sessions_last_activity` (`last_activity`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
