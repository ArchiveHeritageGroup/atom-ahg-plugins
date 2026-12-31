-- ahgInformationObjectManagePlugin
-- Uses the existing information_object, event, note, relation, object_term_relation,
-- status, property tables and their i18n counterparts, plus the table below.

-- Batch edit, grid edit and rollback log (#293). One row per record written by
-- one batch: the raw values of the changed fields before and after, so the batch
-- can be rolled back as one step. Batches run before this table existed recorded
-- only display values in the audit trail and cannot be rolled back.
CREATE TABLE IF NOT EXISTS io_batch_edit_log (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    batch_id VARCHAR(32) NOT NULL,
    kind VARCHAR(20) NOT NULL DEFAULT 'batch' COMMENT 'batch, grid, rollback',
    rolls_back VARCHAR(32) NULL COMMENT 'batch_id this rollback row undid',
    user_id INT NULL,
    username VARCHAR(255) NULL,
    object_id INT NOT NULL,
    culture VARCHAR(16) NOT NULL,
    before_values MEDIUMTEXT NOT NULL COMMENT 'JSON: field => raw value before',
    after_values MEDIUMTEXT NOT NULL COMMENT 'JSON: field => raw value written',
    object_updated_at DATETIME NULL COMMENT 'object.updated_at right after the write',
    created_at DATETIME NOT NULL,
    rolled_back_at DATETIME NULL,
    rolled_back_by INT NULL,
    KEY idx_io_batch_edit_log_batch (batch_id),
    KEY idx_io_batch_edit_log_user (user_id, created_at),
    KEY idx_io_batch_edit_log_object (object_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
