-- catalogue#323: the 3D walkthrough's shared visits and wall notes (ported from Heratio #1150, #1165).

-- Who is in the building now: one row per browser session, dropped after 2 minutes without a beat.
CREATE TABLE IF NOT EXISTS `ahg_exhibition_presence` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `building_id` VARCHAR(64) NOT NULL COMMENT 'ahg_exhibition_space.building_id, or the slug of a single room',
    `session_token` VARCHAR(64) NOT NULL COMMENT 'random token made by the browser; not linked to a user',
    `display_name` VARCHAR(120) NULL,
    `role` VARCHAR(16) NOT NULL DEFAULT 'visitor' COMMENT 'visitor, docent (signed-in staff only)',
    `color` VARCHAR(9) NULL,
    `room_id` INT NULL,
    `pos_x` DOUBLE NULL, `pos_y` DOUBLE NULL, `pos_z` DOUBLE NULL, `yaw` DOUBLE NULL,
    `tour_active` TINYINT(1) NOT NULL DEFAULT 0,
    `focus_object_id` INT NULL,
    `docent_msg` VARCHAR(280) NULL,
    `last_seen` DATETIME NOT NULL,
    UNIQUE KEY `uq_building_token` (`building_id`, `session_token`),
    INDEX `idx_building_seen` (`building_id`, `last_seen`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Wall notes written in the walkthrough by signed-in users.
CREATE TABLE IF NOT EXISTS `ahg_exhibition_annotation` (
    `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `building_id` VARCHAR(64) NOT NULL,
    `room_id` INT NULL,
    `pos_x` DOUBLE NOT NULL, `pos_y` DOUBLE NOT NULL, `pos_z` DOUBLE NOT NULL,
    `yaw` DOUBLE NULL COMMENT 'facing of the wall it is pinned to, radians',
    `text` VARCHAR(160) NOT NULL,
    `color` VARCHAR(9) NULL,
    `author` VARCHAR(40) NULL,
    `user_id` INT NULL COMMENT 'user.id of the writer',
    `created_at` DATETIME NOT NULL,
    INDEX `idx_building` (`building_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
