-- ============================================================
-- SplitMate Rollback Migration — Google OAuth 2.0
-- Removes oauth_accounts table. Note: users.password_hash is
-- left nullable so existing OAuth-only user rows are not broken.
-- ============================================================

DROP TABLE IF EXISTS `oauth_accounts`;
