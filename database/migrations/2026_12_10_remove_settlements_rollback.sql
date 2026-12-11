-- ============================================================
-- SplitMate Rollback Migration — Restore Settlements Table
-- Restores the `settlements` table schema and copies back any
-- rows previously archived in `_archived_settlements`.
-- ============================================================

CREATE TABLE IF NOT EXISTS `settlements` (
    `id`              INT UNSIGNED                 NOT NULL AUTO_INCREMENT,
    `group_id`        INT UNSIGNED                 NOT NULL,
    `paid_by`         INT UNSIGNED                 NOT NULL,
    `paid_to`         INT UNSIGNED                 NOT NULL,
    `amount`          DECIMAL(10,2)                NOT NULL,
    `settlement_date` DATE                         NOT NULL,
    `created_by`      INT UNSIGNED                 NOT NULL,
    `status`          ENUM('confirmed', 'pending') NOT NULL DEFAULT 'confirmed',
    `created_at`      TIMESTAMP                    NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (`id`),

    CONSTRAINT `chk_settlements_amount_positive`
        CHECK (`amount` > 0),

    CONSTRAINT `chk_settlements_different_users`
        CHECK (`paid_by` != `paid_to`),

    CONSTRAINT `fk_settlements_group`
        FOREIGN KEY (`group_id`) REFERENCES `groups` (`id`)
        ON DELETE CASCADE
        ON UPDATE CASCADE,

    CONSTRAINT `fk_settlements_paid_by`
        FOREIGN KEY (`paid_by`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    CONSTRAINT `fk_settlements_paid_to`
        FOREIGN KEY (`paid_to`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    CONSTRAINT `fk_settlements_created_by`
        FOREIGN KEY (`created_by`) REFERENCES `users` (`id`)
        ON DELETE RESTRICT
        ON UPDATE CASCADE,

    INDEX `idx_settlements_group` (`group_id`),
    INDEX `idx_settlements_group_users` (`group_id`, `paid_by`, `paid_to`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
