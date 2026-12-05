-- 5 December 2026: ahg_loan_history is written when a loan is extended or returned (loan actions) and exists on PSIS, but no install file created it, so a fresh install failed on those actions.
-- Idempotent: safe to run more than once.

CREATE TABLE IF NOT EXISTS ahg_loan_history (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    loan_id BIGINT UNSIGNED NOT NULL,
    action VARCHAR(100) NOT NULL COMMENT 'extended, returned',
    details JSON DEFAULT NULL,
    user_id INT DEFAULT NULL,
    created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_loan_history_loan (loan_id),
    INDEX idx_loan_history_action (action),
    FOREIGN KEY (loan_id) REFERENCES ahg_loan(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
