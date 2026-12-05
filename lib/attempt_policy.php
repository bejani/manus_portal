<?php

/** Default number of recorded attempts when an exam has no explicit limit. */
const EXAM_DEFAULT_MAX_ATTEMPTS = 2;

/** The product contract always uses the best completed, non-revoked score. */
const EXAM_SCORE_POLICY = 'best';

/** Return the configured maximum number of attempts for an exam. */
function exam_attempt_limit(array $exam): int
{
    return max(1, (int) ($exam['max_attempts'] ?? EXAM_DEFAULT_MAX_ATTEMPTS));
}

/** Attempts remaining are based on all persisted attempts, including revoked attempts. */
function exam_attempts_remaining(array $exam, int $recordedAttemptCount): int
{
    return max(0, exam_attempt_limit($exam) - max(0, $recordedAttemptCount));
}

/** A score candidate must be submitted or reviewed and must not have been revoked. */
function attempt_is_final_score_candidate(array $attempt): bool
{
    return in_array((string) ($attempt['status'] ?? ''), ['submitted', 'reviewed'], true)
        && empty($attempt['revoked_at']);
}

/**
 * Compare two eligible attempts. A positive result means $left is the official
 * choice over $right: higher score, then later attempt number, then greater ID.
 */
function compare_completed_attempts(array $left, array $right): int
{
    $leftScore = ($left['score'] ?? null) === null ? -1.0 : (float) $left['score'];
    $rightScore = ($right['score'] ?? null) === null ? -1.0 : (float) $right['score'];
    if ($leftScore > $rightScore) {
        return 1;
    }
    if ($leftScore < $rightScore) {
        return -1;
    }

    $leftAttemptNo = (int) ($left['attempt_no'] ?? 0);
    $rightAttemptNo = (int) ($right['attempt_no'] ?? 0);
    if ($leftAttemptNo !== $rightAttemptNo) {
        return $leftAttemptNo > $rightAttemptNo ? 1 : -1;
    }

    $leftId = (int) ($left['id'] ?? 0);
    $rightId = (int) ($right['id'] ?? 0);
    return $leftId <=> $rightId;
}

/** Return the best eligible attempt from rows already loaded for one exam/student. */
function best_completed_attempt(array $attempts, ?int $excludeAttemptId = null): ?array
{
    $best = null;
    foreach ($attempts as $attempt) {
        if (!is_array($attempt) || !attempt_is_final_score_candidate($attempt)) {
            continue;
        }
        if ($excludeAttemptId !== null && (int) ($attempt['id'] ?? 0) === $excludeAttemptId) {
            continue;
        }
        if ($best === null || compare_completed_attempts($attempt, $best) > 0) {
            $best = $attempt;
        }
    }

    return $best;
}

/** Human-readable explanation of the per-exam attempt and final-score contract. */
function exam_attempt_policy_summary(array $exam): string
{
    $limit = exam_attempt_limit($exam);
    $retakeCount = $limit - 1;
    if ($retakeCount === 0) {
        $retakeDescription = 'فرصت مجدد ندارد';
    } elseif ($retakeCount === 1) {
        $retakeDescription = 'یک فرصت مجدد اختیاری دارد';
    } else {
        $retakeDescription = number_format($retakeCount) . ' فرصت مجدد اختیاری دارد';
    }

    return 'هر دانش‌آموز حداکثر ' . number_format($limit)
        . ' تلاش ثبت می‌کند؛ تلاش اول عادی است و ' . $retakeDescription
        . '. نمرهٔ نهایی، بالاترین نمرهٔ تلاش‌های ثبت‌شده و لغونشده است. '
        . 'تلاش بازنشانی‌شده از سوابق حذف نمی‌شود و در سقف تلاش حساب می‌شود.';
}

/** Validate a SQL alias because identifiers cannot be bound as parameters. */
function attempt_policy_validate_alias(string $alias): string
{
    if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $alias)) {
        throw new InvalidArgumentException('Invalid SQL alias for attempt selection.');
    }

    return $alias;
}

/** Deterministic SQL ordering corresponding to compare_completed_attempts(). */
function best_completed_attempt_order(string $alias = 'a'): string
{
    $alias = attempt_policy_validate_alias($alias);
    return "COALESCE({$alias}.score, -1) DESC, {$alias}.attempt_no DESC, {$alias}.id DESC";
}

/**
 * SQL predicate selecting the best completed, non-revoked attempt per student/exam.
 * Ties are resolved in favor of the later attempt number, then the greater attempt ID.
 */
function best_completed_attempt_condition(string $alias = 'a'): string
{
    $alias = attempt_policy_validate_alias($alias);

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
