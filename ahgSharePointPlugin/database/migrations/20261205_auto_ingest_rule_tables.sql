-- SharePoint auto-ingest rules and mapping templates (audit, Dec 2026).
-- The rules screen, the auto-ingest service and drive delete use these tables, but
-- no install created them, so /sharepoint/rules failed. Safe to run more than once.

CREATE TABLE IF NOT EXISTS sharepoint_mapping_template (
    id INT AUTO_INCREMENT PRIMARY KEY,
    drive_id INT NOT NULL,
    name VARCHAR(255) NOT NULL,
    sector VARCHAR(50) NOT NULL DEFAULT 'archive',
    standard VARCHAR(50) NOT NULL DEFAULT 'isadg',
    is_default TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_sp_template_drive (drive_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS sharepoint_ingest_rule (
    id INT AUTO_INCREMENT PRIMARY KEY,
    drive_id INT NOT NULL,
    template_id INT DEFAULT NULL,
    name VARCHAR(255) NOT NULL,
    folder_path VARCHAR(1000) DEFAULT NULL,
    file_pattern VARCHAR(255) DEFAULT NULL,
    retention_label VARCHAR(255) DEFAULT NULL,
    sector VARCHAR(50) NOT NULL DEFAULT 'archive',
    standard VARCHAR(50) NOT NULL DEFAULT 'isadg',
    repository_id INT DEFAULT NULL,
    parent_id INT DEFAULT NULL,
    parent_placement VARCHAR(30) NOT NULL DEFAULT 'top_level' COMMENT 'top_level, existing, new',
    process_flags JSON DEFAULT NULL,
    schedule_cron VARCHAR(100) NOT NULL DEFAULT '*/15 * * * *',
    is_enabled TINYINT(1) NOT NULL DEFAULT 1,
    items_ingested INT NOT NULL DEFAULT 0,
    last_run_at DATETIME DEFAULT NULL,
    last_run_status VARCHAR(20) DEFAULT NULL COMMENT 'ok, error, running',
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_sp_rule_drive (drive_id),
    KEY idx_sp_rule_enabled (is_enabled)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- sharepoint_mapping rows belong to a template; the column was never added.
SET @has := (SELECT COUNT(*) FROM information_schema.columns
             WHERE table_schema = DATABASE() AND table_name = 'sharepoint_mapping' AND column_name = 'template_id');
SET @sql := IF(@has = 0, 'ALTER TABLE sharepoint_mapping ADD COLUMN template_id INT DEFAULT NULL AFTER drive_id, ADD KEY idx_sp_mapping_template (template_id)', 'SELECT 1');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
