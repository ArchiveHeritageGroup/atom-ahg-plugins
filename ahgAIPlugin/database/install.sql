-- ---------------------------------------------------------------------------
-- Moved from atom-framework/database/install.sql.
-- These tables belong to ahgAIPlugin and are created when this plugin is installed,
-- rather than for every installation regardless of need. Ordered by dependency;
-- each table is followed by its own seed data.
-- ---------------------------------------------------------------------------

-- Table: actor_face_index
CREATE TABLE IF NOT EXISTS `actor_face_index` (
  `id` int NOT NULL AUTO_INCREMENT,
  `actor_id` int NOT NULL,
  `face_image_path` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Path to cropped face image',
  `source_image_path` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Original image path',
  `bounding_box` json DEFAULT NULL COMMENT '{"x":0,"y":0,"width":100,"height":100}',
  `face_encoding` blob COMMENT 'Face embedding vector for similarity matching',
  `encoding_version` varchar(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'Version of encoding algorithm',
  `confidence` float DEFAULT '1',
  `detection_backend` varchar(50) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'local/aws/azure/google',
  `attributes` json DEFAULT NULL COMMENT 'Age, gender, emotions, etc.',
  `landmarks` json DEFAULT NULL COMMENT 'Facial landmarks',
  `is_primary` tinyint(1) DEFAULT '0' COMMENT 'Primary face for this actor',
  `is_active` tinyint(1) DEFAULT '1',
  `is_verified` tinyint(1) DEFAULT '0' COMMENT 'Human verified match',
  `verified_by` int DEFAULT NULL,
  `verified_at` datetime DEFAULT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `created_by` int DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `verified_by` (`verified_by`),
  KEY `created_by` (`created_by`),
  KEY `idx_actor` (`actor_id`),
  KEY `idx_active` (`is_active`),
  KEY `idx_verified` (`is_verified`),
  KEY `idx_backend` (`detection_backend`),
  CONSTRAINT `actor_face_index_ibfk_1` FOREIGN KEY (`actor_id`) REFERENCES `actor` (`id`) ON DELETE CASCADE,
  CONSTRAINT `actor_face_index_ibfk_2` FOREIGN KEY (`verified_by`) REFERENCES `user` (`id`) ON DELETE SET NULL,
  CONSTRAINT `actor_face_index_ibfk_3` FOREIGN KEY (`created_by`) REFERENCES `user` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Table: digital_object_faces
CREATE TABLE IF NOT EXISTS `digital_object_faces` (
  `id` int NOT NULL AUTO_INCREMENT,
  `digital_object_id` int NOT NULL,
  `face_index` int DEFAULT '0' COMMENT 'Face number in image (0-based)',
  `face_image_path` varchar(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `bounding_box` json DEFAULT NULL,
  `confidence` float DEFAULT '0',
  `matched_actor_id` int DEFAULT NULL,
  `match_similarity` float DEFAULT NULL,
  `match_verified` tinyint(1) DEFAULT '0',
  `alternative_matches` json DEFAULT NULL,
  `attributes` json DEFAULT NULL,
  `is_identified` tinyint(1) DEFAULT '0',
  `identification_source` VARCHAR(34) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci DEFAULT NULL COMMENT 'auto, manual, verified',
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `identified_by` int DEFAULT NULL,
  `identified_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `identified_by` (`identified_by`),
  KEY `idx_digital_object` (`digital_object_id`),
  KEY `idx_matched_actor` (`matched_actor_id`),
  KEY `idx_identified` (`is_identified`),
  KEY `idx_confidence` (`confidence`),
  CONSTRAINT `digital_object_faces_ibfk_1` FOREIGN KEY (`digital_object_id`) REFERENCES `digital_object` (`id`) ON DELETE CASCADE,
  CONSTRAINT `digital_object_faces_ibfk_2` FOREIGN KEY (`matched_actor_id`) REFERENCES `actor` (`id`) ON DELETE SET NULL,
  CONSTRAINT `digital_object_faces_ibfk_3` FOREIGN KEY (`identified_by`) REFERENCES `user` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ============================================================================
-- ahgAIPlugin Database Tables
-- Version: 2.1.0
-- Last Updated: 2026-02-15
--
-- Consolidated AI Plugin: NER, Translation, Summarization, Spellcheck,
-- LLM Suggestions, Job Queue, Auto-Trigger
-- ============================================================================

-- ============================================================================
-- SECTION 1: SHARED TABLES (used by all AI features)
-- ============================================================================

-- AI Settings table (central settings for all AI features)
CREATE TABLE IF NOT EXISTS ahg_ai_settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    feature VARCHAR(50) NOT NULL DEFAULT 'general',
    setting_key VARCHAR(100) NOT NULL,
    setting_value TEXT DEFAULT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uk_feature_key (feature, setting_key),
    INDEX idx_ai_settings_feature (feature)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- API usage tracking table
CREATE TABLE IF NOT EXISTS ahg_ai_usage (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    feature VARCHAR(50) NOT NULL,
    user_id INT DEFAULT NULL,
    api_key VARCHAR(100) DEFAULT NULL,
    endpoint VARCHAR(100) NOT NULL,
    request_size INT DEFAULT 0,
    response_time_ms INT DEFAULT NULL,
    status_code INT DEFAULT 200,
    ip_address VARCHAR(45) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_ai_usage_feature (feature),
    INDEX idx_ai_usage_user (user_id),
    INDEX idx_ai_usage_date (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- SECTION 2: NER (Named Entity Recognition) TABLES
-- ============================================================================

-- Extraction jobs table
CREATE TABLE IF NOT EXISTS ahg_ner_extraction (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    object_id INT NOT NULL,
    backend_used VARCHAR(50) DEFAULT 'local',
    status VARCHAR(50) DEFAULT 'pending',
    entity_count INT DEFAULT 0,
    extracted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_ner_extraction_object (object_id),
    INDEX idx_ner_extraction_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Extracted entities table with review workflow
CREATE TABLE IF NOT EXISTS ahg_ner_entity (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    extraction_id BIGINT UNSIGNED NULL,
    object_id INT NOT NULL,
    entity_type VARCHAR(50) NOT NULL,
    entity_value VARCHAR(500) NOT NULL,
    original_value VARCHAR(500) DEFAULT NULL,
    original_type VARCHAR(50) DEFAULT NULL,
    correction_type VARCHAR(20) NOT NULL DEFAULT 'none' COMMENT 'none, value_edit, type_change, both, rejected, approved',
    training_exported TINYINT(1) DEFAULT 0,
    confidence DECIMAL(5,4) DEFAULT 1.0000,
    status VARCHAR(50) DEFAULT 'pending',
    linked_actor_id INT DEFAULT NULL,
    reviewed_by INT DEFAULT NULL,
    reviewed_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    language VARCHAR(10) DEFAULT NULL COMMENT 'ISO 639-1 code the entity was found in: en, af, zu, st; NULL before catalogue#295',
    INDEX idx_ner_entity_extraction (extraction_id),
    INDEX idx_ner_entity_object (object_id),
    INDEX idx_ner_entity_status (status),
    INDEX idx_ner_entity_type (entity_type),
    INDEX idx_ner_entity_correction (correction_type),
    INDEX idx_ner_entity_training (training_exported),
    FOREIGN KEY (extraction_id) REFERENCES ahg_ner_extraction(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Entity linking to AtoM actors
CREATE TABLE IF NOT EXISTS ahg_ner_entity_link (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    entity_id BIGINT UNSIGNED NOT NULL,
    actor_id INT NOT NULL,
    link_type VARCHAR(32) COMMENT 'exact, fuzzy, manual' DEFAULT 'manual',
    confidence DECIMAL(5,4) DEFAULT 1.0000,
    created_by INT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_ner_link_entity (entity_id),
    INDEX idx_ner_link_actor (actor_id),
    FOREIGN KEY (entity_id) REFERENCES ahg_ner_entity(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Why an entity was proposed and where it came from, shown to the reviewer.
-- Written by proposals that arrive through the API (GLAM MCP); extractor
-- entities have none.
CREATE TABLE IF NOT EXISTS ahg_ner_entity_evidence (
    entity_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
    evidence TEXT DEFAULT NULL COMMENT 'where in the record or which source supports it',
    sources JSON DEFAULT NULL COMMENT 'list of source URLs',
    authority JSON DEFAULT NULL COMMENT 'person/organisation details for a new authority record: dates_of_existence, history, places',
    created_by INT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (entity_id) REFERENCES ahg_ner_entity(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Relationships between people or organisations proposed through the API
-- (GLAM MCP), e.g. "is the spouse of" read from a family register. Each side is
-- an existing authority record (actor_id) or a name proposed on the same record
-- (entity_id, resolved once that name is linked). Approval writes an AtoM actor
-- relation and stores its id here.
CREATE TABLE IF NOT EXISTS ahg_relationship_proposal (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    object_id INT NOT NULL COMMENT 'information_object the relationship was read from',
    subject_name VARCHAR(500) NOT NULL,
    subject_actor_id INT DEFAULT NULL,
    subject_entity_id BIGINT UNSIGNED DEFAULT NULL COMMENT 'ahg_ner_entity.id',
    type_id INT NOT NULL COMMENT 'term in Actor relation type (taxonomy 55), read subject-type-object',
    object_name VARCHAR(500) NOT NULL,
    object_actor_id INT DEFAULT NULL,
    object_entity_id BIGINT UNSIGNED DEFAULT NULL COMMENT 'ahg_ner_entity.id',
    date_text VARCHAR(255) DEFAULT NULL,
    start_date DATE DEFAULT NULL,
    end_date DATE DEFAULT NULL,
    evidence TEXT DEFAULT NULL,
    sources JSON DEFAULT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'pending' COMMENT 'pending, approved, rejected',
    relation_id INT DEFAULT NULL COMMENT 'relation.id written on approval',
    proposed_via VARCHAR(50) DEFAULT NULL,
    created_by INT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    reviewed_by INT DEFAULT NULL,
    reviewed_at TIMESTAMP NULL,
    review_notes TEXT DEFAULT NULL,
    INDEX idx_relprop_object (object_id),
    INDEX idx_relprop_status (status),
    INDEX idx_relprop_created_by (created_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- NER-specific settings (legacy table, retained for backward compatibility)
CREATE TABLE IF NOT EXISTS ahg_ner_settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    setting_key VARCHAR(100) NOT NULL UNIQUE,
    setting_value TEXT DEFAULT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_ner_settings_key (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- NER-specific usage tracking (legacy table, retained for backward compatibility)
CREATE TABLE IF NOT EXISTS ahg_ner_usage (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT DEFAULT NULL,
    api_key VARCHAR(100) DEFAULT NULL,
    endpoint VARCHAR(100) NOT NULL,
    request_size INT DEFAULT 0,
    response_time_ms INT DEFAULT NULL,
    status_code INT DEFAULT 200,
    ip_address VARCHAR(45) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_ner_usage_user (user_id),
    INDEX idx_ner_usage_endpoint (endpoint),
    INDEX idx_ner_usage_date (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- SECTION 3: SPELLCHECK TABLES
-- ============================================================================

-- Spellcheck results per information object
CREATE TABLE IF NOT EXISTS ahg_spellcheck_result (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    object_id INT NOT NULL,
    errors_json JSON DEFAULT NULL,
    error_count INT DEFAULT 0,
    status VARCHAR(38) COMMENT 'pending, reviewed, ignored' DEFAULT 'pending',
    reviewed_by INT DEFAULT NULL,
    reviewed_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_spellcheck_object (object_id),
    INDEX idx_spellcheck_status (status),
    INDEX idx_spellcheck_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- SECTION 4: TRANSLATION TABLES
-- ============================================================================

-- Translation queue for batch jobs
CREATE TABLE IF NOT EXISTS ahg_translation_queue (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    object_id INT NOT NULL,
    source_culture VARCHAR(10) NOT NULL,
    target_culture VARCHAR(10) NOT NULL,
    fields TEXT NOT NULL COMMENT 'JSON array of fields to translate',
    status VARCHAR(50) COMMENT 'pending, processing, completed, failed' DEFAULT 'pending',
    error_message TEXT DEFAULT NULL,
    created_by INT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    processed_at TIMESTAMP NULL,
    INDEX idx_translation_queue_status (status),
    INDEX idx_translation_queue_object (object_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Translation log/audit
CREATE TABLE IF NOT EXISTS ahg_translation_log (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    object_id INT NOT NULL,
    field_name VARCHAR(100) NOT NULL,
    source_culture VARCHAR(10) NOT NULL,
    target_culture VARCHAR(10) NOT NULL,
    source_text TEXT DEFAULT NULL,
    translated_text TEXT DEFAULT NULL,
    translation_engine VARCHAR(50) DEFAULT 'argos',
    created_by INT DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_translation_log_object (object_id),
    INDEX idx_translation_log_cultures (source_culture, target_culture)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- SECTION 5: LLM DESCRIPTION SUGGESTION TABLES
-- ============================================================================

-- LLM Provider Configurations (Ollama, OpenAI, Anthropic)
CREATE TABLE IF NOT EXISTS ahg_llm_config (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    provider VARCHAR(50) NOT NULL,              -- 'ollama', 'openai', 'anthropic'
    name VARCHAR(100) NOT NULL UNIQUE,
    is_active TINYINT(1) DEFAULT 1,
    is_default TINYINT(1) DEFAULT 0,
    endpoint_url VARCHAR(500),                  -- 'http://localhost:11434'
    api_key_encrypted TEXT,                     -- Encrypted API key (NULL for Ollama)
    model VARCHAR(100) NOT NULL,                -- 'llama3.1:8b', 'gpt-4o-mini', 'claude-3-haiku-20240307'
    max_tokens INT DEFAULT 2000,
    temperature DECIMAL(3,2) DEFAULT 0.70,
    timeout_seconds INT DEFAULT 120,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_llm_config_provider (provider),
    INDEX idx_llm_config_active (is_active),
    INDEX idx_llm_config_default (is_default)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Prompt Templates for different description contexts
CREATE TABLE IF NOT EXISTS ahg_prompt_template (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    slug VARCHAR(100) NOT NULL UNIQUE,
    system_prompt TEXT NOT NULL,
    user_prompt_template TEXT NOT NULL,         -- Contains {title}, {ocr_text}, etc.
    level_of_description VARCHAR(50),           -- NULL=all, or 'fonds','series','file','item'
    repository_id INT,                          -- NULL=global
    is_default TINYINT(1) DEFAULT 0,
    is_active TINYINT(1) DEFAULT 1,
    include_ocr TINYINT(1) DEFAULT 1,
    max_ocr_chars INT DEFAULT 8000,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_prompt_template_level (level_of_description),
    INDEX idx_prompt_template_repo (repository_id),
    INDEX idx_prompt_template_default (is_default),
    INDEX idx_prompt_template_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Description Suggestions with review workflow
CREATE TABLE IF NOT EXISTS ahg_description_suggestion (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    object_id INT NOT NULL,
    suggested_text TEXT NOT NULL,
    existing_text TEXT,
    prompt_template_id INT UNSIGNED,
    llm_config_id INT UNSIGNED,
    source_data JSON,                           -- {has_ocr: true, fields: [...]}
    status VARCHAR(47) COMMENT 'pending, approved, rejected, edited' DEFAULT 'pending',
    edited_text TEXT,
    reviewed_by INT,
    reviewed_at TIMESTAMP NULL,
    review_notes TEXT,
    generation_time_ms INT,
    tokens_used INT,
    model_used VARCHAR(100),
    created_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    expires_at TIMESTAMP NULL,
    INDEX idx_suggestion_object (object_id),
    INDEX idx_suggestion_status (status),
    INDEX idx_suggestion_created (created_at),
    INDEX idx_suggestion_template (prompt_template_id),
    INDEX idx_suggestion_llm (llm_config_id),
    FOREIGN KEY (prompt_template_id) REFERENCES ahg_prompt_template(id) ON DELETE SET NULL,
    FOREIGN KEY (llm_config_id) REFERENCES ahg_llm_config(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- SECTION 6: AI JOB QUEUE TABLES
-- ============================================================================

-- Batch Jobs (container for multiple job items)
CREATE TABLE IF NOT EXISTS ahg_ai_batch (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    description TEXT,
    task_types JSON NOT NULL,                    -- ["ner", "summarize", "suggest", "translate", "spellcheck"]
    status VARCHAR(66) COMMENT 'pending, running, paused, completed, failed, cancelled' DEFAULT 'pending',
    priority TINYINT DEFAULT 5,                  -- 1=highest, 10=lowest
    total_items INT DEFAULT 0,
    completed_items INT DEFAULT 0,
    failed_items INT DEFAULT 0,
    progress_percent DECIMAL(5,2) DEFAULT 0.00,

    -- Resource throttling
    max_concurrent INT DEFAULT 5,                -- Max parallel jobs
    delay_between_ms INT DEFAULT 1000,           -- Delay between jobs (ms)
    max_retries INT DEFAULT 3,                   -- Max retries per item

    -- Scheduling
    scheduled_at TIMESTAMP NULL,                 -- When to start (NULL = immediate)
    started_at TIMESTAMP NULL,
    completed_at TIMESTAMP NULL,
    estimated_completion TIMESTAMP NULL,

    -- Options
    options JSON,                                -- Task-specific options

    -- Audit
    created_by INT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_batch_status (status),
    INDEX idx_batch_priority (priority),
    INDEX idx_batch_scheduled (scheduled_at),
    INDEX idx_batch_created_by (created_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Individual Job Items within a Batch
CREATE TABLE IF NOT EXISTS ahg_ai_job (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    batch_id BIGINT UNSIGNED NOT NULL,
    object_id INT NOT NULL,
    task_type VARCHAR(50) NOT NULL,              -- 'ner', 'summarize', 'suggest', 'translate', 'spellcheck', 'ocr'
    status VARCHAR(64) COMMENT 'pending, queued, running, completed, failed, skipped' DEFAULT 'pending',
    priority TINYINT DEFAULT 5,

    -- Execution
    gearman_handle VARCHAR(255),                 -- Gearman job handle
    worker_id VARCHAR(100),                      -- Worker that processed this
    attempt_count INT DEFAULT 0,

    -- Results
    result_data JSON,                            -- Task-specific results
    error_message TEXT,
    error_code VARCHAR(50),

    -- Timing
    queued_at TIMESTAMP NULL,
    started_at TIMESTAMP NULL,
    completed_at TIMESTAMP NULL,
    processing_time_ms INT,

    -- Audit
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    INDEX idx_job_batch (batch_id),
    INDEX idx_job_object (object_id),
    INDEX idx_job_status (status),
    INDEX idx_job_task_type (task_type),
    INDEX idx_job_batch_status (batch_id, status),
    FOREIGN KEY (batch_id) REFERENCES ahg_ai_batch(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Job Event Log (for tracking progress and debugging)
CREATE TABLE IF NOT EXISTS ahg_ai_job_log (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    batch_id BIGINT UNSIGNED,
    job_id BIGINT UNSIGNED,
    event_type VARCHAR(50) NOT NULL,             -- 'started', 'completed', 'failed', 'retry', 'paused', 'resumed'
    message TEXT,
    details JSON,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_job_log_batch (batch_id),
    INDEX idx_job_log_job (job_id),
    INDEX idx_job_log_type (event_type),
    INDEX idx_job_log_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- SECTION 7: AUTO-TRIGGER ON UPLOAD
-- ============================================================================

-- Pending extraction queue (fallback when Gearman unavailable)
CREATE TABLE IF NOT EXISTS ahg_ai_pending_extraction (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    object_id INT NOT NULL,
    digital_object_id INT DEFAULT NULL,
    task_type VARCHAR(50) NOT NULL DEFAULT 'ner',
    status VARCHAR(50) COMMENT 'pending, processing, completed, failed' DEFAULT 'pending',
    attempt_count INT DEFAULT 0,
    error_message TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    processed_at TIMESTAMP NULL,
    INDEX idx_pending_status (status),
    INDEX idx_pending_object (object_id),
    INDEX idx_pending_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Auto-trigger log for tracking and debugging
CREATE TABLE IF NOT EXISTS ahg_ai_auto_trigger_log (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    object_id INT NOT NULL,
    digital_object_id INT DEFAULT NULL,
    task_type VARCHAR(50) NOT NULL,
    status VARCHAR(50) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_auto_trigger_object (object_id),
    INDEX idx_auto_trigger_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================================
-- SECTION 8: DEFAULT SEED DATA - ahg_ai_settings
-- ============================================================================

INSERT IGNORE INTO ahg_ai_settings (id, feature, setting_key, setting_value) VALUES
    -- General AI settings
    (1, 'general', 'api_url', 'https://ai.theahg.co.za/ai/v1'),
    (2, 'general', 'api_key', ''),
    (3, 'general', 'api_timeout', '60'),

    -- NER settings
    (4, 'ner', 'enabled', '1'),
    (5, 'ner', 'auto_link_exact', '0'),
    (6, 'ner', 'confidence_threshold', '0.85'),
    (7, 'ner', 'enabled_entity_types', '["PERSON","ORG","GPE","DATE"]'),

    -- Summarization settings
    (8, 'summarize', 'enabled', '1'),
    (9, 'summarize', 'max_length', '1000'),
    (10, 'summarize', 'min_length', '100'),
    (11, 'summarize', 'target_field', 'scope_and_content'),

    -- Translation settings
    (12, 'translate', 'enabled', '1'),
    (13, 'translate', 'engine', 'argos'),
    (14, 'translate', 'supported_languages', '["en","af","fr","nl","pt","es","de"]'),
    (15, 'translate', 'auto_install_packages', '0'),

    -- Spellcheck settings
    (16, 'spellcheck', 'enabled', '1'),
    (17, 'spellcheck', 'language', 'en'),
    (18, 'spellcheck', 'ignore_capitalized', '1'),

    -- Suggest (LLM description) settings
    (19, 'suggest', 'enabled', '1'),
    (20, 'suggest', 'require_review', '1'),
    (21, 'suggest', 'auto_expire_days', '30'),

    -- Job Queue settings
    (80, 'jobqueue', 'enabled', '1'),
    (81, 'jobqueue', 'default_max_concurrent', '5'),
    (82, 'jobqueue', 'default_delay_ms', '1000'),
    (83, 'jobqueue', 'default_max_retries', '3'),
    (84, 'jobqueue', 'auto_cleanup_days', '30');

-- Additional suggest settings (no explicit IDs, use INSERT IGNORE on unique key)
INSERT IGNORE INTO ahg_ai_settings (feature, setting_key, setting_value) VALUES
    ('suggest', 'default_llm_config', '1'),
    ('suggest', 'default_template', '1'),
    ('suggest', 'max_pending_per_object', '3');

-- Additional job queue settings
INSERT IGNORE INTO ahg_ai_settings (feature, setting_key, setting_value) VALUES
    ('jobqueue', 'pause_on_high_load', '1'),
    ('jobqueue', 'high_load_threshold', '80'),
    ('jobqueue', 'notification_email', ''),
    ('jobqueue', 'notify_on_complete', '0'),
    ('jobqueue', 'notify_on_failure', '1');

-- NER auto-trigger settings
INSERT IGNORE INTO ahg_ai_settings (feature, setting_key, setting_value) VALUES
    ('ner', 'auto_trigger_on_upload', '0'),
    ('ner', 'auto_trigger_mime_types', '["application/pdf","text/plain"]'),
    ('ner', 'auto_trigger_min_file_size', '100'),
    ('ner', 'auto_trigger_max_file_size', '52428800');

-- ============================================================================
-- SECTION 9: DEFAULT SEED DATA - ahg_ner_settings
-- ============================================================================

INSERT IGNORE INTO ahg_ner_settings (id, setting_key, setting_value) VALUES
    (1, 'backend', 'local'),
    (2, 'api_url', 'https://ai.theahg.co.za/ai/v1'),
    (3, 'api_key', ''),
    (4, 'auto_extract', '0'),
    (5, 'require_review', '1'),
    (6, 'ner_enabled', '1'),
    (7, 'summarizer_enabled', '1'),
    (8, 'spellcheck_enabled', '0'),
    (9, 'processing_mode', 'job'),
    (10, 'summary_field', 'scopeAndContent'),
    (11, 'api_timeout', '60'),
    (12, 'auto_extract_on_upload', '0'),
    (18, 'extract_from_pdf', '1'),
    (19, 'translation_enabled', '1');

-- ============================================================================
-- SECTION 10: DEFAULT SEED DATA - ahg_llm_config
-- ============================================================================

-- Default: the AHG AI gateway (#242). AI calls go through the gateway, never
-- straight to an Ollama port; the key is the one set under AI Services.
INSERT IGNORE INTO ahg_llm_config (id, provider, name, is_active, is_default, endpoint_url, api_key_encrypted, model, max_tokens, temperature, timeout_seconds)
VALUES (1, 'gateway', 'AHG AI gateway', 1, 1, 'https://ai.theahg.co.za/ai/v1', NULL, 'qwen3:14b', 2000, 0.70, 120);

-- OpenAI placeholder (disabled by default, needs API key)
INSERT IGNORE INTO ahg_llm_config (id, provider, name, is_active, is_default, endpoint_url, api_key_encrypted, model, max_tokens, temperature, timeout_seconds)
VALUES (2, 'openai', 'OpenAI GPT-4o-mini', 0, 0, 'https://api.openai.com/v1', NULL, 'gpt-4o-mini', 2000, 0.70, 60);

-- Anthropic placeholder (disabled by default, needs API key)
INSERT IGNORE INTO ahg_llm_config (id, provider, name, is_active, is_default, endpoint_url, api_key_encrypted, model, max_tokens, temperature, timeout_seconds)
VALUES (3, 'anthropic', 'Anthropic Claude Haiku', 0, 0, 'https://api.anthropic.com/v1', NULL, 'claude-3-haiku-20240307', 2000, 0.70, 60);

-- ============================================================================
-- SECTION 11: DEFAULT PROMPT TEMPLATES
-- ============================================================================

-- Standard Archival Description Template
INSERT IGNORE INTO ahg_prompt_template (name, slug, system_prompt, user_prompt_template, level_of_description, is_default, is_active, include_ocr, max_ocr_chars)
VALUES (
    'Standard Archival Description',
    'standard-archival',
    'You are an expert archivist creating scope and content descriptions for archival records. Write professional, objective descriptions following ISAD(G) standards. Focus on:
- What the materials document
- The activities, functions, or transactions they record
- Any significant persons, organizations, places, or events mentioned
- The date range and extent of materials
- The arrangement and organization

Write in third person, past tense. Be concise but comprehensive. Do not include subjective assessments or opinions.',
    'Create a scope and content description for the following archival record:

Title: {title}
Reference Code: {identifier}
Level of Description: {level_of_description}
Date Range: {date_range}
Creator: {creator}
Repository: {repository}

{existing_metadata}

{ocr_section}

Based on the above information, write a professional scope and content description (2-4 paragraphs).',
    NULL,
    1,
    1,
    1,
    8000
);

-- Item-Level OCR Focus Template
INSERT IGNORE INTO ahg_prompt_template (name, slug, system_prompt, user_prompt_template, level_of_description, is_default, is_active, include_ocr, max_ocr_chars)
VALUES (
    'Item-Level with OCR',
    'item-ocr',
    'You are an expert archivist creating item-level descriptions based primarily on OCR text extracted from documents. Your task is to:
- Summarize the main content and purpose of the document
- Identify key persons, organizations, and places mentioned
- Note significant dates and events
- Describe the document type and any notable features

Write in third person, past tense. Be concise and accurate. If the OCR text is fragmentary, acknowledge limitations.',
    'Create a scope and content description for this item:

Title: {title}
Reference Code: {identifier}
Date: {date_range}
Document Type: {extent_and_medium}

The following OCR text was extracted from the document:
---
{ocr_text}
---

Based on the document content, write a scope and content description (1-2 paragraphs) summarizing what this document contains and its significance.',
    'item',
    0,
    1,
    1,
    12000
);

-- Photograph/Image Description Template
INSERT IGNORE INTO ahg_prompt_template (name, slug, system_prompt, user_prompt_template, level_of_description, is_default, is_active, include_ocr, max_ocr_chars)
VALUES (
    'Photograph Description',
    'photograph',
    'You are an expert archivist creating descriptions for historical photographs. Focus on:
- The subject matter and scene depicted
- Identifiable persons, places, and events
- The photographic technique and format
- Historical context and significance

Write in third person, past tense. Be objective and descriptive. Note any inscriptions, captions, or annotations.',
    'Create a scope and content description for this photograph:

Title: {title}
Reference Code: {identifier}
Date: {date_range}
Physical Description: {extent_and_medium}
Creator: {creator}

{existing_metadata}

{ocr_section}

Based on the available information, write a scope and content description (1-2 paragraphs) for this photograph.',
    'item',
    0,
    1,
    1,
    4000
);

-- ============================================================================
-- SECTION 12: MIGRATION - Move data from old ahg_ner_settings if exists
-- ============================================================================

SET @ner_settings_exists = (SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 'ahg_ner_settings');

SET @migration_sql = IF(@ner_settings_exists > 0,
    'INSERT IGNORE INTO ahg_ai_settings (feature, setting_key, setting_value) SELECT CASE WHEN setting_key LIKE ''summarizer_%'' THEN ''summarize'' ELSE ''ner'' END, CASE WHEN setting_key = ''summarizer_max_length'' THEN ''max_length'' WHEN setting_key = ''summarizer_min_length'' THEN ''min_length'' ELSE setting_key END, setting_value FROM ahg_ner_settings WHERE setting_key NOT IN (''api_url'', ''api_key'', ''api_timeout'')',
    'SELECT 1'
);

PREPARE migration_stmt FROM @migration_sql;
EXECUTE migration_stmt;
DEALLOCATE PREPARE migration_stmt;

-- ============================================================
-- DONUT document understanding (parity) (registered for fresh installs)
-- ============================================================
-- ============================================================================
-- ahgAIPlugin - DONUT Document Understanding tables
-- ============================================================================
-- Stores structured document-parsing results returned by the DONUT model
-- (served by the ahg-ai python service, default host .115:5008).
-- No ENUM columns; no FOREIGN KEY to core AtoM tables; never touches
-- atom_plugin. Provenance rows are written best-effort into ahg_ai_inference
-- (owned by ahgProvenancePlugin) at runtime - that table is NOT created here.
-- ============================================================================

CREATE TABLE IF NOT EXISTS ahg_donut_extraction (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    information_object_id BIGINT UNSIGNED DEFAULT NULL COMMENT 'Linked IO id once finalised; NULL while pending',
    source_filename VARCHAR(255) DEFAULT NULL COMMENT 'Original document image filename',
    input_hash CHAR(64) DEFAULT NULL COMMENT 'sha256 of the source image bytes',
    doc_type VARCHAR(64) DEFAULT NULL COMMENT 'Classified document type as reported by DONUT',
    confidence DECIMAL(6,5) DEFAULT NULL COMMENT 'Normalised 0.0-1.0 confidence; NULL when not exposed',
    needs_review TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 when the model flags low confidence',
    fields_json JSON DEFAULT NULL COMMENT 'Flattened name => value structured field map',
    raw_json JSON DEFAULT NULL COMMENT 'Full raw gateway payload for audit/replay',
    model_name VARCHAR(255) DEFAULT NULL COMMENT 'Model identifier reported by the gateway',
    model_version VARCHAR(64) DEFAULT NULL COMMENT 'Model version string',
    service_url VARCHAR(255) DEFAULT NULL COMMENT 'Gateway base URL the call was made against',
    elapsed_ms INT DEFAULT NULL COMMENT 'Call latency in milliseconds',
    status VARCHAR(20) NOT NULL DEFAULT 'extracted' COMMENT 'extracted, needs_review, finalised, rejected',
    user_id INT DEFAULT NULL COMMENT 'Triggering user when known',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_donut_io (information_object_id),
    INDEX idx_donut_status (status),
    INDEX idx_donut_hash (input_hash),
    INDEX idx_donut_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Default settings for the DONUT feature (idempotent).
INSERT INTO ahg_ai_settings (feature, setting_key, setting_value)
VALUES
    ('donut', 'enabled', '1'),
    ('donut', 'donut_service_url', 'https://ai.theahg.co.za/ai/v1/donut'),
    ('donut', 'donut_timeout', '60')
ON DUPLICATE KEY UPDATE setting_key = setting_key;

-- ============================================================================
-- AI Cataloguer (#149 strand) - full-record AI draft storage
-- ============================================================================
CREATE TABLE IF NOT EXISTS ahg_catalog_draft (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    object_id INT NOT NULL,
    draft_json LONGTEXT NOT NULL,
    model VARCHAR(120) DEFAULT NULL,
    tokens_used INT DEFAULT 0,
    status VARCHAR(20) NOT NULL DEFAULT 'draft' COMMENT 'draft, applied, discarded',
    applied_fields JSON DEFAULT NULL,
    created_by INT DEFAULT NULL,
    applied_by INT DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    applied_at DATETIME DEFAULT NULL,
    INDEX idx_catalog_object (object_id),
    INDEX idx_catalog_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
-- Researcher Copilot (#149 strand) - persistent research sessions over the
-- collection RAG assistant (#121). Idempotent.

CREATE TABLE IF NOT EXISTS ahg_research_session (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    title VARCHAR(255) NOT NULL DEFAULT 'New research session',
    culture VARCHAR(10) NOT NULL DEFAULT 'en',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_research_session_user (user_id),
    INDEX idx_research_session_updated (updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ahg_research_message (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    session_id BIGINT UNSIGNED NOT NULL,
    role VARCHAR(12) NOT NULL COMMENT 'user, assistant',
    content MEDIUMTEXT NOT NULL,
    sources_json TEXT DEFAULT NULL COMMENT 'JSON array of {slug,title}',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_research_message_session (session_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Merged in from database/install_donut.sql on 2026-08-18.
--
-- It sat beside install.sql and was never run by install-plugin-schema.php, so
-- a clean install silently lacked whatever it defines. Our own instances had it
-- because someone applied the file by hand. A plugin's schema is install.sql.
--
-- Unguarded INSERTs are rewritten to INSERT IGNORE so re-running stays safe;
-- on a fresh database the result is identical.
-- ---------------------------------------------------------------------------

-- ============================================================================
-- ahgAIPlugin - DONUT Document Understanding tables
-- ============================================================================
-- Stores structured document-parsing results returned by the DONUT model
-- (served by the ahg-ai python service, default host .115:5008).
-- No ENUM columns; no FOREIGN KEY to core AtoM tables; never touches
-- atom_plugin. Provenance rows are written best-effort into ahg_ai_inference
-- (owned by ahgProvenancePlugin) at runtime - that table is NOT created here.
-- ============================================================================

CREATE TABLE IF NOT EXISTS ahg_donut_extraction (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    information_object_id BIGINT UNSIGNED DEFAULT NULL COMMENT 'Linked IO id once finalised; NULL while pending',
    source_filename VARCHAR(255) DEFAULT NULL COMMENT 'Original document image filename',
    input_hash CHAR(64) DEFAULT NULL COMMENT 'sha256 of the source image bytes',
    doc_type VARCHAR(64) DEFAULT NULL COMMENT 'Classified document type as reported by DONUT',
    confidence DECIMAL(6,5) DEFAULT NULL COMMENT 'Normalised 0.0-1.0 confidence; NULL when not exposed',
    needs_review TINYINT(1) NOT NULL DEFAULT 0 COMMENT '1 when the model flags low confidence',
    fields_json JSON DEFAULT NULL COMMENT 'Flattened name => value structured field map',
    raw_json JSON DEFAULT NULL COMMENT 'Full raw gateway payload for audit/replay',
    model_name VARCHAR(255) DEFAULT NULL COMMENT 'Model identifier reported by the gateway',
    model_version VARCHAR(64) DEFAULT NULL COMMENT 'Model version string',
    service_url VARCHAR(255) DEFAULT NULL COMMENT 'Gateway base URL the call was made against',
    elapsed_ms INT DEFAULT NULL COMMENT 'Call latency in milliseconds',
    status VARCHAR(20) NOT NULL DEFAULT 'extracted' COMMENT 'extracted, needs_review, finalised, rejected',
    user_id INT DEFAULT NULL COMMENT 'Triggering user when known',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_donut_io (information_object_id),
    INDEX idx_donut_status (status),
    INDEX idx_donut_hash (input_hash),
    INDEX idx_donut_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Default settings for the DONUT feature (idempotent).
INSERT IGNORE INTO ahg_ai_settings (feature, setting_key, setting_value)
VALUES
    ('donut', 'enabled', '1'),
    ('donut', 'donut_service_url', 'https://ai.theahg.co.za/ai/v1/donut'),
    ('donut', 'donut_timeout', '60')
ON DUPLICATE KEY UPDATE setting_key = setting_key;

-- ---------------------------------------------------------------------------
-- Merged in from database/migrate_ai_assistant_extras.sql on 2026-08-18.
--
-- It sat beside install.sql and was never run by install-plugin-schema.php, so
-- a clean install silently lacked whatever it defines. Our own instances had it
-- because someone applied the file by hand. A plugin's schema is install.sql.
--
-- Unguarded INSERTs are rewritten to INSERT IGNORE so re-running stays safe;
-- on a fresh database the result is identical.
-- ---------------------------------------------------------------------------

-- ahgAIPlugin - AI assistant extras (DB-audit archive build-order #4)
-- Two genuinely-missing tables ported from Heratio:
--   1. ahg_ai_chatbot_message - persist #121 collection-chatbot conversation turns
--   2. ahg_translation_memory  - translation-memory reuse for ai:translate
-- Run-once, additive. No INSERT INTO atom_plugin (ahgAIPlugin is already enabled).
-- NOTE: `role` is VARCHAR not ENUM per project rule #5 (no ENUM columns).

CREATE TABLE IF NOT EXISTS `ahg_ai_chatbot_message` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `session_id` VARCHAR(64) NOT NULL,
    `role` VARCHAR(20) NOT NULL DEFAULT 'user' COMMENT 'user, assistant, system',
    `content` TEXT NOT NULL,
    `sources` JSON DEFAULT NULL,
    `grounding_score` FLOAT(5,4) DEFAULT NULL,
    `model` VARCHAR(100) DEFAULT NULL,
    `tokens_in` INT UNSIGNED DEFAULT NULL,
    `tokens_out` INT UNSIGNED DEFAULT NULL,
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `ix_session` (`session_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `ahg_translation_memory` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `source_text_hash` CHAR(64) NOT NULL COMMENT 'sha256 hex of the source text',
    `source_lang` CHAR(8) NOT NULL DEFAULT '',
    `target_lang` CHAR(8) NOT NULL,
    `source_text` TEXT NOT NULL,
    `target_text` TEXT NOT NULL,
    `provenance` VARCHAR(32) NOT NULL DEFAULT 'machine' COMMENT 'machine, human, reviewed',
    `confidence` FLOAT DEFAULT NULL,
    `hit_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `last_used_at` TIMESTAMP NULL DEFAULT NULL,
    `created_at` TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_tm_hash_target` (`source_text_hash`, `target_lang`),
    KEY `idx_tm_target` (`target_lang`),
    KEY `idx_tm_provenance` (`provenance`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Merged in from database/migrate_catalog_draft.sql on 2026-08-18.
--
-- It sat beside install.sql and was never run by install-plugin-schema.php, so
-- a clean install silently lacked whatever it defines. Our own instances had it
-- because someone applied the file by hand. A plugin's schema is install.sql.
--
-- Unguarded INSERTs are rewritten to INSERT IGNORE so re-running stays safe;
-- on a fresh database the result is identical.
-- ---------------------------------------------------------------------------

-- AI Cataloguer (#149 strand) - full-record AI draft storage. Idempotent.

CREATE TABLE IF NOT EXISTS ahg_catalog_draft (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    object_id INT NOT NULL,
    draft_json LONGTEXT NOT NULL,
    model VARCHAR(120) DEFAULT NULL,
    tokens_used INT DEFAULT 0,
    status VARCHAR(20) NOT NULL DEFAULT 'draft' COMMENT 'draft, applied, discarded',
    applied_fields JSON DEFAULT NULL,
    created_by INT DEFAULT NULL,
    applied_by INT DEFAULT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    applied_at DATETIME DEFAULT NULL,
    INDEX idx_catalog_object (object_id),
    INDEX idx_catalog_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Merged in from database/migrate_iiif_ai.sql on 2026-08-18.
--
-- It sat beside install.sql and was never run by install-plugin-schema.php, so
-- a clean install silently lacked whatever it defines. Our own instances had it
-- because someone applied the file by hand. A plugin's schema is install.sql.
--
-- Unguarded INSERTs are rewritten to INSERT IGNORE so re-running stays safe;
-- on a fresh database the result is identical.
-- ---------------------------------------------------------------------------

-- ============================================================================
-- IIIF AI Extraction Migration
-- Date: 2026-03-08
-- Issue: #220 - AI-Powered IIIF Content Extraction
--
-- Creates ai_iiif_extraction table for tracking extraction pipeline results
-- and seeds iiif_ai settings into ahg_ai_settings.
-- ============================================================================

-- Extraction tracking table
CREATE TABLE IF NOT EXISTS `ai_iiif_extraction` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `information_object_id` INT NOT NULL COMMENT 'FK to information_object.id',
    `iiif_canvas_id` BIGINT UNSIGNED DEFAULT NULL COMMENT 'FK to iiif_canvas.id (optional)',
    `extraction_type` VARCHAR(50) NOT NULL COMMENT 'ocr, ner, translate, summarize, face',
    `status` VARCHAR(20) NOT NULL DEFAULT 'pending' COMMENT 'pending, processing, completed, failed',
    `input_source` VARCHAR(500) DEFAULT NULL COMMENT 'Cantaloupe IIIF URL or local path',
    `output_text` LONGTEXT DEFAULT NULL COMMENT 'Extracted/processed text',
    `output_json` JSON DEFAULT NULL COMMENT 'Structured extraction results',
    `error_message` TEXT DEFAULT NULL,
    `processing_time_ms` INT UNSIGNED DEFAULT NULL,
    `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_aie_io` (`information_object_id`),
    KEY `idx_aie_canvas` (`iiif_canvas_id`),
    KEY `idx_aie_type` (`extraction_type`),
    KEY `idx_aie_status` (`status`),
    KEY `idx_aie_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ============================================================================
-- Seed IIIF AI settings into ahg_ai_settings
-- ============================================================================

INSERT IGNORE INTO `ahg_ai_settings` (`feature`, `setting_key`, `setting_value`) VALUES
    ('iiif_ai', 'enabled', '1'),
    ('iiif_ai', 'auto_extract_on_manifest', '0'),
    ('iiif_ai', 'extract_types', '["ocr","ner"]'),
    ('iiif_ai', 'annotation_motivation', 'supplementing'),
    ('iiif_ai', 'max_canvas_batch', '50'),
    ('iiif_ai', 'ocr_language', 'eng'),
    ('iiif_ai', 'ocr_confidence_threshold', '0.60'),
    ('iiif_ai', 'api_timeout', '120');

-- ---------------------------------------------------------------------------
-- Merged in from database/migrate_ner_confidence_null.sql on 2026-08-18.
--
-- It sat beside install.sql and was never run by install-plugin-schema.php, so
-- a clean install silently lacked whatever it defines. Our own instances had it
-- because someone applied the file by hand. A plugin's schema is install.sql.
--
-- Unguarded INSERTs are rewritten to INSERT IGNORE so re-running stays safe;
-- on a fresh database the result is identical.
-- ---------------------------------------------------------------------------

-- ============================================================================
-- NER Confidence NULL Migration
-- Date: 2026-05-27
-- Issue: PSIS #19 - DB migration clean existing confidence = 0.95 rows
--
-- PROBLEM:
-- Before v3.35.0 (commit 7003d2a), the NER pipeline assigned confidence = 0.95
-- as a hardcoded fallback whenever the /ai/v1/ner/extract API returned no
-- per-entity score. This wrote FABRICATED confidence values to:
--   - ahg_ner_entity.confidence
--   - ahg_ner_entity_link.confidence
--
-- FIX:
-- v3.35.0 changed all five PHP entry points to write confidence = NULL when
-- no real model score is available (not 0.95). This migration cleans the
-- pre-v3.35.0 fabricated values from existing rows.
--
-- SCOPE:
--   - ahg_ner_entity     WHERE confidence = 0.9500  (fabricated fallback)
--   - ahg_ner_entity_link WHERE confidence = 0.9500 (fabricated fallback)
-- NOT changed (legitimate real scores):
--   - confidence < 0.95  (real score below fallback threshold)
--   - confidence > 0.95  (real score above fallback threshold)
--   - confidence = 1.0000 (explicit default, not fabricated)
-- ============================================================================

-- Pre-check: show current fabricated row counts
SELECT 'ahg_ner_entity'     AS tbl, COUNT(*) AS fabricated_confidence_095 FROM ahg_ner_entity     WHERE confidence = 0.9500
UNION ALL
SELECT 'ahg_ner_entity_link',                COUNT(*)                 FROM ahg_ner_entity_link WHERE confidence = 0.9500;

-- ============================================================================
-- CLEAN: ahg_ner_entity - reset fabricated 0.95 to NULL
-- ============================================================================
UPDATE ahg_ner_entity
SET    confidence = NULL
WHERE  confidence = 0.9500;

-- ============================================================================
-- CLEAN: ahg_ner_entity_link - reset fabricated 0.95 to NULL
-- ============================================================================
UPDATE ahg_ner_entity_link
SET    confidence = NULL
WHERE  confidence = 0.9500;

-- Post-check: confirm zero fabricated rows remain
SELECT 'ahg_ner_entity'     AS tbl, COUNT(*) AS remaining_095 FROM ahg_ner_entity     WHERE confidence = 0.9500
UNION ALL
SELECT 'ahg_ner_entity_link',                COUNT(*)                 FROM ahg_ner_entity_link WHERE confidence = 0.9500;

-- ---------------------------------------------------------------------------
-- Merged in from database/migrate_research_copilot.sql on 2026-08-18.
--
-- It sat beside install.sql and was never run by install-plugin-schema.php, so
-- a clean install silently lacked whatever it defines. Our own instances had it
-- because someone applied the file by hand. A plugin's schema is install.sql.
--
-- Unguarded INSERTs are rewritten to INSERT IGNORE so re-running stays safe;
-- on a fresh database the result is identical.
-- ---------------------------------------------------------------------------

-- Researcher Copilot (#149 strand) - persistent research sessions over the
-- collection RAG assistant (#121). Idempotent.

CREATE TABLE IF NOT EXISTS ahg_research_session (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    title VARCHAR(255) NOT NULL DEFAULT 'New research session',
    culture VARCHAR(10) NOT NULL DEFAULT 'en',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_research_session_user (user_id),
    INDEX idx_research_session_updated (updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ahg_research_message (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    session_id BIGINT UNSIGNED NOT NULL,
    role VARCHAR(12) NOT NULL COMMENT 'user, assistant',
    content MEDIUMTEXT NOT NULL,
    sources_json TEXT DEFAULT NULL COMMENT 'JSON array of {slug,title}',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_research_message_session (session_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- Merged in from database/migrate_settings_consolidation.sql on 2026-08-18.
--
-- It sat beside install.sql and was never run by install-plugin-schema.php, so
-- a clean install silently lacked whatever it defines. Our own instances had it
-- because someone applied the file by hand. A plugin's schema is install.sql.
--
-- Unguarded INSERTs are rewritten to INSERT IGNORE so re-running stays safe;
-- on a fresh database the result is identical.
-- ---------------------------------------------------------------------------

-- ============================================================================
-- AI Settings Consolidation Migration
-- Date: 2026-03-08
--
-- GOAL: Consolidate duplicate AI settings into single source of truth.
--
-- Current state (DUPLICATION):
--   1. ahg_ai_settings (feature+setting_key) - ahgAIPlugin's own table
--   2. ahg_ner_settings (setting_key) - legacy table used by ahgSettingsPlugin UI
--
-- Target state:
--   ahg_ai_settings is the SINGLE source of truth.
--   ahg_ner_settings retained read-only for backward compatibility.
--   NerService reads from ahg_ai_settings first, ahg_ner_settings fallback.
--
-- API KEY REMOVAL:
--   API keys and tokens are managed by a SEPARATE external token system.
--   The api_key fields below are kept for internal service-to-service auth only
--   (e.g., AtoM → AI server on same network). Client-facing API keys are
--   NOT generated or managed by AtoM Heratio.
-- ============================================================================

-- Migrate any ahg_ner_settings values not yet in ahg_ai_settings
INSERT IGNORE INTO ahg_ai_settings (feature, setting_key, setting_value)
SELECT
    CASE
        WHEN setting_key LIKE 'summarizer_%' THEN 'summarize'
        WHEN setting_key LIKE 'translation_%' THEN 'translate'
        WHEN setting_key LIKE 'spellcheck_%' THEN 'spellcheck'
        WHEN setting_key LIKE 'mt_%' THEN 'translate'
        WHEN setting_key LIKE 'qdrant_%' THEN 'qdrant'
        WHEN setting_key IN ('api_url', 'api_key', 'api_timeout', 'processing_mode') THEN 'general'
        WHEN setting_key IN ('ner_enabled', 'ner_entity_types', 'auto_extract_on_upload', 'auto_extract', 'extract_from_pdf') THEN 'ner'
        ELSE 'general'
    END AS feature,
    setting_key,
    setting_value
FROM ahg_ner_settings
WHERE setting_key COLLATE utf8mb4_unicode_ci NOT IN (
    SELECT setting_key FROM ahg_ai_settings WHERE feature = 'general'
);

-- Storytelling engine (#155, same table as Heratio's, heratio#1202): saved
-- stories of the collection. draft = staff only, published = public at /stories/<slug>.
CREATE TABLE IF NOT EXISTS `ahg_story` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `slug` VARCHAR(96) NOT NULL COMMENT 'public URL part, fixed at first save',
  `title` VARCHAR(200) NOT NULL,
  `theme` VARCHAR(200) NULL,
  `body` MEDIUMTEXT NOT NULL,
  `object_ids` TEXT NULL COMMENT 'JSON array of information_object ids, in story order',
  `sources_json` TEXT NULL COMMENT 'JSON array of {type: note, url, upload, record; label; url}',
  `status` VARCHAR(20) NOT NULL DEFAULT 'draft' COMMENT 'draft, published',
  `created_at` TIMESTAMP NULL DEFAULT NULL,
  `updated_at` TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `ahg_story_slug_unique` (`slug`),
  KEY `ahg_story_status_idx` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Vision-model OCR (atom-ahg-plugins#194, twin of heratio#1522). Engine choice
-- in ahg_ai_settings feature 'ocr': engine = tesseract (default) or vision.
INSERT IGNORE INTO ahg_ai_settings (feature, setting_key, setting_value) VALUES
    ('ocr', 'engine', 'tesseract');

-- One row per strip of a page read by the vision engine. A flagged strip (the
-- check against Tesseract failed for both models) keeps both readings and stays
-- open until a person marks it checked on /ai/ocr.
CREATE TABLE IF NOT EXISTS `ahg_ai_ocr_strip` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `run_id` VARCHAR(16) NOT NULL COMMENT 'one OCR read of one image',
  `object_id` INT NOT NULL COMMENT 'information_object.id',
  `digital_object_id` INT NULL,
  `strip_no` INT NOT NULL,
  `y0` INT NOT NULL,
  `y1` INT NOT NULL,
  `model` VARCHAR(100) NOT NULL COMMENT 'model whose reading was kept',
  `flagged` TINYINT(1) NOT NULL DEFAULT 0,
  `reasons` VARCHAR(255) NULL COMMENT 'comma list: much_shorter, repeats_itself, shares_few_words, dropped_line',
  `vision_text` MEDIUMTEXT NULL COMMENT 'flagged strips only',
  `tesseract_text` MEDIUMTEXT NULL COMMENT 'flagged strips only',
  `status` VARCHAR(20) NOT NULL DEFAULT 'passed' COMMENT 'passed, open, checked',
  `reviewed_by` INT NULL,
  `reviewed_at` DATETIME NULL,
  `created_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ahg_ai_ocr_strip_object` (`object_id`),
  KEY `ahg_ai_ocr_strip_status` (`status`),
  KEY `ahg_ai_ocr_strip_run` (`run_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Offline gazetteer for the place-name review list (atom-ahg-plugins#196, twin
-- of heratio#1524). Loaded from GeoNames country files on disk (ai:gazetteer-load
-- or the upload on /ai/places), never fetched from the web. One row per spelling
-- (name, ASCII name, each alternate name) keyed by the squashed spelling.
CREATE TABLE IF NOT EXISTS `ahg_gazetteer_place` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `source` VARCHAR(30) NOT NULL,
  `source_id` VARCHAR(40) NOT NULL,
  `name` VARCHAR(255) NOT NULL,
  `name_key` VARCHAR(191) NOT NULL,
  `feature_class` VARCHAR(10) NULL COMMENT 'GeoNames feature class, data from the dump',
  `feature_code` VARCHAR(10) NULL,
  `country_code` VARCHAR(10) NULL,
  `latitude` DECIMAL(10,7) NULL,
  `longitude` DECIMAL(10,7) NULL,
  PRIMARY KEY (`id`),
  KEY `ahg_gazetteer_place_key` (`name_key`),
  UNIQUE KEY `ahg_gazetteer_place_src_key` (`source`, `source_id`, `name_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A person's decision on a printed place name in the review list. Keyed by the
-- squashed spelling, so one decision covers every record printing it. Records
-- and transcripts are never changed by it.
CREATE TABLE IF NOT EXISTS `ahg_ai_place_review` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `name_key` VARCHAR(191) NOT NULL,
  `printed_name` VARCHAR(255) NOT NULL,
  `decision` VARCHAR(20) NOT NULL COMMENT 'confirmed, corrected, not_a_place, unsure',
  `correct_form` VARCHAR(255) NULL,
  `gazetteer_name` VARCHAR(255) NULL,
  `reviewed_by` INT NULL,
  `reviewed_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `ahg_ai_place_review_key` (`name_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- NER in Afrikaans, isiZulu and Sesotho (catalogue#295): the language each
-- entity was found in, added to existing installs.
SET @ner_lang_col = (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'ahg_ner_entity' AND column_name = 'language');
SET @ner_lang_sql = IF(@ner_lang_col = 0,
    'ALTER TABLE ahg_ner_entity ADD COLUMN language VARCHAR(10) DEFAULT NULL COMMENT ''ISO 639-1 code the entity was found in: en, af, zu, st; NULL before catalogue#295''',
    'SELECT 1');
PREPARE ner_lang_stmt FROM @ner_lang_sql;
EXECUTE ner_lang_stmt;
DEALLOCATE PREPARE ner_lang_stmt;

-- Every language switched off until an administrator switches it on at
-- /ai/ner/languages, after measuring its accuracy (testing/ner-accuracy.php).
INSERT IGNORE INTO ahg_ai_settings (feature, setting_key, setting_value) VALUES
    ('ner', 'ner_lang_af_enabled', '0'), ('ner', 'ner_lang_af_route', '/ner/extract'),
    ('ner', 'ner_lang_zu_enabled', '0'), ('ner', 'ner_lang_zu_route', '/ner/extract'),
    ('ner', 'ner_lang_st_enabled', '0'), ('ner', 'ner_lang_st_route', '/ner/extract');
