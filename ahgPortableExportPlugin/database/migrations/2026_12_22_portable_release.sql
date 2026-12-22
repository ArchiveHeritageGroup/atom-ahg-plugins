-- catalogue#322 - versioned, DOI-registered releases of a Portable Export (port of Heratio #1586).
-- New tables only, no existing data touched. The same definitions are in install.sql.

CREATE TABLE IF NOT EXISTS portable_release_series (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    series_key CHAR(12) NOT NULL COMMENT 'Random, stable; used in DOIs and public URLs',
    title VARCHAR(500) NOT NULL,
    description TEXT NULL,
    creator_name VARCHAR(500) NOT NULL,
    publisher VARCHAR(500) NOT NULL,
    license VARCHAR(64) NULL COMMENT 'SPDX-style id; required for an external deposit',
    repository_id INT NULL COMMENT 'Whose DataCite account the series uses',
    scope_hash CHAR(64) NOT NULL COMMENT 'Every version must come from an export of this scope',
    scope_type VARCHAR(20) NOT NULL,
    scope_slug VARCHAR(255) NULL,
    scope_repository_id INT NULL,
    concept_doi VARCHAR(255) NULL,
    concept_doi_state VARCHAR(20) NOT NULL DEFAULT 'none' COMMENT 'none, draft, findable',
    created_by INT NOT NULL,
    created_at DATETIME NULL,
    updated_at DATETIME NULL,
    UNIQUE KEY uk_portable_series_key (series_key),
    UNIQUE KEY uk_portable_series_concept (concept_doi),
    KEY idx_portable_series_repo (repository_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS portable_release (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    series_id BIGINT UNSIGNED NOT NULL,
    version_number INT UNSIGNED NOT NULL,
    export_id BIGINT UNSIGNED NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'frozen' COMMENT 'frozen, approved, released, abandoned',
    frozen_path VARCHAR(1024) NOT NULL,
    package_sha256 CHAR(64) NOT NULL,
    package_bytes BIGINT UNSIGNED NOT NULL DEFAULT 0,
    manifest_sha256 CHAR(64) NOT NULL,
    changelog_sha256 CHAR(64) NOT NULL,
    file_count INT UNSIGNED NOT NULL DEFAULT 0,
    record_count INT UNSIGNED NOT NULL DEFAULT 0,
    version_doi VARCHAR(255) NOT NULL,
    doi_state VARCHAR(20) NOT NULL DEFAULT 'none' COMMENT 'none, draft, findable',
    changelog_json LONGTEXT NULL,
    release_notes TEXT NULL,
    last_error TEXT NULL,
    frozen_by INT NOT NULL,
    frozen_at DATETIME NOT NULL,
    approved_by INT NULL,
    approved_at DATETIME NULL,
    released_at DATETIME NULL,
    created_at DATETIME NULL,
    updated_at DATETIME NULL,
    UNIQUE KEY uk_portable_release_version (series_id, version_number),
    UNIQUE KEY uk_portable_release_export (series_id, export_id),
    UNIQUE KEY uk_portable_release_doi (version_doi),
    KEY idx_portable_release_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS portable_release_correction (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    series_id BIGINT UNSIGNED NOT NULL,
    release_id BIGINT UNSIGNED NULL COMMENT 'The version that carries it; NULL until the next freeze',
    correction_type VARCHAR(50) NOT NULL COMMENT 'corrected_figure, corrected_metadata, withdrawn_record, other',
    record_ref VARCHAR(255) NULL,
    field_name VARCHAR(255) NULL,
    old_value TEXT NULL,
    new_value TEXT NULL,
    reason TEXT NOT NULL,
    created_by INT NOT NULL,
    created_at DATETIME NULL,
    KEY idx_portable_correction_series (series_id, release_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS portable_release_target (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    target_type VARCHAR(30) NOT NULL COMMENT 'institution, zenodo',
    base_url VARCHAR(255) NULL,
    api_token TEXT NULL COMMENT 'Encrypted with the site encryption key',
    community VARCHAR(100) NULL,
    repository_id INT NULL COMMENT 'NULL = available to every repository',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT NOT NULL,
    created_at DATETIME NULL,
    updated_at DATETIME NULL,
    KEY idx_portable_target_repo (repository_id, is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS portable_release_deposit (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    release_id BIGINT UNSIGNED NOT NULL,
    target_id BIGINT UNSIGNED NOT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'approved' COMMENT 'approved, deposited, failed',
    external_id VARCHAR(255) NULL,
    external_url VARCHAR(1000) NULL,
    last_error TEXT NULL,
    approved_by INT NOT NULL,
    approved_at DATETIME NOT NULL,
    deposited_at DATETIME NULL,
    created_at DATETIME NULL,
    updated_at DATETIME NULL,
    UNIQUE KEY uk_portable_deposit_release (release_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS portable_release_abandonment (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    release_id BIGINT UNSIGNED NOT NULL,
    previous_status VARCHAR(20) NOT NULL,
    reason TEXT NOT NULL,
    abandoned_by INT NOT NULL,
    abandoned_at DATETIME NOT NULL,
    UNIQUE KEY uk_portable_abandon_release (release_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS portable_release_freeze_request (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    series_id BIGINT UNSIGNED NOT NULL,
    export_id BIGINT UNSIGNED NOT NULL,
    release_notes TEXT NULL,
    status VARCHAR(20) NOT NULL DEFAULT 'queued' COMMENT 'queued, running, done, failed',
    release_id BIGINT UNSIGNED NULL,
    failures TEXT NULL,
    requested_by INT NOT NULL,
    created_at DATETIME NULL,
    started_at DATETIME NULL,
    finished_at DATETIME NULL,
    KEY idx_portable_freeze_series (series_id, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
