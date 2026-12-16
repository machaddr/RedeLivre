-- After 002_content_reports.sql. Existing reports retain their original submission date.
CREATE TABLE IF NOT EXISTS content_report_events (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    report_id BIGINT UNSIGNED NOT NULL,
    event_type ENUM('context','reviewing','released','withdrawn','closed') NOT NULL,
    message VARCHAR(1000) NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_report_timeline (report_id, id),
    KEY idx_report_event (report_id, event_type),
    CONSTRAINT fk_report_timeline FOREIGN KEY (report_id) REFERENCES content_reports(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
