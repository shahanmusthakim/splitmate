-- ============================================================
-- SplitMate Migration — Safely Remove Settlements Feature
-- For idempotent repeated execution with automatic non-empty
-- archival protection, run:
--   php database/migrate.php
-- ============================================================

-- If historical settlement rows exist, create an archive table first:
-- CREATE TABLE IF NOT EXISTS `_archived_settlements` LIKE `settlements`;
-- INSERT IGNORE INTO `_archived_settlements` SELECT * FROM `settlements`;

DROP TABLE IF EXISTS `settlements`;
