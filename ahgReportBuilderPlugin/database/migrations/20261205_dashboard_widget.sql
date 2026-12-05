-- 5 December 2026: dashboard_widget was read and written by the reportBuilder
-- widget and apiWidget* actions but never created. Idempotent.

CREATE TABLE IF NOT EXISTS `dashboard_widget` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT NOT NULL,
    `custom_report_id` BIGINT UNSIGNED DEFAULT NULL,
    `widget_type` VARCHAR(20) NOT NULL DEFAULT 'stat' COMMENT 'stat, count, chart, table',
    `title` VARCHAR(255) DEFAULT NULL,
    `position_x` INT NOT NULL DEFAULT 0,
    `position_y` INT NOT NULL DEFAULT 0,
    `width` INT NOT NULL DEFAULT 4,
    `height` INT NOT NULL DEFAULT 2,
    `config` JSON DEFAULT NULL,
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME DEFAULT NULL,
    INDEX `idx_dashboard_widget_user` (`user_id`, `is_active`),
    INDEX `idx_dashboard_widget_report` (`custom_report_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
