-- Audit retention (16 Dec 2026): the retention setting existed but nothing
-- enforced it. audit:retention now deletes old entries; these columns record
-- where the hash chain was cut so audit:chain still verifies what is left.
-- Re-runnable: each column is added only when missing.

DROP PROCEDURE IF EXISTS ahg_audit_add_column;
DELIMITER //
CREATE PROCEDURE ahg_audit_add_column(IN tbl VARCHAR(64), IN col VARCHAR(64), IN ddl TEXT)
BEGIN
    IF NOT EXISTS (SELECT 1 FROM information_schema.columns
                   WHERE table_schema = DATABASE() AND table_name = tbl AND column_name = col) THEN
        SET @sql := CONCAT('ALTER TABLE `', tbl, '` ADD COLUMN ', ddl);
        PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
    END IF;
END //
DELIMITER ;

CALL ahg_audit_add_column('ahg_audit_chain_state', 'pruned_through_id', '`pruned_through_id` BIGINT UNSIGNED NULL COMMENT ''entries up to this id were deleted by audit:retention''');
CALL ahg_audit_add_column('ahg_audit_chain_state', 'pruned_anchor_hash', '`pruned_anchor_hash` CHAR(64) NULL COMMENT ''entry_hash of the last deleted chained entry; verification starts from it''');
CALL ahg_audit_add_column('ahg_audit_chain_state', 'pruned_at', '`pruned_at` DATETIME NULL');

DROP PROCEDURE IF EXISTS ahg_audit_add_column;

INSERT IGNORE INTO `ahg_audit_settings` (`setting_key`, `setting_value`, `setting_type`, `description`) VALUES
('retention_enabled', '0', 'boolean', 'Delete audit entries older than retention_days (run by audit:retention)');
