-- Enforce at most one non-revoked in-progress attempt per exam and student.
-- Preflight: this query must return no rows before applying the ALTER TABLE below.
-- If duplicates exist, review them and manually choose which attempt remains active;
-- do not silently revoke or discard student drafts.
SELECT exam_id, student_id, COUNT(*) AS active_attempts
FROM attempts
WHERE status = 'in_progress' AND revoked_at IS NULL
GROUP BY exam_id, student_id
HAVING COUNT(*) > 1;

-- MySQL/MariaDB unique indexes allow multiple NULL values. The generated slot is 1
-- only for an active attempt, and NULL for submitted/reviewed/revoked attempts.
ALTER TABLE attempts
  ADD COLUMN active_slot TINYINT GENERATED ALWAYS AS (
    CASE WHEN status = 'in_progress' AND revoked_at IS NULL THEN 1 ELSE NULL END
  ) STORED,
  ADD UNIQUE KEY uq_attempt_active_student_exam (exam_id, student_id, active_slot);
