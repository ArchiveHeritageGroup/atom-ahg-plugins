-- ahgPlacePlugin (atom-ahg-plugins#260): a place is the base AtoM term in the
-- Places taxonomy. These tables only add to it, keyed on the term id; there is
-- no second place store. Name text lives in base AtoM: the preferred name is the
-- term's own name, every other name is a base "use for" label (other_name,
-- type 156), so base browse and search find it with no change to base.

-- One row per name of a place. other_name_id NULL = the term's own (preferred)
-- name; otherwise the base other_name row that holds the text.
CREATE TABLE IF NOT EXISTS `ahg_place_name` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `term_id` INT NOT NULL,
  `other_name_id` INT NULL COMMENT 'base other_name.id; NULL = the term name (preferred)',
  `name_type` VARCHAR(20) NOT NULL DEFAULT 'official' COMMENT 'official, former, local, colonial, indigenous, variant',
  `language` VARCHAR(16) NULL COMMENT 'language of the name (ISO 639), not the interface culture',
  `date_from` VARCHAR(10) NULL COMMENT 'ISO date, year or year-month (1820, 1820-05, 1820-05-01)',
  `date_to` VARCHAR(10) NULL COMMENT 'ISO date, year or year-month',
  `note` VARCHAR(1024) NULL,
  `updated_by` INT NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ahg_place_name_term` (`term_id`),
  UNIQUE KEY `ahg_place_name_other` (`other_name_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Authority link and position, set by hand or from a match the archivist accepted.
CREATE TABLE IF NOT EXISTS `ahg_place_authority` (
  `term_id` INT NOT NULL,
  `geonames_id` VARCHAR(20) NULL,
  `geonames_uri` VARCHAR(255) NULL,
  `wikidata_uri` VARCHAR(255) NULL,
  `latitude` DECIMAL(10,7) NULL,
  `longitude` DECIMAL(10,7) NULL,
  `geometry` MEDIUMTEXT NULL COMMENT 'optional WKT, e.g. POLYGON((...)) for an area',
  `source` VARCHAR(20) NULL COMMENT 'manual, geonames, gazetteer, wikidata',
  `accepted_by` INT NULL,
  `accepted_at` DATETIME NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`term_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A place within another place for a date range (a town in one district, later
-- in another). The base term parent stays the current position in the tree.
CREATE TABLE IF NOT EXISTS `ahg_place_hierarchy` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `term_id` INT NOT NULL,
  `parent_term_id` INT NOT NULL,
  `date_from` VARCHAR(10) NULL,
  `date_to` VARCHAR(10) NULL,
  `note` VARCHAR(1024) NULL,
  `updated_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  KEY `ahg_place_hierarchy_term` (`term_id`),
  KEY `ahg_place_hierarchy_parent` (`parent_term_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
