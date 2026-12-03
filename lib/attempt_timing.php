<?php

declare(strict_types=1);

function attempt_deadline_timestamp(?string $deadlineAt): ?int
{
    if ($deadlineAt === null || !preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $deadlineAt)) return null;
    $deadline = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $deadlineAt);
    $errors = DateTimeImmutable::getLastErrors();
    if (!$deadline || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) return null;
    return $deadline->getTimestamp();
}

function attempt_deadline_allows_submission(?string $deadlineAt, ?int $now = null, int $graceSeconds = 30): bool
{
    $deadline = attempt_deadline_timestamp($deadlineAt);
    if ($deadline === null) return false;
    return ($now ?? time()) <= $deadline + max(0, $graceSeconds);
}
