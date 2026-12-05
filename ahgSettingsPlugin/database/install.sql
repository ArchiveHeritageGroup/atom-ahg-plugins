-- Numbering Scheme Tables for GLAM/DAM Sectors
-- Version: 1.0.0

-- Numbering scheme definitions
CREATE TABLE IF NOT EXISTS numbering_scheme (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    sector VARCHAR(55) COMMENT 'archive, library, museum, gallery, dam, all' NOT NULL,
    pattern VARCHAR(255) NOT NULL,
    description TEXT,

    -- Sequence settings
    current_sequence BIGINT DEFAULT 0,
    sequence_reset VARCHAR(34) COMMENT 'never, yearly, monthly' DEFAULT 'never',
    last_reset_date DATE,
    fill_gaps TINYINT(1) DEFAULT 0,

    -- Validation
    validation_regex VARCHAR(255),
    allow_manual_override TINYINT(1) DEFAULT 1,

    -- Status
    is_active TINYINT(1) DEFAULT 1,
    is_default TINYINT(1) DEFAULT 0,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_sector (sector),
    INDEX idx_sector_default (sector, is_default),
    INDEX idx_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Track used numbers for gap detection and duplicate prevention
CREATE TABLE IF NOT EXISTS numbering_sequence_used (
    id INT AUTO_INCREMENT PRIMARY KEY,
    scheme_id INT NOT NULL,
    sequence_number BIGINT NOT NULL,
    generated_reference VARCHAR(255) NOT NULL,
    object_id INT,
    object_type VARCHAR(50) DEFAULT 'information_object',
    year_context YEAR,
    month_context TINYINT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY idx_scheme_seq_year (scheme_id, sequence_number, year_context),
    UNIQUE KEY idx_reference (generated_reference),
    INDEX idx_object (object_id, object_type),
    FOREIGN KEY (scheme_id) REFERENCES numbering_scheme(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Scheme assignments per repository (optional override)
CREATE TABLE IF NOT EXISTS numbering_scheme_repository (
    id INT AUTO_INCREMENT PRIMARY KEY,
    scheme_id INT NOT NULL,
    repository_id INT NOT NULL,
    is_active TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY idx_repo_scheme (repository_id, scheme_id),
    FOREIGN KEY (scheme_id) REFERENCES numbering_scheme(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Insert default schemes for each sector
INSERT INTO numbering_scheme (name, sector, pattern, description, is_default, is_active) VALUES
('Archive Standard', 'archive', '{REPO}/{FONDS}/{SEQ:4}', 'Hierarchical archival reference following arrangement', 1, 1),
('Archive Year-Based', 'archive', '{YEAR}/{SEQ:4}', 'Year-based sequential numbering', 0, 1),
('Archive Simple', 'archive', 'ARCH-{SEQ:5}', 'Simple sequential with prefix', 0, 1),

('Library Accession', 'library', 'LIB{YEAR}{SEQ:5}', 'Standard library accession numbering', 1, 1),
('Library Barcode', 'library', '3{SEQ:12}', 'Barcode-style numbering', 0, 1),
('Library Call Number', 'library', '{PREFIX}/{YEAR}/{SEQ:4}', 'Call number style with year', 0, 1),

('Museum Object Number', 'museum', '{YEAR}.{SEQ:4}', 'Collections Procedures object numbering', 1, 1),
('Museum Department', 'museum', '{DEPT}-{YEAR}-{SEQ:4}', 'Department-prefixed numbering', 0, 1),
('Museum Accession Lot', 'museum', '{YEAR}/{SEQ:3}/{ITEM}', 'Accession lot and item numbering', 0, 1),

('Gallery Artwork', 'gallery', 'GAL-{SEQ:6}', 'Simple gallery artwork numbering', 1, 1),
('Gallery Year-Based', 'gallery', 'GAL-{YEAR}-{SEQ:4}', 'Year-based gallery numbering', 0, 1),

('DAM Asset ID', 'dam', 'DAM-{YEAR}-{SEQ:6}', 'Standard DAM asset identifier', 1, 1),
('DAM Media Type', 'dam', '{TYPE}-{SEQ:6}', 'Media type prefixed numbering', 0, 1),
('DAM Project', 'dam', '{PROJECT}-{SEQ:4}', 'Project-based numbering', 0, 1)
ON DUPLICATE KEY UPDATE name = VALUES(name);

-- Error log table backing the ahgSettings/errorLog action
CREATE TABLE IF NOT EXISTS `ahg_error_log` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `level` varchar(20) NOT NULL DEFAULT 'error',
  `status_code` int DEFAULT NULL,
  `message` text NOT NULL,
  `file` varchar(500) DEFAULT NULL,
  `line` int DEFAULT NULL,
  `exception_class` varchar(255) DEFAULT NULL,
  `request_id` varchar(128) DEFAULT NULL,
  `url` varchar(2000) DEFAULT NULL,
  `http_method` varchar(10) DEFAULT NULL,
  `client_ip` varchar(45) DEFAULT NULL,
  `user_agent` varchar(500) DEFAULT NULL,
  `user_id` int DEFAULT NULL,
  `hostname` varchar(255) DEFAULT NULL,
  `trace` text,
  `is_read` tinyint(1) NOT NULL DEFAULT '0',
  `resolved_at` datetime DEFAULT NULL,
  `resolved_by` int DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `signature` char(32) DEFAULT NULL COMMENT 'md5(file:line:message) - groups repeats of one fault',
  `occurrences` int NOT NULL DEFAULT '1' COMMENT 'times this signature was seen in the window',
  `last_seen_at` datetime DEFAULT NULL COMMENT 'most recent occurrence; NULL means it happened once, at created_at',
  PRIMARY KEY (`id`),
  KEY `idx_error_log_created` (`created_at`),
  KEY `idx_error_log_read` (`is_read`),
  KEY `idx_error_log_level` (`level`),
  KEY `idx_error_log_resolved` (`resolved_at`),
  KEY `idx_signature` (`signature`, `id`)
-- COLLATE is explicit on purpose. Without it the table takes utf8mb4's own
-- default, which on MySQL 8 is utf8mb4_0900_ai_ci, while this database and
-- every other table here are utf8mb4_unicode_ci. That mismatch makes any SQL
-- joining ahg_error_log.signature to ahg_error_alert.signature fail with
-- "Illegal mix of collations" - which is exactly what it did on 2026-09-21.
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Merged in from database/numbering_scheme.sql on 2026-08-17.
--
-- It sat beside install.sql and was never run by install-plugin-schema.php,
-- so a clean install silently lacked whatever it defines. Our own instances
-- had it because someone applied the file by hand. A plugin's schema is
-- install.sql; there is no second file.
-- ---------------------------------------------------------------------------

-- Numbering Scheme Tables for GLAM/DAM Sectors
-- Version: 1.0.0

-- Numbering scheme definitions
CREATE TABLE IF NOT EXISTS numbering_scheme (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    sector VARCHAR(55) COMMENT 'archive, library, museum, gallery, dam, all' NOT NULL,
    pattern VARCHAR(255) NOT NULL,
    description TEXT,

    -- Sequence settings
    current_sequence BIGINT DEFAULT 0,
    sequence_reset VARCHAR(34) COMMENT 'never, yearly, monthly' DEFAULT 'never',
    last_reset_date DATE,
    fill_gaps TINYINT(1) DEFAULT 0,

    -- Validation
    validation_regex VARCHAR(255),
    allow_manual_override TINYINT(1) DEFAULT 1,

    -- Status
    is_active TINYINT(1) DEFAULT 1,
    is_default TINYINT(1) DEFAULT 0,

    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_sector (sector),
    INDEX idx_sector_default (sector, is_default),
    INDEX idx_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Track used numbers for gap detection and duplicate prevention
CREATE TABLE IF NOT EXISTS numbering_sequence_used (
    id INT AUTO_INCREMENT PRIMARY KEY,
    scheme_id INT NOT NULL,
    sequence_number BIGINT NOT NULL,
    generated_reference VARCHAR(255) NOT NULL,
    object_id INT,
    object_type VARCHAR(50) DEFAULT 'information_object',
    year_context YEAR,
    month_context TINYINT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY idx_scheme_seq_year (scheme_id, sequence_number, year_context),
    UNIQUE KEY idx_reference (generated_reference),
    INDEX idx_object (object_id, object_type),
    FOREIGN KEY (scheme_id) REFERENCES numbering_scheme(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Scheme assignments per repository (optional override)
CREATE TABLE IF NOT EXISTS numbering_scheme_repository (
    id INT AUTO_INCREMENT PRIMARY KEY,
    scheme_id INT NOT NULL,
    repository_id INT NOT NULL,
    is_active TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY idx_repo_scheme (repository_id, scheme_id),
    FOREIGN KEY (scheme_id) REFERENCES numbering_scheme(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Insert default schemes for each sector
INSERT INTO numbering_scheme (name, sector, pattern, description, is_default, is_active) VALUES
('Archive Standard', 'archive', '{REPO}/{FONDS}/{SEQ:4}', 'Hierarchical archival reference following arrangement', 1, 1),
('Archive Year-Based', 'archive', '{YEAR}/{SEQ:4}', 'Year-based sequential numbering', 0, 1),
('Archive Simple', 'archive', 'ARCH-{SEQ:5}', 'Simple sequential with prefix', 0, 1),

('Library Accession', 'library', 'LIB{YEAR}{SEQ:5}', 'Standard library accession numbering', 1, 1),
('Library Barcode', 'library', '3{SEQ:12}', 'Barcode-style numbering', 0, 1),
('Library Call Number', 'library', '{PREFIX}/{YEAR}/{SEQ:4}', 'Call number style with year', 0, 1),

('Museum Object Number', 'museum', '{YEAR}.{SEQ:4}', 'Spectrum standard object numbering', 1, 1),
('Museum Department', 'museum', '{DEPT}-{YEAR}-{SEQ:4}', 'Department-prefixed numbering', 0, 1),
('Museum Accession Lot', 'museum', '{YEAR}/{SEQ:3}/{ITEM}', 'Accession lot and item numbering', 0, 1),

('Gallery Artwork', 'gallery', 'GAL-{SEQ:6}', 'Simple gallery artwork numbering', 1, 1),
('Gallery Year-Based', 'gallery', 'GAL-{YEAR}-{SEQ:4}', 'Year-based gallery numbering', 0, 1),

('DAM Asset ID', 'dam', 'DAM-{YEAR}-{SEQ:6}', 'Standard DAM asset identifier', 1, 1),
('DAM Media Type', 'dam', '{TYPE}-{SEQ:6}', 'Media type prefixed numbering', 0, 1),
('DAM Project', 'dam', '{PROJECT}-{SEQ:4}', 'Project-based numbering', 0, 1)
ON DUPLICATE KEY UPDATE name = VALUES(name);

-- ---------------------------------------------------------------------------
-- level_of_description_sector - which levels of description each GLAM sector
-- offers, and in what order.
--
-- Added 2026-08-17. It was queried by ahgCorePlugin, ahgDisplayPlugin,
-- ahgLibraryPlugin, ahgDAMPlugin and ahgThemeB5Plugin, and written by this
-- plugin's own Settings > Levels handler, but no install.sql anywhere created
-- it. On a clean install every page logged
--   "Levels query error: Base table or view not found: 1146
--    Table 'atom.level_of_description_sector' doesn't exist"
-- and the sector level lists silently fell back to empty.
--
-- Owned here because this is the plugin that writes it; everything else reads.
--
-- No foreign key to term: house rule, and the readers treat term_id as a
-- logical reference. The unique key is what stops a level being listed twice
-- for one sector, since the handler deletes by sector then re-inserts.
-- ---------------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `level_of_description_sector` (
    `id`            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `term_id`       INT NOT NULL COMMENT 'term.id of the level of description (logical FK)',
    `sector`        VARCHAR(50) NOT NULL COMMENT 'archive, library, museum, gallery, dam',
    `display_order` INT NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_term_sector` (`term_id`, `sector`),
    KEY `idx_sector_order` (`sector`, `display_order`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- service_monitor_log (added 5 December 2026)
CREATE TABLE IF NOT EXISTS `service_monitor_log` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `service_key` varchar(100) NOT NULL,
  `service_name` varchar(255) NOT NULL,
  `event_type` varchar(37) NOT NULL DEFAULT 'info' COMMENT 'down, warning, recovered, info',
  `message` text,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_service_key` (`service_key`),
  KEY `idx_event_type` (`event_type`),
  KEY `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
