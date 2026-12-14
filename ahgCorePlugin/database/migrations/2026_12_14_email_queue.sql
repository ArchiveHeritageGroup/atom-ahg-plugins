-- Emails the mail server put off; the site tries them again by itself (EmailService)
CREATE TABLE IF NOT EXISTS `email_queue` (
    `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `recipient` VARCHAR(255) NOT NULL,
    `reply_to` VARCHAR(255) DEFAULT NULL,
    `subject` VARCHAR(998) NOT NULL,
    `body` MEDIUMTEXT NOT NULL,
    `attempts` INT NOT NULL DEFAULT 0,
    `last_error` VARCHAR(500) DEFAULT NULL,
    `next_try_at` DATETIME NOT NULL COMMENT 'UTC',
    `created_at` DATETIME NOT NULL,
    PRIMARY KEY (`id`),
    KEY `idx_next_try` (`next_try_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
