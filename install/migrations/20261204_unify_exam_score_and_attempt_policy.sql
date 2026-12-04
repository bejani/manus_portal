-- Standardize the existing one-regular-attempt plus one-retake policy for every student.
-- The highest completed, non-revoked attempt becomes the official score for every exam.
ALTER TABLE exams
  MODIFY COLUMN max_attempts TINYINT UNSIGNED NOT NULL DEFAULT 2,
  MODIFY COLUMN score_policy ENUM('latest','best') NOT NULL DEFAULT 'best';

UPDATE exams
SET max_attempts = 2,
    score_policy = 'best';
