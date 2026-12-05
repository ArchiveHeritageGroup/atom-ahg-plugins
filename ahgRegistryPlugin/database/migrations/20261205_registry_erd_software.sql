-- 5 December 2026: registry_erd_software links ERD diagrams to software (the ERD browse filter joins it) and exists on PSIS with 99 rows, but no install file created it, so filtering by software failed on a fresh install.
-- Idempotent: safe to run more than once.

CREATE TABLE IF NOT EXISTS `registry_erd_software` (
  `erd_id` bigint unsigned NOT NULL,
  `software_id` bigint unsigned NOT NULL,
  `sort_order` int NOT NULL DEFAULT '100',
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`erd_id`,`software_id`),
  KEY `idx_software` (`software_id`),
  CONSTRAINT `fk_erdsw_erd` FOREIGN KEY (`erd_id`) REFERENCES `registry_erd` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_erdsw_software` FOREIGN KEY (`software_id`) REFERENCES `registry_software` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
