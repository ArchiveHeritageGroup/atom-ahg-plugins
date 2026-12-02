CREATE TABLE IF NOT EXISTS `research_rights_policy` (
    `id` INT NOT NULL AUTO_INCREMENT,
    `target_type` VARCHAR(50) NOT NULL,
    `target_id` INT NOT NULL,
    `policy_type` VARCHAR(47) COMMENT 'permission, prohibition, obligation' NOT NULL,
    `action_type` VARCHAR(64) COMMENT 'use, reproduce, distribute, modify, archive, display' NOT NULL,
    `constraints_json` JSON,
    `policy_json` JSON,
    `created_by` INT DEFAULT NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_target` (`target_type`, `target_id`),
    KEY `idx_policy_type` (`policy_type`),
    KEY `idx_action` (`action_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
