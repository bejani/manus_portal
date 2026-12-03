-- Persist each attempt's deadline and backfill existing attempts from start + exam duration.
SET @has_attempt_deadline := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'attempts' AND COLUMN_NAME = 'deadline_at'
);
SET @ddl_attempt_deadline := IF(
  @has_attempt_deadline = 0,
  'ALTER TABLE attempts ADD COLUMN deadline_at DATETIME NULL AFTER started_at',
  'SELECT 1'
);
PREPARE stmt_attempt_deadline FROM @ddl_attempt_deadline;
EXECUTE stmt_attempt_deadline;
DEALLOCATE PREPARE stmt_attempt_deadline;

UPDATE attempts a
JOIN exams e ON e.id = a.exam_id
SET a.deadline_at = DATE_ADD(a.started_at, INTERVAL e.duration_minutes MINUTE)
WHERE a.deadline_at IS NULL;
