<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class AttemptTimingTest extends TestCase
{
    public function testDeadlineAllowsSubmissionThroughGraceBoundary(): void
    {
        $deadline = '2026-12-05 10:00:00';
        $timestamp = attempt_deadline_timestamp($deadline);
        self::assertNotNull($timestamp);
        self::assertTrue(attempt_deadline_allows_submission($deadline, $timestamp + 30, 30));
        self::assertFalse(attempt_deadline_allows_submission($deadline, $timestamp + 31, 30));
    }

    public function testMalformedOrMissingDeadlineIsRejected(): void
    {
        self::assertNull(attempt_deadline_timestamp('not-a-date'));
        self::assertFalse(attempt_deadline_allows_submission(null, 0));
        self::assertFalse(attempt_deadline_allows_submission('2026-02-31 10:00:00', 0));
    }

    public function testNegativeGraceIsTreatedAsZero(): void
    {
        $deadline = '2026-12-05 10:00:00';
        $timestamp = attempt_deadline_timestamp($deadline);
        self::assertTrue(attempt_deadline_allows_submission($deadline, $timestamp, -10));
        self::assertFalse(attempt_deadline_allows_submission($deadline, $timestamp + 1, -10));
    }
}
