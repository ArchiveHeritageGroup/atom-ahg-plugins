-- #261 mandates as linked entities (RiC Mandate) instead of free text.
-- Jurisdiction-neutral: no rows are seeded here. Country modules may ship a
-- starter list as data/mandates/*.csv in their own plugin directory; the
-- import page lists those files and imports them on request.

CREATE TABLE IF NOT EXISTS `mandate` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `title` VARCHAR(500) NOT NULL,
  `mandate_type` VARCHAR(20) NOT NULL DEFAULT 'legislation' COMMENT 'legislation, regulation, policy, delegation',
  `identifier` VARCHAR(255) DEFAULT NULL COMMENT 'identifier or citation, e.g. Act 43 of 1996',
  `jurisdiction` VARCHAR(255) DEFAULT NULL,
  `in_force_from` DATE DEFAULT NULL,
  `in_force_to` DATE DEFAULT NULL,
  `text_url` VARCHAR(1000) DEFAULT NULL COMMENT 'link to the public text',
  `description` TEXT DEFAULT NULL,
  `source` VARCHAR(255) DEFAULT NULL COMMENT 'starter list or CSV it was imported from',
  `created_by` INT DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_mandate_title` (`title`(100)),
  KEY `idx_mandate_identifier` (`identifier`(100))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A mandate authorising an agent (actor) or governing a function, with dates.
CREATE TABLE IF NOT EXISTS `mandate_link` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `mandate_id` INT UNSIGNED NOT NULL COMMENT 'mandate.id',
  `object_id` INT NOT NULL COMMENT 'actor.id or function_object.id',
  `target_type` VARCHAR(20) NOT NULL COMMENT 'actor, function',
  `start_date` DATE DEFAULT NULL,
  `end_date` DATE DEFAULT NULL,
  `note` TEXT DEFAULT NULL,
  `mention` TEXT DEFAULT NULL COMMENT 'the ISAAR mandate text the link was made from',
  `created_by` INT DEFAULT NULL,
  `created_at` DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_mandate_link_mandate` (`mandate_id`),
  KEY `idx_mandate_link_object` (`object_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
