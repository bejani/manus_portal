-- Store unsubmitted responses separately from graded answers. Safe to rerun.
CREATE TABLE IF NOT EXISTS attempt_drafts (
  attempt_id INT UNSIGNED NOT NULL,
  question_id INT UNSIGNED NOT NULL,
  answer_value TEXT NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (attempt_id, question_id),
  INDEX idx_attempt_drafts_updated (updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
