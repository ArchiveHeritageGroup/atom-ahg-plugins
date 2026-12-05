-- 5 December 2026: ric_relation_meta was read and written by RicManageService
-- but never created on AtoM, so every typed RiC relation save failed after
-- leaving an orphan relation row. Same definition as Heratio. Idempotent.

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
