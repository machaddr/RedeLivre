-- Back up the instance first. Run this once before updating the application files.
CREATE TABLE IF NOT EXISTS content_reports (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    reporter_id BIGINT UNSIGNED NULL,
    kind ENUM('post','space','newsletter','issue','comment','chat','message') NOT NULL,
    target_id BIGINT UNSIGNED NOT NULL,
    owner_id BIGINT UNSIGNED NULL,
    reason ENUM('spam','abuse','hate','safety','privacy','other') NOT NULL,
    details VARCHAR(1000) NOT NULL DEFAULT '',
    status ENUM('open','resolved','dismissed','banned') NOT NULL DEFAULT 'open',
    reviewer_id BIGINT UNSIGNED NULL,
    decision_note VARCHAR(500) NOT NULL DEFAULT '',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_at DATETIME NULL,
    pending TINYINT GENERATED ALWAYS AS (IF(status = 'open', 1, NULL)) STORED,
    UNIQUE KEY uniq_active_report (reporter_id, kind, target_id, pending),
    KEY idx_reports_inbox (status, id),
    KEY idx_reports_user_time (reporter_id, created_at),
    KEY idx_reports_target (kind, target_id, status),
    CONSTRAINT fk_reports_member FOREIGN KEY (reporter_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_reports_owner FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_reports_reviewer FOREIGN KEY (reviewer_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
