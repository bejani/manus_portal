<?php
declare(strict_types=1);

/** Return the number of currently actionable items shown by the attention center. */
function attention_badge_count(int $userId, string $role): int
{
    if ($userId < 1 || !in_array($role, ['admin', 'teacher'], true)) return 0;

    $isAdmin = $role === 'admin';
    $ownerPending = $isAdmin ? '' : ' AND e.created_by=?';
    $ownerUpcoming = $isAdmin ? '' : ' AND e.created_by=?';

    $sql = "SELECT
        (SELECT COUNT(*)
         FROM answers a
         JOIN questions q ON q.id=a.question_id
         JOIN attempts at ON at.id=a.attempt_id
         JOIN exams e ON e.id=at.exam_id
         WHERE at.revoked_at IS NULL AND at.status IN ('submitted','reviewed')
           AND q.question_type='short' AND a.awarded_score IS NULL
           AND a.answer_text IS NOT NULL AND TRIM(a.answer_text)<>''$ownerPending)
        + (SELECT COUNT(*) FROM exams e
           WHERE e.archived_at IS NULL AND e.status='published'
             AND e.starts_at>CURRENT_TIMESTAMP
             AND e.starts_at<=DATE_ADD(CURRENT_TIMESTAMP,INTERVAL 7 DAY)
             AND (e.ends_at IS NULL OR e.ends_at>=CURRENT_TIMESTAMP)$ownerUpcoming)
        + (SELECT COUNT(*) FROM notifications n WHERE n.user_id=? AND n.is_read=0)";

    if ($isAdmin) {
        $sql .= " + (SELECT COUNT(*) FROM exams e
                     WHERE e.archived_at IS NULL AND e.status='published' AND e.random_per_student=0
                       AND NOT EXISTS (SELECT 1 FROM questions q WHERE q.exam_id=e.id))
                  + (SELECT COUNT(*) FROM exams e
                     WHERE e.archived_at IS NULL AND e.status='published'
                       AND NOT EXISTS (SELECT 1 FROM class_students cs WHERE cs.class_id=e.class_id))";
    }

    $params = [];
    if (!$isAdmin) $params[] = $userId;
    if (!$isAdmin) $params[] = $userId;
    $params[] = $userId;

    $statement = db()->prepare($sql);
    $statement->execute($params);
    return max(0, (int) $statement->fetchColumn());
}
