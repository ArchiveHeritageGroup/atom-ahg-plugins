-- ahgNARSSAPlugin - South African National Archives transfer tracking
-- Idempotent: CREATE TABLE IF NOT EXISTS on every table.

CREATE TABLE IF NOT EXISTS narssa_transfer (
    id                       BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    transfer_reference       VARCHAR(64) NOT NULL COMMENT 'Auto-generated, e.g. NARSSA-2026-001',
    title                    VARCHAR(255) NOT NULL,
    description              TEXT NULL,
    schedule_codes           VARCHAR(1000) NULL COMMENT 'CSV of retention_schedule.code values represented',
    initiated_by             INT NULL COMMENT 'FK user.id',
    item_count               INT NOT NULL DEFAULT 0,
    total_size_bytes         BIGINT UNSIGNED NOT NULL DEFAULT 0,
    package_path             VARCHAR(500) NULL COMMENT 'Path to the generated tar.gz package on disk',
    package_sha256           VARCHAR(64) NULL COMMENT 'SHA-256 of the package for verification',
    status                   VARCHAR(20) NOT NULL DEFAULT 'draft' COMMENT 'draft, packaged, transmitted, accepted, rejected',
    transmitted_at           DATETIME NULL,
    accepted_at              DATETIME NULL,
    narssa_receipt_reference VARCHAR(255) NULL COMMENT 'Reference number issued by NARSSA on acceptance',
    notes                    TEXT NULL,
    created_at               DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at               DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_transfer_reference (transfer_reference),
    KEY idx_status (status),
    KEY idx_initiated (initiated_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS narssa_transfer_item (
    id                       BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    transfer_id              BIGINT UNSIGNED NOT NULL,
    information_object_id    INT NOT NULL,
    disposal_action_id       BIGINT UNSIGNED NULL COMMENT 'FK disposal_action.id when transfer came from disposal workflow',
    archival_reference       VARCHAR(255) NULL COMMENT 'IO.identifier captured at packaging time',
    title_snapshot           VARCHAR(500) NULL,
    schedule_code            VARCHAR(50) NULL,
    digital_object_count     INT NOT NULL DEFAULT 0,
    digital_object_bytes     BIGINT UNSIGNED NOT NULL DEFAULT 0,
    sha256                   VARCHAR(64) NULL COMMENT 'SHA-256 of the per-item folder',
    created_at               DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_transfer_io (transfer_id, information_object_id),
    KEY idx_io (information_object_id),
    KEY idx_disposal (disposal_action_id),
    CONSTRAINT fk_nti_transfer FOREIGN KEY (transfer_id)
        REFERENCES narssa_transfer(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------
-- Disposal manifests: list sent to NARSSA, reply per item, disposal, stub.
-- No foreign keys to AtoM tables: this history must outlive the record.
-- ------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS narssa_manifest (
    id                  BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    manifest_number     VARCHAR(32) NOT NULL COMMENT 'Auto-generated, e.g. DM-2026-0001',
    title               VARCHAR(255) NOT NULL,
    action_type         VARCHAR(20) NOT NULL DEFAULT 'destroy' COMMENT 'destroy, transfer',
    status              VARCHAR(20) NOT NULL DEFAULT 'draft' COMMENT 'draft, submitted, replied, closed, cancelled',
    list_sha256         VARCHAR(64) NULL COMMENT 'SHA-256 of the item list as submitted',
    authority_number    VARCHAR(100) NULL COMMENT 'Disposal authority number issued by NARSSA',
    authority_date      DATE NULL,
    letter_path         VARCHAR(500) NULL COMMENT 'NARSSA letter, private storage',
    letter_sha256       VARCHAR(64) NULL,
    notes               TEXT NULL,
    created_by          INT NULL,
    created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    submitted_by        INT NULL,
    submitted_at        DATETIME NULL,
    replied_by          INT NULL,
    replied_at          DATETIME NULL,
    closed_at           DATETIME NULL,
    updated_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_nm_number (manifest_number),
    KEY idx_nm_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS narssa_manifest_item (
    id                      BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    manifest_id             BIGINT UNSIGNED NOT NULL,
    information_object_id   INT NOT NULL,
    reference               VARCHAR(1024) NULL COMMENT 'Captured when the item was added',
    title                   VARCHAR(1024) NULL,
    dates                   VARCHAR(255) NULL,
    schedule_code           VARCHAR(50) NULL,
    disposal_due            DATE NULL,
    file_count              INT NOT NULL DEFAULT 0,
    file_bytes              BIGINT UNSIGNED NOT NULL DEFAULT 0,
    decision                VARCHAR(20) NOT NULL DEFAULT 'pending' COMMENT 'pending, approved, refused, retained',
    decision_reason         TEXT NULL,
    disposal_status         VARCHAR(20) NOT NULL DEFAULT 'none' COMMENT 'none, working, disposed, failed, withheld, awaiting_owner',
    disposal_error          TEXT NULL,
    disposed_by             INT NULL,
    disposed_at             DATETIME NULL,
    updated_at              DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_nmi (manifest_id, information_object_id),
    KEY idx_nmi_io (information_object_id),
    KEY idx_nmi_decision (decision, disposal_status),
    CONSTRAINT fk_nmi_manifest FOREIGN KEY (manifest_id) REFERENCES narssa_manifest(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS narssa_disposal_stub (
    id                      BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    information_object_id   INT NOT NULL,
    manifest_id             BIGINT UNSIGNED NOT NULL,
    manifest_item_id        BIGINT UNSIGNED NOT NULL,
    reference               VARCHAR(1024) NULL,
    title                   VARCHAR(1024) NULL,
    dates                   VARCHAR(255) NULL,
    authority_number        VARCHAR(100) NOT NULL,
    authority_date          DATE NULL,
    method                  VARCHAR(100) NOT NULL,
    witness                 VARCHAR(255) NULL,
    visibility              VARCHAR(10) NOT NULL DEFAULT 'staff' COMMENT 'staff, public',
    show_title              TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Public stubs: keep the original title',
    files                   LONGTEXT NULL COMMENT 'JSON: path, checksum and size of each file removed',
    status                  VARCHAR(20) NOT NULL DEFAULT 'incomplete' COMMENT 'incomplete, complete',
    disposed_by             INT NULL,
    disposed_at             DATETIME NOT NULL,
    record_hash             VARCHAR(64) NULL COMMENT 'SHA-256 over the stub details',
    PRIMARY KEY (id),
    UNIQUE KEY uq_nds_io (information_object_id),
    KEY idx_nds_manifest (manifest_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------------
-- Shared-storage hand-off (0.4.0, #287): in hand-off mode the named owner of
-- the shared storage confirms an item's files before disposal deletes them.
-- A new table, so existing installs gain it from the same idempotent run.
-- ------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS narssa_disposal_handoff (
    id                      BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    manifest_id             BIGINT UNSIGNED NOT NULL,
    manifest_item_id        BIGINT UNSIGNED NOT NULL,
    information_object_id   INT NOT NULL,
    status                  VARCHAR(20) NOT NULL DEFAULT 'awaiting' COMMENT 'awaiting, confirmed, declined, changed, withdrawn',
    owner_id                INT NULL COMMENT 'Shared-storage owner when the request was made (user.id)',
    requested_by            INT NULL,
    requested_at            DATETIME NOT NULL,
    confirmed_files         LONGTEXT NULL COMMENT 'JSON: real path, SHA-256 and size of each file the owner confirmed',
    decided_by              INT NULL COMMENT 'Who confirmed, declined or withdrew',
    decided_at              DATETIME NULL,
    reason                  TEXT NULL COMMENT 'Decline or withdraw reason, or what changed after confirmation',
    updated_at              DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_ndh_item (manifest_item_id),
    KEY idx_ndh_status (status),
    KEY idx_ndh_manifest (manifest_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
