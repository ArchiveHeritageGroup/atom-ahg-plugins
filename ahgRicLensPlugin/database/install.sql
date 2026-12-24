-- ahgRicLensPlugin: contextual lenses (atom-ahg-plugins#236).
-- Four tables of the plugin's own; no catalogue table is altered or written.
-- A result keeps IRIs and statement identities only, never a title or a name.

CREATE TABLE IF NOT EXISTS ric_lens (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    owner_id INT DEFAULT NULL COMMENT 'user.id of the keeper',
    visibility VARCHAR(20) NOT NULL DEFAULT 'private' COMMENT 'private, staff, public',
    current_revision INT UNSIGNED NOT NULL DEFAULT 1,
    title VARCHAR(500) NOT NULL COMMENT 'title of the current revision, for lists',
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_ric_lens_uuid (uuid),
    KEY idx_ric_lens_owner (owner_id),
    KEY idx_ric_lens_visibility (visibility)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ric_lens_revision (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    lens_id INT UNSIGNED NOT NULL,
    revision INT UNSIGNED NOT NULL,
    definition MEDIUMTEXT NOT NULL COMMENT 'lens definition JSON, schemaVersion 1; never changed once written',
    created_by INT DEFAULT NULL COMMENT 'user.id',
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_ric_lens_revision (lens_id, revision),
    CONSTRAINT fk_ric_lens_revision_lens FOREIGN KEY (lens_id) REFERENCES ric_lens (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ric_lens_execution (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    uuid CHAR(36) NOT NULL,
    lens_id INT UNSIGNED NOT NULL,
    revision INT UNSIGNED NOT NULL,
    user_id INT DEFAULT NULL COMMENT 'user.id of who ran it; NULL for a visitor',
    scope VARCHAR(20) NOT NULL COMMENT 'user, public',
    status VARCHAR(20) NOT NULL COMMENT 'running, succeeded, partial, failed',
    stopped_by VARCHAR(20) DEFAULT NULL COMMENT 'nodes, edges, seconds',
    limits_json VARCHAR(255) DEFAULT NULL,
    error_code VARCHAR(40) DEFAULT NULL,
    started_at DATETIME NOT NULL,
    finished_at DATETIME DEFAULT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_ric_lens_execution_uuid (uuid),
    KEY idx_ric_lens_execution_lens (lens_id, scope, started_at),
    KEY idx_ric_lens_execution_user (user_id),
    CONSTRAINT fk_ric_lens_execution_lens FOREIGN KEY (lens_id) REFERENCES ric_lens (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ric_lens_result (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    execution_id INT UNSIGNED NOT NULL,
    manifest MEDIUMTEXT NOT NULL COMMENT 'canonical JSON manifest (RFC 8785)',
    entity_keys MEDIUMTEXT NOT NULL COMMENT 'JSON: IRI => kind:object id, to check the result again by id',
    checksum CHAR(64) NOT NULL COMMENT 'SHA-256 of manifest',
    selected_count INT UNSIGNED NOT NULL DEFAULT 0,
    context_count INT UNSIGNED NOT NULL DEFAULT 0,
    assertion_count INT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_ric_lens_result_execution (execution_id),
    CONSTRAINT fk_ric_lens_result_execution FOREIGN KEY (execution_id) REFERENCES ric_lens_execution (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
