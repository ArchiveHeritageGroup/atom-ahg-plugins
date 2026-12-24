-- ============================================================================
-- Migration: log of catalogue reads made with an API key (#218)
-- Date: 2026-12-24
-- Safe to run more than once; new installs get this from install.sql.
-- ============================================================================
CREATE TABLE IF NOT EXISTS ahg_api_call_log (
    id BIGINT AUTO_INCREMENT PRIMARY KEY,
    api_key_id INT NOT NULL,
    user_id INT DEFAULT NULL,
    endpoint VARCHAR(50) NOT NULL COMMENT 'search, descriptions, description, description.full, description.ric, description.iiif, description.text, authorities, authority',
    agent_tool VARCHAR(64) DEFAULT NULL COMMENT 'the tool the client says it served (X-Agent-Tool header), when given',
    target VARCHAR(255) DEFAULT NULL COMMENT 'slug asked for, or parent:<slug|id> for a child listing',
    result_count INT NOT NULL DEFAULT 0,
    status_code INT NOT NULL DEFAULT 200,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_call_key_time (api_key_id, created_at),
    INDEX idx_call_created (created_at),
    INDEX idx_call_target (target)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
