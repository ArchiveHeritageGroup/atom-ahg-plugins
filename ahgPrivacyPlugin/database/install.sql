-- NOTE ON COLLATION
-- These tables deliberately declare no COLLATE, so they take the database
-- default and therefore match AtoM's own tables. Pinning utf8mb4_unicode_ci
-- meant that on a MySQL 8 instance (default utf8mb4_0900_ai_ci) every join
-- between one of these tables and a base AtoM table failed with "Illegal mix
-- of collations" - which is what took out ahgPreservationPlugin's Format
-- Conversion screen. Same defect, same fix.
--
-- To repair an instance installed before this change:
--   mysql <db> -N -e "SELECT CONCAT('ALTER TABLE \\`', table_name, '\\` CONVERT TO \
--     CHARACTER SET utf8mb4 COLLATE ', @@collation_database, ';') \
--     FROM information_schema.tables WHERE table_schema = DATABASE() \
--     AND table_collation <> @@collation_database" | mysql <db>

-- ---------------------------------------------------------------------------
-- Moved from atom-framework/database/install.sql.
-- These tables belong to ahgPrivacyPlugin and are created when this plugin is installed,
-- rather than for every installation regardless of need. Ordered by dependency;
-- each table is followed by its own seed data.
-- ---------------------------------------------------------------------------

-- Table: digital_object_metadata
CREATE TABLE IF NOT EXISTS `digital_object_metadata` (
  `id` int NOT NULL AUTO_INCREMENT,
  `digital_object_id` int NOT NULL,
  `file_type` VARCHAR(51) CHARACTER SET utf8mb4 NOT NULL COMMENT 'image, pdf, office, video, audio, other',
  `raw_metadata` json DEFAULT NULL COMMENT 'Complete raw metadata as extracted',
  `title` varchar(500) CHARACTER SET utf8mb4 DEFAULT NULL,
  `creator` varchar(500) CHARACTER SET utf8mb4 DEFAULT NULL,
  `description` text CHARACTER SET utf8mb4,
  `keywords` text CHARACTER SET utf8mb4,
  `copyright` varchar(500) CHARACTER SET utf8mb4 DEFAULT NULL,
  `date_created` varchar(100) CHARACTER SET utf8mb4 DEFAULT NULL,
  `image_width` int DEFAULT NULL,
  `image_height` int DEFAULT NULL,
  `camera_make` varchar(100) CHARACTER SET utf8mb4 DEFAULT NULL,
  `camera_model` varchar(100) CHARACTER SET utf8mb4 DEFAULT NULL,
  `gps_latitude` decimal(10,8) DEFAULT NULL,
  `gps_longitude` decimal(11,8) DEFAULT NULL,
  `gps_altitude` decimal(10,2) DEFAULT NULL,
  `page_count` int DEFAULT NULL,
  `word_count` int DEFAULT NULL,
  `author` varchar(255) CHARACTER SET utf8mb4 DEFAULT NULL,
  `application` varchar(255) CHARACTER SET utf8mb4 DEFAULT NULL,
  `duration` decimal(12,3) DEFAULT NULL COMMENT 'Duration in seconds',
  `duration_formatted` varchar(20) CHARACTER SET utf8mb4 DEFAULT NULL,
  `video_codec` varchar(50) CHARACTER SET utf8mb4 DEFAULT NULL,
  `audio_codec` varchar(50) CHARACTER SET utf8mb4 DEFAULT NULL,
  `resolution` varchar(20) CHARACTER SET utf8mb4 DEFAULT NULL,
  `frame_rate` decimal(6,2) DEFAULT NULL,
  `bitrate` int DEFAULT NULL,
  `sample_rate` int DEFAULT NULL,
  `channels` int DEFAULT NULL,
  `artist` varchar(255) CHARACTER SET utf8mb4 DEFAULT NULL,
  `album` varchar(255) CHARACTER SET utf8mb4 DEFAULT NULL,
  `track_number` int DEFAULT NULL,
  `genre` varchar(100) CHARACTER SET utf8mb4 DEFAULT NULL,
  `year` varchar(10) CHARACTER SET utf8mb4 DEFAULT NULL,
  `extraction_date` datetime DEFAULT CURRENT_TIMESTAMP,
  `extraction_method` varchar(50) CHARACTER SET utf8mb4 DEFAULT NULL,
  `extraction_errors` text CHARACTER SET utf8mb4,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `idx_digital_object` (`digital_object_id`),
  KEY `idx_file_type` (`file_type`),
  KEY `idx_creator` (`creator`),
  KEY `idx_date_created` (`date_created`),
  KEY `idx_gps` (`gps_latitude`,`gps_longitude`),
  CONSTRAINT `digital_object_metadata_ibfk_1` FOREIGN KEY (`digital_object_id`) REFERENCES `digital_object` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- =====================================================
-- AHG Privacy Plugin - Database Schema
-- Version: 1.0.0
-- =====================================================

-- Privacy Audit Log
CREATE TABLE IF NOT EXISTS `privacy_audit_log` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `entity_type` VARCHAR(50) NOT NULL,
  `entity_id` INT UNSIGNED NOT NULL,
  `action` VARCHAR(50) NOT NULL,
  `user_id` INT DEFAULT NULL,
  `ip_address` VARCHAR(45) DEFAULT NULL,
  `old_values` JSON DEFAULT NULL,
  `new_values` JSON DEFAULT NULL,
  `notes` TEXT,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_entity` (`entity_type`, `entity_id`),
  KEY `idx_user` (`user_id`),
  KEY `idx_action` (`action`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Privacy Breach Register
CREATE TABLE IF NOT EXISTS `privacy_breach` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `reference_number` VARCHAR(50) NOT NULL,
  `jurisdiction` VARCHAR(37) COMMENT 'popia, gdpr, pipeda, ccpa' NOT NULL,
  `breach_type` VARCHAR(52) COMMENT 'confidentiality, integrity, availability' NOT NULL,
  `severity` VARCHAR(39) COMMENT 'low, medium, high, critical' NOT NULL DEFAULT 'medium',
  `status` VARCHAR(64) COMMENT 'detected, investigating, contained, resolved, closed' NOT NULL DEFAULT 'detected',
  `detected_date` DATETIME NOT NULL,
  `occurred_date` DATETIME DEFAULT NULL,
  `contained_date` DATETIME DEFAULT NULL,
  `resolved_date` DATETIME DEFAULT NULL,
  `data_subjects_affected` INT DEFAULT NULL,
  `data_categories_affected` TEXT,
  `notification_required` TINYINT(1) NOT NULL DEFAULT 0,
  `regulator_notified` TINYINT(1) NOT NULL DEFAULT 0,
  `regulator_notified_date` DATETIME DEFAULT NULL,
  `subjects_notified` TINYINT(1) NOT NULL DEFAULT 0,
  `subjects_notified_date` DATETIME DEFAULT NULL,
  `risk_to_rights` VARCHAR(44) COMMENT 'unlikely, possible, likely, high' DEFAULT NULL,
  `assigned_to` INT DEFAULT NULL,
  `created_by` INT DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_reference` (`reference_number`),
  KEY `idx_status` (`status`),
  KEY `idx_severity` (`severity`),
  KEY `idx_jurisdiction` (`jurisdiction`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Privacy Breach i18n
CREATE TABLE IF NOT EXISTS `privacy_breach_i18n` (
  `id` INT UNSIGNED NOT NULL,
  `culture` VARCHAR(16) NOT NULL DEFAULT 'en',
  `title` VARCHAR(255) DEFAULT NULL,
  `description` TEXT,
  `cause` TEXT,
  `impact_assessment` TEXT,
  `remedial_actions` TEXT,
  `lessons_learned` TEXT,
  PRIMARY KEY (`id`, `culture`),
  CONSTRAINT `fk_breach_i18n` FOREIGN KEY (`id`) REFERENCES `privacy_breach` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Privacy Breach Incident (Legacy)
CREATE TABLE IF NOT EXISTS `privacy_breach_incident` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `reference` VARCHAR(50) NOT NULL,
  `incident_date` DATETIME NOT NULL,
  `discovered_date` DATETIME NOT NULL,
  `breach_type` VARCHAR(100) NOT NULL,
  `description` TEXT NOT NULL,
  `data_affected` TEXT,
  `individuals_affected` INT DEFAULT NULL,
  `severity` VARCHAR(50) DEFAULT NULL,
  `root_cause` TEXT,
  `containment_actions` TEXT,
  `regulator_notified` TINYINT(1) DEFAULT 0,
  `notification_date` DATETIME DEFAULT NULL,
  `subjects_notified` TINYINT(1) DEFAULT 0,
  `status` VARCHAR(50) DEFAULT 'open',
  `created_by` INT DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_reference` (`reference`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Privacy Breach Notification
CREATE TABLE IF NOT EXISTS `privacy_breach_notification` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `breach_id` INT UNSIGNED NOT NULL,
  `notification_type` VARCHAR(58) COMMENT 'regulator, data_subject, internal, third_party' NOT NULL,
  `recipient` VARCHAR(255) NOT NULL,
  `method` VARCHAR(51) COMMENT 'email, letter, portal, phone, in_person' NOT NULL,
  `sent_date` DATETIME DEFAULT NULL,
  `acknowledged_date` DATETIME DEFAULT NULL,
  `content` TEXT,
  `created_by` INT DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_breach` (`breach_id`),
  CONSTRAINT `fk_breach_notif` FOREIGN KEY (`breach_id`) REFERENCES `privacy_breach` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Privacy Complaint
CREATE TABLE IF NOT EXISTS `privacy_complaint` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `reference_number` VARCHAR(50) NOT NULL,
  `jurisdiction` VARCHAR(20) DEFAULT 'popia',
  `complainant_name` VARCHAR(255) NOT NULL,
  `complainant_email` VARCHAR(255) DEFAULT NULL,
  `complainant_phone` VARCHAR(50) DEFAULT NULL,
  `complaint_type` VARCHAR(100) NOT NULL,
  `description` TEXT,
  `date_of_incident` DATE DEFAULT NULL,
  `status` VARCHAR(64) COMMENT 'received, investigating, resolved, escalated, closed' DEFAULT 'received',
  `assigned_to` INT DEFAULT NULL,
  `resolution` TEXT,
  `resolved_date` DATE DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_complaint_ref` (`reference_number`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Privacy Config (per jurisdiction)
CREATE TABLE IF NOT EXISTS `privacy_config` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `jurisdiction` VARCHAR(50) NOT NULL DEFAULT 'popia',
  `organization_name` VARCHAR(255) DEFAULT NULL,
  `registration_number` VARCHAR(100) DEFAULT NULL,
  `privacy_officer_id` INT UNSIGNED DEFAULT NULL,
  `data_protection_email` VARCHAR(255) DEFAULT NULL,
  `dsar_response_days` INT NOT NULL DEFAULT 30,
  `breach_notification_hours` INT NOT NULL DEFAULT 72,
  `retention_default_years` INT NOT NULL DEFAULT 5,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `settings` JSON DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_jurisdiction` (`jurisdiction`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Privacy Consent Types
CREATE TABLE IF NOT EXISTS `privacy_consent` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `consent_type` VARCHAR(94) COMMENT 'processing, marketing, profiling, third_party, cookies, research, special_category' NOT NULL,
  `purpose_code` VARCHAR(50) NOT NULL,
  `is_required` TINYINT(1) NOT NULL DEFAULT 0,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `valid_from` DATE DEFAULT NULL,
  `valid_until` DATE DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_type` (`consent_type`),
  KEY `idx_purpose` (`purpose_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Privacy Consent i18n
CREATE TABLE IF NOT EXISTS `privacy_consent_i18n` (
  `id` INT UNSIGNED NOT NULL,
  `culture` VARCHAR(16) NOT NULL DEFAULT 'en',
  `name` VARCHAR(255) NOT NULL,
  `description` TEXT,
  `purpose_description` TEXT,
  PRIMARY KEY (`id`, `culture`),
  CONSTRAINT `fk_consent_i18n` FOREIGN KEY (`id`) REFERENCES `privacy_consent` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Privacy Consent Log
CREATE TABLE IF NOT EXISTS `privacy_consent_log` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `consent_id` INT UNSIGNED NOT NULL,
  `user_id` INT DEFAULT NULL,
  `subject_identifier` VARCHAR(255) DEFAULT NULL COMMENT 'Email or other identifier if not user',
  `action` VARCHAR(48) COMMENT 'granted, withdrawn, expired, renewed' NOT NULL,
  `consent_given` TINYINT(1) NOT NULL DEFAULT 0,
  `consent_date` DATETIME NOT NULL,
  `withdrawal_date` DATETIME DEFAULT NULL,
  `ip_address` VARCHAR(45) DEFAULT NULL,
  `user_agent` TEXT,
  `consent_proof` TEXT COMMENT 'Evidence of consent',
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_consent` (`consent_id`),
  KEY `idx_user` (`user_id`),
  KEY `idx_subject` (`subject_identifier`),
  CONSTRAINT `fk_consent_log` FOREIGN KEY (`consent_id`) REFERENCES `privacy_consent` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Privacy Consent Record (Simple)
CREATE TABLE IF NOT EXISTS `privacy_consent_record` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `data_subject_id` varchar(255) NOT NULL,
  `subject_name` varchar(255) DEFAULT NULL,
  `subject_email` varchar(255) DEFAULT NULL,
  `purpose` varchar(255) NOT NULL,
  `consent_given` tinyint(1) DEFAULT '0',
  `consent_method` varchar(50) DEFAULT 'form',
  `consent_date` datetime DEFAULT NULL,
  `withdrawal_date` datetime DEFAULT NULL,
  `source` varchar(100) DEFAULT NULL,
  `jurisdiction` varchar(20) DEFAULT 'popia',
  `ip_address` varchar(45) DEFAULT NULL,
  `created_by` int DEFAULT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `status` varchar(50) DEFAULT 'active',
  `withdrawn_date` date DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_subject` (`data_subject_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Privacy Data Inventory
CREATE TABLE IF NOT EXISTS `privacy_data_inventory` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(255) NOT NULL,
  `description` TEXT,
  `data_type` VARCHAR(97) COMMENT 'personal, special_category, children, criminal, financial, health, biometric, genetic' NOT NULL,
  `storage_location` VARCHAR(255) DEFAULT NULL,
  `storage_format` VARCHAR(35) COMMENT 'electronic, paper, both' NOT NULL DEFAULT 'electronic',
  `encryption` TINYINT(1) NOT NULL DEFAULT 0,
  `access_controls` TEXT,
  `retention_years` INT DEFAULT NULL,
  `disposal_method` VARCHAR(100) DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_type` (`data_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- DSAR (Data Subject Access Request)
CREATE TABLE IF NOT EXISTS `privacy_dsar` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `reference_number` VARCHAR(50) NOT NULL,
  `jurisdiction` VARCHAR(37) COMMENT 'popia, gdpr, pipeda, ccpa' NOT NULL,
  `request_type` VARCHAR(97) COMMENT 'access, rectification, erasure, portability, restriction, objection, withdraw_consent' NOT NULL,
  `requestor_name` VARCHAR(255) NOT NULL,
  `requestor_email` VARCHAR(255) DEFAULT NULL,
  `requestor_phone` VARCHAR(50) DEFAULT NULL,
  `requestor_id_type` VARCHAR(50) DEFAULT NULL,
  `requestor_id_number` VARCHAR(100) DEFAULT NULL,
  `requestor_address` TEXT,
  `is_verified` TINYINT(1) NOT NULL DEFAULT 0,
  `verified_at` DATETIME DEFAULT NULL,
  `verified_by` INT DEFAULT NULL,
  `status` VARCHAR(89) COMMENT 'received, verified, in_progress, pending_info, completed, rejected, withdrawn' NOT NULL DEFAULT 'received',
  `priority` VARCHAR(37) COMMENT 'low, normal, high, urgent' NOT NULL DEFAULT 'normal',
  `received_date` DATE NOT NULL,
  `due_date` DATE NOT NULL,
  `completed_date` DATE DEFAULT NULL,
  `assigned_to` INT DEFAULT NULL,
  `outcome` VARCHAR(63) COMMENT 'granted, partially_granted, refused, not_applicable' DEFAULT NULL,
  `refusal_reason` TEXT,
  `fee_required` DECIMAL(10,2) DEFAULT NULL,
  `fee_paid` TINYINT(1) NOT NULL DEFAULT 0,
  `created_by` INT DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_reference` (`reference_number`),
  KEY `idx_status` (`status`),
  KEY `idx_jurisdiction` (`jurisdiction`),
  KEY `idx_due_date` (`due_date`),
  KEY `idx_assigned` (`assigned_to`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- DSAR i18n
CREATE TABLE IF NOT EXISTS `privacy_dsar_i18n` (
  `id` INT UNSIGNED NOT NULL,
  `culture` VARCHAR(16) NOT NULL DEFAULT 'en',
  `description` TEXT,
  `notes` TEXT,
  `response_summary` TEXT,
  PRIMARY KEY (`id`, `culture`),
  CONSTRAINT `fk_dsar_i18n` FOREIGN KEY (`id`) REFERENCES `privacy_dsar` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- DSAR Log
CREATE TABLE IF NOT EXISTS `privacy_dsar_log` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `dsar_id` INT UNSIGNED NOT NULL,
  `action` VARCHAR(100) NOT NULL,
  `details` TEXT,
  `user_id` INT DEFAULT NULL,
  `ip_address` VARCHAR(45) DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_dsar` (`dsar_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- DSAR Request (Legacy simple table)
CREATE TABLE IF NOT EXISTS `privacy_dsar_request` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `reference` VARCHAR(50) NOT NULL,
  `request_type` VARCHAR(50) NOT NULL,
  `data_subject_name` VARCHAR(255) NOT NULL,
  `data_subject_email` VARCHAR(255) DEFAULT NULL,
  `data_subject_id_type` VARCHAR(50) DEFAULT NULL,
  `received_date` DATE NOT NULL,
  `deadline_date` DATE NOT NULL,
  `completed_date` DATE DEFAULT NULL,
  `status` VARCHAR(50) DEFAULT 'pending',
  `notes` TEXT,
  `assigned_to` INT DEFAULT NULL,
  `created_by` INT DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_reference` (`reference`),
  KEY `idx_status` (`status`),
  KEY `idx_deadline` (`deadline_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Privacy Jurisdiction
CREATE TABLE IF NOT EXISTS `privacy_jurisdiction` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(30) NOT NULL,
  `name` VARCHAR(50) NOT NULL,
  `full_name` VARCHAR(255) NOT NULL,
  `country` VARCHAR(100) NOT NULL,
  `region` VARCHAR(50) DEFAULT 'Africa',
  `regulator` VARCHAR(255) DEFAULT NULL,
  `regulator_url` VARCHAR(255) DEFAULT NULL,
  `dsar_days` INT DEFAULT 30,
  `breach_hours` INT DEFAULT 72,
  `effective_date` DATE DEFAULT NULL,
  `related_laws` JSON DEFAULT NULL,
  `icon` VARCHAR(10) DEFAULT NULL,
  `is_active` TINYINT(1) DEFAULT 1,
  `sort_order` INT DEFAULT 99,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_jurisdiction_code` (`code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Privacy Notification
CREATE TABLE IF NOT EXISTS `privacy_notification` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT NOT NULL,
  `entity_type` VARCHAR(50) NOT NULL COMMENT 'ropa, dsar, breach, consent',
  `entity_id` INT UNSIGNED NOT NULL,
  `notification_type` VARCHAR(50) NOT NULL COMMENT 'submitted, approved, rejected, comment, reminder',
  `subject` VARCHAR(255) NOT NULL,
  `message` TEXT,
  `link` VARCHAR(500) DEFAULT NULL,
  `is_read` TINYINT(1) DEFAULT 0,
  `read_at` DATETIME DEFAULT NULL,
  `email_sent` TINYINT(1) DEFAULT 0,
  `email_sent_at` DATETIME DEFAULT NULL,
  `created_by` INT DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user` (`user_id`),
  KEY `idx_entity` (`entity_type`, `entity_id`),
  KEY `idx_unread` (`user_id`, `is_read`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Privacy Officer
CREATE TABLE IF NOT EXISTS `privacy_officer` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT DEFAULT NULL,
  `name` VARCHAR(255) NOT NULL,
  `email` VARCHAR(255) NOT NULL,
  `phone` VARCHAR(50) DEFAULT NULL,
  `title` VARCHAR(100) DEFAULT NULL,
  `jurisdiction` VARCHAR(42) COMMENT 'popia, gdpr, pipeda, ccpa, all' NOT NULL DEFAULT 'all',
  `registration_number` VARCHAR(100) DEFAULT NULL COMMENT 'POPIA Information Regulator registration',
  `appointed_date` DATE DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_user` (`user_id`),
  KEY `idx_jurisdiction` (`jurisdiction`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- PAIA Request (South Africa)
CREATE TABLE IF NOT EXISTS `privacy_paia_request` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `reference_number` VARCHAR(50) NOT NULL,
  `paia_section` VARCHAR(70) COMMENT 'section_18, section_22, section_23, section_50, section_77' NOT NULL,
  `requestor_name` VARCHAR(255) NOT NULL,
  `requestor_email` VARCHAR(255) DEFAULT NULL,
  `requestor_phone` VARCHAR(50) DEFAULT NULL,
  `requestor_id_number` VARCHAR(100) DEFAULT NULL,
  `requestor_address` TEXT,
  `record_description` TEXT,
  `access_form` VARCHAR(31) COMMENT 'inspect, copy, both' NOT NULL DEFAULT 'copy',
  `status` VARCHAR(92) COMMENT 'received, processing, granted, partially_granted, refused, transferred, appealed' NOT NULL DEFAULT 'received',
  `outcome_reason` TEXT,
  `refusal_grounds` VARCHAR(100) DEFAULT NULL COMMENT 'PAIA grounds for refusal section',
  `fee_deposit` DECIMAL(10,2) DEFAULT NULL,
  `fee_access` DECIMAL(10,2) DEFAULT NULL,
  `fee_paid` TINYINT(1) NOT NULL DEFAULT 0,
  `received_date` DATE NOT NULL,
  `due_date` DATE NOT NULL,
  `completed_date` DATE DEFAULT NULL,
  `assigned_to` INT DEFAULT NULL,
  `created_by` INT DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_paia_reference` (`reference_number`),
  KEY `idx_paia_status` (`status`),
  KEY `idx_paia_section` (`paia_section`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ROPA (Processing Activity)
CREATE TABLE IF NOT EXISTS `privacy_processing_activity` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(255) NOT NULL,
  `description` TEXT,
  `jurisdiction` VARCHAR(20) DEFAULT 'popia',
  `purpose` TEXT NOT NULL,
  `lawful_basis` VARCHAR(100) DEFAULT NULL,
  `lawful_basis_code` VARCHAR(50) DEFAULT NULL,
  `data_categories` TEXT,
  `data_subjects` TEXT,
  `recipients` TEXT,
  `third_countries` JSON DEFAULT NULL,
  `transfers` TEXT,
  `retention_period` VARCHAR(100) DEFAULT NULL,
  `security_measures` TEXT,
  `dpia_required` TINYINT(1) DEFAULT 0,
  `dpia_completed` TINYINT(1) DEFAULT 0,
  `dpia_date` DATE DEFAULT NULL,
  `status` VARCHAR(50) DEFAULT 'draft',
  `owner` VARCHAR(255) DEFAULT NULL,
  `department` VARCHAR(255) DEFAULT NULL,
  `assigned_officer_id` INT DEFAULT NULL,
  `created_by` INT DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `next_review_date` DATE DEFAULT NULL,
  `submitted_at` DATETIME DEFAULT NULL,
  `submitted_by` INT DEFAULT NULL,
  `approved_at` DATETIME DEFAULT NULL,
  `approved_by` INT DEFAULT NULL,
  `rejected_at` DATETIME DEFAULT NULL,
  `rejected_by` INT DEFAULT NULL,
  `rejection_reason` TEXT,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ROPA i18n
CREATE TABLE IF NOT EXISTS `privacy_processing_activity_i18n` (
  `id` INT UNSIGNED NOT NULL,
  `culture` VARCHAR(16) NOT NULL DEFAULT 'en',
  `name` VARCHAR(255) NOT NULL,
  `purpose` TEXT,
  `description` TEXT,
  PRIMARY KEY (`id`, `culture`),
  CONSTRAINT `fk_processing_i18n` FOREIGN KEY (`id`) REFERENCES `privacy_processing_activity` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Privacy Retention Schedule
CREATE TABLE IF NOT EXISTS `privacy_retention_schedule` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `record_type` VARCHAR(255) NOT NULL,
  `description` TEXT,
  `retention_period` VARCHAR(100) NOT NULL,
  `retention_years` INT DEFAULT NULL,
  `legal_basis` VARCHAR(255) DEFAULT NULL,
  `disposal_action` VARCHAR(47) COMMENT 'destroy, archive, anonymize, review' NOT NULL DEFAULT 'destroy',
  `jurisdiction` VARCHAR(42) COMMENT 'popia, gdpr, pipeda, ccpa, all' NOT NULL DEFAULT 'all',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_jurisdiction` (`jurisdiction`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Privacy Template
CREATE TABLE IF NOT EXISTS `privacy_template` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `category` VARCHAR(50) NOT NULL,
  `name` VARCHAR(255) NOT NULL,
  `content` TEXT NOT NULL,
  `file_path` VARCHAR(500) DEFAULT NULL,
  `file_name` VARCHAR(255) DEFAULT NULL,
  `file_size` INT DEFAULT NULL,
  `mime_type` VARCHAR(100) DEFAULT NULL,
  `is_active` TINYINT(1) DEFAULT 1,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_category` (`category`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Privacy Approval Log
CREATE TABLE IF NOT EXISTS `privacy_approval_log` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `entity_type` VARCHAR(50) NOT NULL,
  `entity_id` INT UNSIGNED NOT NULL,
  `action` VARCHAR(50) NOT NULL COMMENT 'submitted, approved, rejected, comment',
  `old_status` VARCHAR(50) DEFAULT NULL,
  `new_status` VARCHAR(50) DEFAULT NULL,
  `comment` TEXT,
  `user_id` INT NOT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_entity` (`entity_type`, `entity_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =====================================================
-- Default Data
-- =====================================================

-- Default Jurisdictions
INSERT INTO `privacy_jurisdiction` (`code`, `name`, `full_name`, `country`, `region`, `regulator`, `regulator_url`, `dsar_days`, `breach_hours`, `effective_date`, `icon`, `is_active`, `sort_order`) VALUES
('popia', 'POPIA', 'Protection of Personal Information Act', 'South Africa', 'Africa', 'Information Regulator', 'https://inforegulator.org.za/', 30, 72, '2021-07-01', '🇿🇦', 1, 1),
('gdpr', 'GDPR', 'General Data Protection Regulation', 'European Union', 'Europe', 'European Data Protection Board', 'https://edpb.europa.eu/', 30, 72, '2018-05-25', '🇪🇺', 1, 2),
('pipeda', 'PIPEDA', 'Personal Information Protection and Electronic Documents Act', 'Canada', 'North America', 'Office of the Privacy Commissioner', 'https://www.priv.gc.ca/', 30, 72, '2000-01-01', '🇨🇦', 0, 3),
('ccpa', 'CCPA', 'California Consumer Privacy Act', 'United States', 'North America', 'California Attorney General', 'https://oag.ca.gov/privacy/ccpa', 45, 72, '2020-01-01', '🇺🇸', 0, 4)
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

-- Default Retention Schedules
INSERT INTO `privacy_retention_schedule` (`record_type`, `description`, `retention_period`, `retention_years`, `legal_basis`, `disposal_action`, `jurisdiction`) VALUES
('Employment Records', 'Employee personal files, contracts, performance reviews', '7 years after termination', 7, 'BCEA, LRA', 'destroy', 'popia'),
('Financial Records', 'Invoices, receipts, financial statements', '5 years', 5, 'Companies Act, TAA', 'destroy', 'popia'),
('Tax Records', 'Tax returns, assessments, supporting documents', '5 years', 5, 'Tax Administration Act', 'destroy', 'popia'),
('Medical Records', 'Patient health records', '10 years or age 21', 10, 'National Health Act', 'archive', 'popia'),
('CCTV Footage', 'Video surveillance recordings', '30 days unless incident', 0, 'POPIA, RICA', 'destroy', 'popia'),
('Access Control Logs', 'Building and system access records', '1 year', 1, 'POPIA', 'destroy', 'popia'),
('Customer Records', 'Customer contact and transaction data', '5 years after last transaction', 5, 'CPA, POPIA', 'anonymize', 'all'),
('Marketing Consent', 'Records of consent for marketing', 'Duration of consent + 1 year', 1, 'POPIA s69, CPA', 'destroy', 'popia'),
('DSAR Records', 'Data subject access request documentation', '3 years', 3, 'POPIA', 'destroy', 'popia'),
('Breach Records', 'Data breach incident documentation', '5 years', 5, 'POPIA', 'archive', 'popia')
ON DUPLICATE KEY UPDATE `retention_period` = VALUES(`retention_period`);

-- =====================================================
-- Visual Redaction Tables
-- =====================================================

-- Visual Redaction (coordinate-based redaction for PDFs/images)
CREATE TABLE IF NOT EXISTS `privacy_visual_redaction` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `object_id` INT NOT NULL COMMENT 'information_object.id',
    `digital_object_id` INT DEFAULT NULL COMMENT 'digital_object.id if specific',
    `page_number` INT NOT NULL DEFAULT 1 COMMENT 'Page number (1-indexed)',
    `region_type` VARCHAR(40) COMMENT 'rectangle, polygon, freehand' NOT NULL DEFAULT 'rectangle',
    `coordinates` JSON NOT NULL COMMENT 'Normalized 0-1 coords: {x, y, width, height}',
    `normalized` TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'Whether coords are normalized 0-1',
    `source` VARCHAR(48) COMMENT 'manual, auto_ner, auto_pii, imported' NOT NULL DEFAULT 'manual',
    `linked_entity_id` BIGINT UNSIGNED DEFAULT NULL COMMENT 'Links to ahg_ner_entity.id if from NER',
    `label` VARCHAR(255) DEFAULT NULL COMMENT 'Optional label for the region',
    `color` VARCHAR(7) NOT NULL DEFAULT '#000000' COMMENT 'Redaction color (hex)',
    `status` VARCHAR(48) COMMENT 'pending, approved, applied, rejected' NOT NULL DEFAULT 'pending',
    `created_by` INT DEFAULT NULL COMMENT 'user.id who created',
    `reviewed_by` INT DEFAULT NULL COMMENT 'user.id who reviewed',
    `reviewed_at` DATETIME DEFAULT NULL,
    `applied_at` DATETIME DEFAULT NULL COMMENT 'When redaction was applied to output',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_object` (`object_id`),
    KEY `idx_digital_object` (`digital_object_id`),
    KEY `idx_page` (`object_id`, `page_number`),
    KEY `idx_status` (`status`),
    KEY `idx_source` (`source`),
    KEY `idx_linked_entity` (`linked_entity_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Redaction cache for applied outputs
CREATE TABLE IF NOT EXISTS `privacy_redaction_cache` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `object_id` INT NOT NULL,
    `digital_object_id` INT DEFAULT NULL,
    `original_path` VARCHAR(500) NOT NULL,
    `redacted_path` VARCHAR(500) NOT NULL,
    `file_type` VARCHAR(22) COMMENT 'pdf, image' NOT NULL DEFAULT 'pdf',
    `regions_hash` VARCHAR(64) NOT NULL COMMENT 'SHA256 of applied region IDs',
    `region_count` INT NOT NULL DEFAULT 0,
    `file_size` BIGINT UNSIGNED DEFAULT NULL,
    `generated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `expires_at` DATETIME DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_object_hash` (`object_id`, `regions_hash`),
    KEY `idx_object` (`object_id`),
    KEY `idx_expires` (`expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- Merged in from database/core.sql on 2026-08-18.
--
-- It sat beside install.sql and was never run by install-plugin-schema.php, so
-- a clean install silently lacked whatever it defines. Our own instances had it
-- because someone applied the file by hand. A plugin's schema is install.sql.
--
-- Unguarded INSERTs are rewritten to INSERT IGNORE so re-running stays safe;
-- on a fresh database the result is identical.
-- ---------------------------------------------------------------------------

-- =====================================================
-- AHG Privacy Plugin - Core Schema (Regional Architecture)
-- Version: 2.0.0
--
-- This installs the core privacy tables without jurisdiction-specific data.
-- Jurisdictions are installed separately via:
--   php symfony privacy:jurisdiction --install=<code>
-- =====================================================

-- Drop ENUM constraints and recreate with VARCHAR for flexibility
-- This allows jurisdictions to be added dynamically

-- Privacy Jurisdiction Registry (defines available jurisdictions)
CREATE TABLE IF NOT EXISTS `privacy_jurisdiction_registry` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(30) NOT NULL,
  `name` VARCHAR(50) NOT NULL,
  `full_name` VARCHAR(255) NOT NULL,
  `country` VARCHAR(100) NOT NULL,
  `region` VARCHAR(50) DEFAULT 'International',
  `regulator` VARCHAR(255) DEFAULT NULL,
  `regulator_url` VARCHAR(500) DEFAULT NULL,
  `dsar_days` INT NOT NULL DEFAULT 30,
  `breach_hours` INT NOT NULL DEFAULT 72,
  `effective_date` DATE DEFAULT NULL,
  `related_laws` JSON DEFAULT NULL,
  `icon` VARCHAR(10) DEFAULT NULL,
  `default_currency` VARCHAR(3) DEFAULT 'USD',
  `is_installed` TINYINT(1) NOT NULL DEFAULT 0,
  `installed_at` DATETIME DEFAULT NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 0,
  `sort_order` INT DEFAULT 99,
  `config_data` JSON DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_jurisdiction_code` (`code`),
  KEY `idx_installed` (`is_installed`),
  KEY `idx_active` (`is_active`),
  KEY `idx_region` (`region`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Lawful Bases per Jurisdiction
CREATE TABLE IF NOT EXISTS `privacy_lawful_basis` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `jurisdiction_code` VARCHAR(30) NOT NULL,
  `code` VARCHAR(50) NOT NULL,
  `name` VARCHAR(255) NOT NULL,
  `description` TEXT,
  `legal_reference` VARCHAR(100) DEFAULT NULL,
  `requires_consent` TINYINT(1) DEFAULT 0,
  `requires_lia` TINYINT(1) DEFAULT 0 COMMENT 'Legitimate Interest Assessment',
  `is_active` TINYINT(1) DEFAULT 1,
  `sort_order` INT DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_jurisdiction_basis` (`jurisdiction_code`, `code`),
  KEY `idx_jurisdiction` (`jurisdiction_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Special Categories per Jurisdiction
CREATE TABLE IF NOT EXISTS `privacy_special_category` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `jurisdiction_code` VARCHAR(30) NOT NULL,
  `code` VARCHAR(50) NOT NULL,
  `name` VARCHAR(255) NOT NULL,
  `description` TEXT,
  `legal_reference` VARCHAR(100) DEFAULT NULL,
  `requires_explicit_consent` TINYINT(1) DEFAULT 1,
  `is_active` TINYINT(1) DEFAULT 1,
  `sort_order` INT DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_jurisdiction_category` (`jurisdiction_code`, `code`),
  KEY `idx_jurisdiction` (`jurisdiction_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Request Types per Jurisdiction
CREATE TABLE IF NOT EXISTS `privacy_request_type` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `jurisdiction_code` VARCHAR(30) NOT NULL,
  `code` VARCHAR(50) NOT NULL,
  `name` VARCHAR(255) NOT NULL,
  `description` TEXT,
  `legal_reference` VARCHAR(100) DEFAULT NULL,
  `response_days` INT DEFAULT NULL COMMENT 'Override jurisdiction default',
  `fee_allowed` TINYINT(1) DEFAULT 0,
  `is_active` TINYINT(1) DEFAULT 1,
  `sort_order` INT DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_jurisdiction_request` (`jurisdiction_code`, `code`),
  KEY `idx_jurisdiction` (`jurisdiction_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Jurisdiction Compliance Rules
CREATE TABLE IF NOT EXISTS `privacy_compliance_rule` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `jurisdiction_code` VARCHAR(30) NOT NULL,
  `category` VARCHAR(50) NOT NULL COMMENT 'dsar, breach, ropa, consent, retention',
  `code` VARCHAR(50) NOT NULL,
  `name` VARCHAR(255) NOT NULL,
  `description` TEXT,
  `check_type` VARCHAR(50) NOT NULL COMMENT 'required_field, value_check, date_check, custom',
  `field_name` VARCHAR(100) DEFAULT NULL,
  `condition` VARCHAR(255) DEFAULT NULL,
  `error_message` TEXT,
  `legal_reference` VARCHAR(100) DEFAULT NULL,
  `severity` VARCHAR(32) COMMENT 'error, warning, info' DEFAULT 'error',
  `is_active` TINYINT(1) DEFAULT 1,
  `sort_order` INT DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_jurisdiction_rule` (`jurisdiction_code`, `code`),
  KEY `idx_jurisdiction` (`jurisdiction_code`),
  KEY `idx_category` (`category`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- Active Jurisdiction Configuration (per repository/global)
CREATE TABLE IF NOT EXISTS `privacy_institution_config` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `repository_id` INT DEFAULT NULL COMMENT 'NULL = global',
  `jurisdiction_code` VARCHAR(30) NOT NULL,
  `organization_name` VARCHAR(255) DEFAULT NULL,
  `registration_number` VARCHAR(100) DEFAULT NULL,
  `privacy_officer_id` INT UNSIGNED DEFAULT NULL,
  `data_protection_email` VARCHAR(255) DEFAULT NULL,
  `dsar_response_days` INT DEFAULT NULL COMMENT 'Override jurisdiction default',
  `breach_notification_hours` INT DEFAULT NULL COMMENT 'Override jurisdiction default',
  `retention_default_years` INT DEFAULT 5,
  `settings` JSON DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_repository` (`repository_id`),
  KEY `idx_jurisdiction` (`jurisdiction_code`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;

-- =====================================================
-- Seed Available Jurisdictions (metadata only, not installed)
-- =====================================================

INSERT IGNORE INTO `privacy_jurisdiction_registry`
(`code`, `name`, `full_name`, `country`, `region`, `regulator`, `regulator_url`, `dsar_days`, `breach_hours`, `effective_date`, `icon`, `default_currency`, `is_installed`, `is_active`, `sort_order`)
VALUES
('popia', 'POPIA', 'Protection of Personal Information Act', 'South Africa', 'Africa', 'Information Regulator', 'https://inforegulator.org.za/', 30, 72, '2021-07-01', '🇿🇦', 'ZAR', 0, 0, 1),
('gdpr', 'GDPR', 'General Data Protection Regulation', 'European Union', 'Europe', 'European Data Protection Board', 'https://edpb.europa.eu/', 30, 72, '2018-05-25', '🇪🇺', 'EUR', 0, 0, 2),
('uk_gdpr', 'UK GDPR', 'UK General Data Protection Regulation', 'United Kingdom', 'Europe', 'Information Commissioner''s Office', 'https://ico.org.uk/', 30, 72, '2021-01-01', '🇬🇧', 'GBP', 0, 0, 3),
('pipeda', 'PIPEDA', 'Personal Information Protection and Electronic Documents Act', 'Canada', 'North America', 'Office of the Privacy Commissioner', 'https://www.priv.gc.ca/', 30, 72, '2000-01-01', '🇨🇦', 'CAD', 0, 0, 4),
('ccpa', 'CCPA/CPRA', 'California Consumer Privacy Act / California Privacy Rights Act', 'United States (California)', 'North America', 'California Privacy Protection Agency', 'https://cppa.ca.gov/', 45, 72, '2020-01-01', '🇺🇸', 'USD', 0, 0, 5),
('ndpa', 'NDPA', 'Nigeria Data Protection Act', 'Nigeria', 'Africa', 'Nigeria Data Protection Commission', 'https://ndpc.gov.ng/', 30, 72, '2023-06-14', '🇳🇬', 'NGN', 0, 0, 6),
('kenya_dpa', 'Kenya DPA', 'Data Protection Act', 'Kenya', 'Africa', 'Office of the Data Protection Commissioner', 'https://www.odpc.go.ke/', 30, 72, '2019-11-25', '🇰🇪', 'KES', 0, 0, 7),
('lgpd', 'LGPD', 'Lei Geral de Proteção de Dados', 'Brazil', 'South America', 'ANPD - Autoridade Nacional de Proteção de Dados', 'https://www.gov.br/anpd/', 15, 72, '2020-09-18', '🇧🇷', 'BRL', 0, 0, 8),
('australia_privacy', 'Privacy Act', 'Privacy Act 1988 (APPs)', 'Australia', 'Oceania', 'Office of the Australian Information Commissioner', 'https://www.oaic.gov.au/', 30, 72, '1988-12-01', '🇦🇺', 'AUD', 0, 0, 9),
('pdpa_sg', 'PDPA', 'Personal Data Protection Act', 'Singapore', 'Asia', 'Personal Data Protection Commission', 'https://www.pdpc.gov.sg/', 30, 72, '2012-10-15', '🇸🇬', 'SGD', 0, 0, 10)
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`);

-- =====================================================
-- Migration note: Run this after installation to migrate
-- existing jurisdiction data:
-- UPDATE privacy_jurisdiction_registry pjr
-- SET pjr.is_installed = 1, pjr.is_active = 1, pjr.installed_at = NOW()
-- WHERE pjr.code IN (SELECT code FROM privacy_jurisdiction WHERE is_active = 1);
-- =====================================================

-- Compliance autopilot (#153) needs the DPIA register on a fresh install too;
-- extension:install does not run database/migrations. Same as migrations/add_dpia_table.sql.
CREATE TABLE IF NOT EXISTS `privacy_dpia` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(255) NOT NULL,
  `processing_activity_id` INT UNSIGNED DEFAULT NULL COMMENT 'privacy_processing_activity.id (nullable until linked)',
  `description` TEXT DEFAULT NULL,
  `necessity_proportionality` TEXT DEFAULT NULL COMMENT 'Step 1: necessity and proportionality assessment',
  `risks_to_subjects` TEXT DEFAULT NULL COMMENT 'Step 2: identified risks to data subjects',
  `measures_to_mitigate` TEXT DEFAULT NULL COMMENT 'Step 3: mitigation measures',
  `residual_risks` TEXT DEFAULT NULL COMMENT 'Step 3: residual risk after mitigation',
  `dpo_opinion` TEXT DEFAULT NULL COMMENT 'Step 4: DPO consultation opinion',
  `dpo_consulted_at` DATE DEFAULT NULL,
  `completed_at` DATE DEFAULT NULL,
  `high_risk` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'auto-flag: special category / large-scale / biometric / cross-border',
  `signed_off_by_user_id` INT DEFAULT NULL,
  `signed_off_at` DATETIME DEFAULT NULL,
  `status` VARCHAR(16) NOT NULL DEFAULT 'draft' COMMENT 'draft, review, completed, archived',
  `created_by_user_id` INT DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_dpia_status` (`status`),
  KEY `idx_dpia_activity` (`processing_activity_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Compliance autopilot retention proposals (#153, same table as Heratio's,
-- heratio#1199): one row per data category found by the catalogue scan, for
-- the DPO to accept. A re-scan refreshes proposed rows, never accepted ones.
CREATE TABLE IF NOT EXISTS `ahg_retention_proposal` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `category` VARCHAR(64) NOT NULL COMMENT 'data category key, e.g. email, phone, national_id',
  `category_label` VARCHAR(191) NOT NULL,
  `records_affected` INT UNSIGNED NOT NULL DEFAULT 0,
  `retention_period` VARCHAR(191) NOT NULL,
  `legal_basis` TEXT,
  `disposal_action` VARCHAR(191) DEFAULT NULL,
  `rationale` TEXT,
  `source` VARCHAR(32) NOT NULL DEFAULT 'autopilot' COMMENT 'llm, heuristic',
  `status` VARCHAR(32) NOT NULL DEFAULT 'proposed' COMMENT 'proposed, accepted',
  `accepted_at` TIMESTAMP NULL DEFAULT NULL,
  `accepted_by` BIGINT UNSIGNED DEFAULT NULL,
  `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_retention_category` (`category`),
  KEY `idx_retention_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Embedded-metadata findings, DSAR scope and field redaction. Same as the three migrations that added them.
CREATE TABLE IF NOT EXISTS `ahg_pii_finding_embedded` (
  `id`                  INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `digital_object_id`   INT UNSIGNED NOT NULL,
  `pii_type`            VARCHAR(64) NOT NULL COMMENT 'ahg_dropdown.pii_type_embedded',
  `source_table`        VARCHAR(64) NOT NULL COMMENT 'digital_object_metadata | dam_iptc_metadata | media_metadata',
  `source_field`        VARCHAR(128) NOT NULL COMMENT 'Column / composite path that produced the hit',
  `source_value`        TEXT DEFAULT NULL COMMENT 'Raw matched value - redactable via UI',
  `confidence`          DECIMAL(3,2) NOT NULL DEFAULT 0.70,
  `resolution_status`   VARCHAR(32) NOT NULL DEFAULT 'pending' COMMENT 'ahg_dropdown.pii_resolution',
  `scanned_at`          DATETIME NOT NULL,
  `resolved_at`         DATETIME DEFAULT NULL,
  `resolved_by_user_id` INT DEFAULT NULL,
  `notes`               TEXT DEFAULT NULL,
  `created_at`          DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at`          DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_pii_emb_do` (`digital_object_id`),
  KEY `idx_pii_emb_type` (`pii_type`),
  KEY `idx_pii_emb_status` (`resolution_status`),
  UNIQUE KEY `uk_pii_emb_dedup` (`digital_object_id`, `pii_type`, `source_table`, `source_field`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `ahg_dropdown`
  (`taxonomy`, `taxonomy_label`, `taxonomy_section`, `code`, `label`, `sort_order`, `is_default`, `is_active`)
VALUES
  ('pii_type_embedded', 'Embedded PII type', 'privacy', 'gps_coordinate',  'GPS coordinate',      10, 0, 1),
  ('pii_type_embedded', 'Embedded PII type', 'privacy', 'person_name',     'Person name',         20, 0, 1),
  ('pii_type_embedded', 'Embedded PII type', 'privacy', 'person_contact',  'Person contact info', 30, 0, 1),
  ('pii_type_embedded', 'Embedded PII type', 'privacy', 'sensitive_date',  'Sensitive date',      40, 0, 1),
  ('pii_resolution',    'PII resolution',    'privacy', 'pending',   'Pending review',    10, 1, 1),
  ('pii_resolution',    'PII resolution',    'privacy', 'redacted',  'Redacted',          20, 0, 1),
  ('pii_resolution',    'PII resolution',    'privacy', 'cleared',   'Cleared (not PII)', 30, 0, 1),
  ('pii_resolution',    'PII resolution',    'privacy', 'escalated', 'Escalated to DPO',  40, 0, 1);

CREATE TABLE IF NOT EXISTS `privacy_dsar_object` (
  `id`                    INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `dsar_id`               INT UNSIGNED NOT NULL,
  `information_object_id` INT NOT NULL,
  `privacy_id`            INT UNSIGNED DEFAULT NULL COMMENT 'information_object_privacy.id once pre-populated',
  `created_by`            INT DEFAULT NULL COMMENT 'user.id',
  `created_at`            DATETIME DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_dsar_object` (`dsar_id`, `information_object_id`),
  KEY `idx_dsar_object_dsar` (`dsar_id`),
  KEY `idx_dsar_object_io` (`information_object_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `privacy_reason` (
  `id` TINYINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(50) NOT NULL UNIQUE,
  `label_en` VARCHAR(200) NOT NULL,
  `label_af` VARCHAR(200) DEFAULT NULL,
  `requires_review` TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'high-sensitivity reasons need dual review',
  `requires_legal_review` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'e.g. erasure requests need DPO sign-off',
  `sort_order` TINYINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `information_object_privacy` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `information_object_id` INT NOT NULL,
  `privacy_reason_id` TINYINT UNSIGNED DEFAULT NULL COMMENT 'privacy_reason.id',
  `redaction_status` VARCHAR(10) NOT NULL DEFAULT 'none' COMMENT 'none, partial, full, pending',
  `applied_by` INT DEFAULT NULL COMMENT 'user.id',
  `applied_at` DATETIME DEFAULT NULL,
  `legal_basis_reference` VARCHAR(500) DEFAULT NULL COMMENT 'e.g. POPIA s.37, GDPR Art.17(3)(e)',
  `notes` TEXT DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_iop_io` (`information_object_id`),
  KEY `idx_iop_status` (`redaction_status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `information_object_privacy_field` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `privacy_id` INT UNSIGNED NOT NULL COMMENT 'information_object_privacy.id',
  `field_name` VARCHAR(100) NOT NULL,
  `redaction_type` VARCHAR(16) NOT NULL DEFAULT 'full' COMMENT 'full, partial, pseudonymised',
  `redaction_pattern` VARCHAR(100) DEFAULT NULL COMMENT 'email_partial, phone_partial, id_last4',
  `reason` VARCHAR(500) NOT NULL,
  `is_sensitive` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'medical, biometric, financial',
  `reviewed_by` INT DEFAULT NULL COMMENT 'user.id',
  `reviewed_at` DATETIME DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_iopf_field` (`privacy_id`,`field_name`),
  KEY `idx_iopf_privacy` (`privacy_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `information_object_privacy_log` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `information_object_id` INT NOT NULL,
  `user_id` INT DEFAULT NULL,
  `action` VARCHAR(50) NOT NULL COMMENT 'served_redacted, served_full, field_added, field_removed, profile_set',
  `field_name` VARCHAR(100) DEFAULT NULL,
  `ip_address` VARCHAR(45) DEFAULT NULL,
  `user_agent` VARCHAR(500) DEFAULT NULL,
  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_iopl_io` (`information_object_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO `privacy_reason` (`code`,`label_en`,`requires_review`,`requires_legal_review`,`sort_order`) VALUES
('personal_data','Contains personal data',1,0,10),
('special_category','Special category data (GDPR Art.9 / POPIA s.26)',1,1,20),
('biometric','Biometric or facial recognition data',1,1,30),
('minor','Data subject is or may be a minor',1,1,40),
('legal_case','Related to legal proceedings',1,1,50),
('third_party','Contains third-party personal data',0,0,60),
('erasure_request','Data subject erasure request (GDPR Art.17 / POPIA s.24)',1,1,70),
('access_request','Data subject access request pending',1,0,80),
('cultural_sensitivity','Culturally sensitive personal data',1,0,90),
('confidential','Confidential personnel or institutional data',0,0,100);
