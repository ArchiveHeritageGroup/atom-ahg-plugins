-- Release of a legal hold: asked by one administrator, decided by another (7 Dec 2026).
-- Idempotent. Also in install.sql for new installs.
CREATE TABLE IF NOT EXISTS `integrity_hold_release` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `hold_id` BIGINT UNSIGNED NOT NULL,
    `reason` TEXT NOT NULL,
    `requested_by_id` INT NOT NULL,
    `requested_by` VARCHAR(255) NOT NULL,
    `requested_at` DATETIME NOT NULL,
    `status` VARCHAR(20) NOT NULL DEFAULT 'pending' COMMENT 'pending, approved, refused, withdrawn',
    `decided_by_id` INT NULL,
    `decided_by` VARCHAR(255) NULL,
    `decided_at` DATETIME NULL,
    INDEX `idx_ihr_hold` (`hold_id`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
