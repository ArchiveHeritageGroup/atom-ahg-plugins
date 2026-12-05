-- 5 December 2026: marketplace_favourite was read and written by
-- apiFavouriteAction and listingAction but never created, so saving a
-- listing as a favourite failed. Idempotent: safe to run more than once.

CREATE TABLE IF NOT EXISTS marketplace_favourite (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    listing_id BIGINT UNSIGNED NOT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uk_user_listing (user_id, listing_id),
    INDEX idx_listing (listing_id),
    CONSTRAINT fk_favourite_listing FOREIGN KEY (listing_id) REFERENCES marketplace_listing(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
