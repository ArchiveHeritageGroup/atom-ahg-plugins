-- ahgRicManagePlugin schema.
--
-- Additive only. Does NOT modify any core AtoM table, and does NOT enable the
-- plugin (no INSERT INTO atom_plugin). The RiC standard term (taxonomy 70,
-- code 'ric') is created by bin/seed-ric-standard.php via the AtoM API so the
-- nested set + object row + i18n are all correct - it is NOT hand-seeded here.
--
-- Typed RiC relations use the ric_relation_meta sidecar (keyed by relation.id).
-- It was assumed to exist already (Heratio ships it) but nothing in AtoM created
-- it, so it is created here with the same definition as Heratio's.

CREATE TABLE IF NOT EXISTS ric_record_meta (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    object_id INT NOT NULL COMMENT 'FK -> information_object.id (a RiC Record)',
    entity_type VARCHAR(50) NOT NULL DEFAULT 'Record'
        COMMENT 'RiC-O entity type: Record, RecordSet, RecordPart, RecordResource, Instantiation',
    ric_data LONGTEXT NULL
        COMMENT 'JSON of record-centric RiC properties (identifier, scope, authenticity, integrity, extensible)',
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_ric_record_object (object_id),
    KEY idx_ric_record_entity (entity_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS ric_relation_meta (
    relation_id INT NOT NULL COMMENT 'FK to relation.id (which is FK to object.id)',
    rico_predicate VARCHAR(255) NOT NULL COMMENT 'e.g. rico:hasCreator',
    inverse_predicate VARCHAR(255) DEFAULT NULL,
    domain_class VARCHAR(100) DEFAULT NULL COMMENT 'RiC-O class of subject',
    range_class VARCHAR(100) DEFAULT NULL COMMENT 'RiC-O class of object',
    dropdown_code VARCHAR(100) DEFAULT NULL COMMENT 'ahg_dropdown ric_relation_type code',
    certainty VARCHAR(50) DEFAULT NULL COMMENT 'certain, probable, possible',
    evidence TEXT DEFAULT NULL COMMENT 'Source/evidence for this relation',
    PRIMARY KEY (relation_id),
    CONSTRAINT ric_relation_meta_fk FOREIGN KEY (relation_id) REFERENCES object (id) ON DELETE CASCADE,
    INDEX idx_ric_rel_predicate (rico_predicate),
    INDEX idx_ric_rel_dropdown (dropdown_code)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
