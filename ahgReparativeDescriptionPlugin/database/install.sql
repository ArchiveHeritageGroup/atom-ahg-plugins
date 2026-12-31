-- ahgReparativeDescriptionPlugin: harmful-language review of archival descriptions.
--
-- Nothing here changes a description by itself. The scan writes matches; a
-- reviewer decides; every decision is logged with who, when, what and why. The
-- text of a field as it stood before the first decision is kept in
-- reparative_review.original_text and is never overwritten.

CREATE TABLE IF NOT EXISTS `reparative_term` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `term` VARCHAR(255) NOT NULL COMMENT 'Word or phrase; a trailing * matches word endings',
    `language` VARCHAR(16) NOT NULL DEFAULT 'en' COMMENT 'Culture code the term applies to',
    `category` VARCHAR(64) NOT NULL DEFAULT 'general' COMMENT 'e.g. racial classification, ethnonym, disability, migration, slavery',
    `severity` VARCHAR(16) NOT NULL DEFAULT 'medium' COMMENT 'low, medium, high',
    `explanation` TEXT NULL,
    `alternatives` TEXT NULL COMMENT 'Suggested alternatives, one per line',
    `source_citation` TEXT NULL COMMENT 'Where the guidance comes from',
    `pack` VARCHAR(64) NOT NULL DEFAULT 'local' COMMENT 'starter = shipped list; local = added on this site',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `created_by` INT NULL,
    `updated_by` INT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_term` (`pack`, `language`, `term`),
    KEY `idx_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `reparative_scan_run` (
    `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `scope` VARCHAR(255) NOT NULL DEFAULT 'all' COMMENT 'all, or the record id / subtree scanned',
    `status` VARCHAR(16) NOT NULL DEFAULT 'running' COMMENT 'running, done, failed',
    `records_scanned` INT NOT NULL DEFAULT 0,
    `matches_found` INT NOT NULL DEFAULT 0,
    `user_id` INT NULL,
    `started_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `finished_at` DATETIME NULL,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `reparative_match` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `object_id` INT NOT NULL COMMENT 'information_object.id',
    `field` VARCHAR(64) NOT NULL COMMENT 'information_object_i18n column',
    `culture` VARCHAR(16) NOT NULL,
    `term_id` INT UNSIGNED NOT NULL,
    `matched_text` VARCHAR(255) NOT NULL,
    `match_offset` INT NOT NULL DEFAULT 0 COMMENT 'Byte offset in the plain text of the field',
    `context` TEXT NULL,
    `status` VARCHAR(16) NOT NULL DEFAULT 'open' COMMENT 'open, deferred, kept, dismissed, addressed, gone',
    `scan_run_id` INT UNSIGNED NULL,
    `first_seen_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `last_seen_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_match` (`object_id`, `field`, `culture`, `term_id`, `match_offset`),
    KEY `idx_status` (`status`),
    KEY `idx_term` (`term_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `reparative_review` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `object_id` INT NOT NULL,
    `field` VARCHAR(64) NOT NULL,
    `culture` VARCHAR(16) NOT NULL,
    `original_text` LONGTEXT NULL COMMENT 'The field as it stood at the first decision; never overwritten',
    `revised_text` LONGTEXT NULL COMMENT 'Reviewer revision; not in the record until applied',
    `content_note` TEXT NULL COMMENT 'Historical-context note',
    `note_public` TINYINT(1) NOT NULL DEFAULT 0 COMMENT 'Show the note on the public description page',
    `applied_at` DATETIME NULL COMMENT 'When the revision was written into the record',
    `applied_by` INT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uk_review` (`object_id`, `field`, `culture`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `reparative_decision` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `object_id` INT NULL,
    `field` VARCHAR(64) NULL,
    `culture` VARCHAR(16) NULL,
    `match_id` BIGINT UNSIGNED NULL,
    `term_id` INT UNSIGNED NULL,
    `action` VARCHAR(32) NOT NULL COMMENT 'note, revise, apply, keep, defer, dismiss, reopen, ai_suggest, term_add, term_edit, term_disable, term_enable, setting',
    `reason` TEXT NULL,
    `before_text` LONGTEXT NULL,
    `after_text` LONGTEXT NULL,
    `user_id` INT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_object` (`object_id`),
    KEY `idx_match` (`match_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Starter list. A small, neutral starting point that each institution is
-- expected to review, extend and correct with the communities concerned. It is
-- not a complete or authoritative list. Sources are given per term.
INSERT IGNORE INTO `reparative_term` (`term`, `language`, `category`, `severity`, `explanation`, `alternatives`, `source_citation`, `pack`) VALUES
('illegal alien*', 'en', 'migration', 'medium',
 'Labels a person by immigration status in criminalising terms.',
 'noncitizen\nundocumented person\nunauthorised immigrant',
 'Library of Congress, decision of November 2021 to replace the subject heading "Aliens" with "Noncitizens" and "Illegal aliens" with "Illegal immigration".', 'starter'),
('Eskimo*', 'en', 'ethnonym', 'medium',
 'Exonym for Inuit and Yupik peoples, rejected by many of the people it names.',
 'Inuit\nYupik\nthe specific community name',
 'Inuit Circumpolar Council, which adopted "Inuit" as the collective term at its 1977 founding conference.', 'starter'),
('Hottentot*', 'en', 'ethnonym', 'high',
 'Colonial term for the Khoekhoe, now regarded as derogatory.',
 'Khoekhoe\nKhoi\nKhoi-San (collective)\nthe specific community name',
 'Traditional and Khoi-San Leadership Act 3 of 2019 (South Africa), which uses Khoi-San and names Khoi and San communities.', 'starter'),
('Bantu', 'en', 'racial classification', 'medium',
 'Official apartheid-era term for Black South Africans (for example the Bantu Education Act). "Bantu languages" is a current linguistic term: check the context before deciding.',
 'Black South Africans\nAfrican\nthe specific people or language group',
 'Bantu Education Act 47 of 1953 and related apartheid legislation, as historical usage.', 'starter'),
('non-European*', 'en', 'racial classification', 'medium',
 'Apartheid-era classification used on signs and in law to exclude people who were not classified White.',
 'Black, Coloured and Indian South Africans (name the people meant)\npeople classified as not White under apartheid',
 'Reservation of Separate Amenities Act 49 of 1953 (South Africa), as historical usage.', 'starter'),
('non-White*', 'en', 'racial classification', 'medium',
 'Defines people by what they are not, using apartheid classification.',
 'name the people meant\npeople classified as not White under apartheid',
 'Population Registration Act 30 of 1950 (South Africa), as historical usage.', 'starter'),
('slave', 'en', 'slavery', 'low',
 'Describes a person by the condition forced on them. Many guides prefer wording that keeps the person first. Keep it where it is a quotation or a formal title.',
 'enslaved person\nenslaved woman / man / child',
 'P. Gabrielle Foreman et al., "Writing about Slavery/Teaching About Slavery: This Might Help", community-sourced guide (2018 onwards).', 'starter'),
('slaves', 'en', 'slavery', 'low',
 'As for "slave".',
 'enslaved people',
 'P. Gabrielle Foreman et al., "Writing about Slavery/Teaching About Slavery: This Might Help", community-sourced guide (2018 onwards).', 'starter'),
('handicapped', 'en', 'disability', 'low',
 'Outdated term for disabled people.',
 'disabled person\nperson with a disability',
 'United Nations Convention on the Rights of Persons with Disabilities (2006), which uses "persons with disabilities".', 'starter'),
('mentally retarded', 'en', 'disability', 'high',
 'Outdated clinical term, now widely regarded as a slur.',
 'person with an intellectual disability',
 'Rosa''s Law (United States Public Law 111-256, 2010), which replaced the term with "intellectual disability" in federal law.', 'starter');
