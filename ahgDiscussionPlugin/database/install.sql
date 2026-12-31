-- ahgDiscussionPlugin (#296): discussion threads on archival descriptions.
-- One thread per description: the posts on a record are its thread.

CREATE TABLE IF NOT EXISTS discussion_post (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    object_id INT NOT NULL COMMENT 'information_object.id the thread belongs to',
    user_id INT NOT NULL COMMENT 'user.id of the author',
    body TEXT NOT NULL COMMENT 'Plain text; @username mentions',
    status VARCHAR(20) NOT NULL DEFAULT 'visible' COMMENT 'visible, hidden, deleted',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    moderated_by INT NULL COMMENT 'user.id of the last moderator',
    moderated_at DATETIME NULL,
    INDEX idx_discussion_post_object (object_id, created_at),
    INDEX idx_discussion_post_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- In-app notifications: a mention, or a new post in a thread the user took part in.
CREATE TABLE IF NOT EXISTS discussion_notification (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL COMMENT 'user.id notified',
    post_id BIGINT UNSIGNED NOT NULL,
    reason VARCHAR(20) NOT NULL COMMENT 'mention, reply',
    emailed TINYINT(1) NOT NULL DEFAULT 0,
    read_at DATETIME NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_discussion_notification (user_id, post_id),
    INDEX idx_discussion_notification_unread (user_id, read_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Every moderation step, kept even when the post is deleted.
CREATE TABLE IF NOT EXISTS discussion_moderation (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    post_id BIGINT UNSIGNED NOT NULL,
    action VARCHAR(20) NOT NULL COMMENT 'hide, unhide, delete',
    reason VARCHAR(500) NULL,
    moderator_id INT NOT NULL COMMENT 'user.id',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_discussion_moderation_post (post_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Settings: researchers off by default; email on.
INSERT IGNORE INTO ahg_settings (setting_key, setting_value, setting_type, setting_group, description) VALUES
('discussion_researchers_enabled', '0', 'boolean', 'discussion', 'Researchers (signed-in users who are not staff) may read and post in discussion threads'),
('discussion_email_notifications', '1', 'boolean', 'discussion', 'Email users when they are mentioned or a thread they posted in has a new post');
