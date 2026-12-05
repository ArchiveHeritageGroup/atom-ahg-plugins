-- 5 December 2026: donor_agreement_reminder_log is cleared when an agreement is deleted and exists on PSIS, but no install file created it, so deleting an agreement failed and rolled back on a fresh install.
-- Idempotent: safe to run more than once.

CREATE TABLE IF NOT EXISTS `donor_agreement_reminder_log` (
  `id` int unsigned NOT NULL AUTO_INCREMENT,
  `donor_agreement_reminder_id` int unsigned NOT NULL,
  `sent_at` datetime NOT NULL,
  `sent_to` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `notification_method` varchar(27) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'email, system, both',
  `status` varchar(29) COLLATE utf8mb4_unicode_ci NOT NULL COMMENT 'sent, failed, bounced',
  `error_message` text COLLATE utf8mb4_unicode_ci,
  `acknowledged_at` datetime DEFAULT NULL,
  `acknowledged_by` int unsigned DEFAULT NULL,
  `response_action` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_reminder` (`donor_agreement_reminder_id`),
  CONSTRAINT `fk_donor_agreement_reminder_log_reminder` FOREIGN KEY (`donor_agreement_reminder_id`) REFERENCES `donor_agreement_reminder` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
