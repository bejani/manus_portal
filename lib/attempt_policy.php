<?php

/**
 * SQL predicate selecting the best completed, non-revoked attempt per student/exam.
 * Ties are resolved in favor of the later attempt number, then the greater attempt ID.
 * The alias is validated because SQL identifiers cannot be bound as parameters.
 */
function best_completed_attempt_condition(string $alias = 'a'): string
{
    if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $alias)) {
        throw new InvalidArgumentException('Invalid SQL alias for best-attempt selection.');
    }

    return "{$alias}.status IN ('submitted','reviewed')
        AND {$alias}.revoked_at IS NULL
        AND NOT EXISTS (
            SELECT 1
            FROM attempts better_attempt
            WHERE better_attempt.exam_id = {$alias}.exam_id
              AND better_attempt.student_id = {$alias}.student_id
              AND better_attempt.status IN ('submitted','reviewed')
              AND better_attempt.revoked_at IS NULL
              AND (
                    COALESCE(better_attempt.score, -1) > COALESCE({$alias}.score, -1)
                    OR (
                        COALESCE(better_attempt.score, -1) = COALESCE({$alias}.score, -1)
                        AND (
                            better_attempt.attempt_no > {$alias}.attempt_no
                            OR (better_attempt.attempt_no = {$alias}.attempt_no AND better_attempt.id > {$alias}.id)
                        )
                    )
              )
        )";
}
