-- ============================================================
-- SplitMate Migration — Google OAuth 2.0 Authentication
-- Safely adds oauth_accounts table and allows NULL password_hash
-- for Google-registered accounts without modifying existing rows.
-- ============================================================

ALTER TABLE `users`
    MODIFY COLUMN `password_hash` VARCHAR(255) NULL DEFAULT NULL;

CREATE TABLE IF NOT EXISTS `oauth_accounts` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
