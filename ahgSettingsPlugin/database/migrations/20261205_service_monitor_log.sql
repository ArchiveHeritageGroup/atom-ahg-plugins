-- 5 December 2026: service_monitor_log holds the service monitor history (Admin > AHG Settings > Services writes events and shows the last 50) and exists on PSIS, but no install file created it, so the history stayed empty on a fresh install.
-- Idempotent: safe to run more than once.

CREATE TABLE IF NOT EXISTS `service_monitor_log` (
  `id` bigint unsigned NOT NULL AUTO_INCREMENT,
  `service_key` varchar(100) NOT NULL,
  `service_name` varchar(255) NOT NULL,
  `event_type` varchar(37) NOT NULL DEFAULT 'info' COMMENT 'down, warning, recovered, info',
  `message` text,
  `created_at` datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_service_key` (`service_key`),
  KEY `idx_event_type` (`event_type`),
  KEY `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
