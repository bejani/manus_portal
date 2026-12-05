<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class AttemptPolicyTest extends TestCase
{
    public function testAttemptLimitHasSafeDefaultAndMinimum(): void
    {
        self::assertSame(2, exam_attempt_limit([]));
        self::assertSame(1, exam_attempt_limit(['max_attempts' => 0]));
        self::assertSame(4, exam_attempt_limit(['max_attempts' => 4]));
    }

    public function testRemainingAttemptsIncludesRecordedRevokedAttempts(): void
    {
        self::assertSame(0, exam_attempts_remaining(['max_attempts' => 2], 3));
        self::assertSame(1, exam_attempts_remaining(['max_attempts' => 2], 1));
    }

    public function testBestScoreIgnoresActiveAndRevokedAttemptsAndBreaksTiesDeterministically(): void
    {
        $rows = [
            ['id'=>1, 'status'=>'submitted', 'score'=>17, 'attempt_no'=>1],
            ['id'=>2, 'status'=>'reviewed', 'score'=>19, 'attempt_no'=>2],
            ['id'=>3, 'status'=>'in_progress', 'score'=>20, 'attempt_no'=>3],
            ['id'=>4, 'status'=>'submitted', 'score'=>20, 'attempt_no'=>4, 'revoked_at'=>'2026-12-01 00:00:00'],
        ];
        self::assertSame(2, best_completed_attempt($rows)['id']);
        self::assertSame(1, compare_completed_attempts(
            ['id'=>10, 'status'=>'submitted', 'score'=>18, 'attempt_no'=>2],
            ['id'=>11, 'status'=>'submitted', 'score'=>18, 'attempt_no'=>1]
        ));
    }

    public function testAliasValidationRejectsSqlFragments(): void
    {
        self::assertStringContainsString('a.score', best_completed_attempt_order('a'));
        $this->expectException(InvalidArgumentException::class);
        best_completed_attempt_condition('a; DROP TABLE attempts');
    }
}
