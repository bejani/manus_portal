<?php
declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class SchemaIntegrityTest extends TestCase
{
    private static ?PDO $pdo = null;

    public static function setUpBeforeClass(): void
    {
        $name = getenv('TEST_DB_NAME') ?: '';
        if (getenv('ALLOW_DISPOSABLE_TEST_DB') !== '1' || !str_starts_with($name, 'ci_exam_')) {
            self::markTestSkipped('Integration tests require ALLOW_DISPOSABLE_TEST_DB=1 and a disposable ci_exam_* database.');
        }
        $host = getenv('TEST_DB_HOST') ?: '127.0.0.1';
        $port = getenv('TEST_DB_PORT') ?: '3306';
        self::$pdo = new PDO("mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4", getenv('TEST_DB_USER') ?: 'root', getenv('TEST_DB_PASSWORD') ?: '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    }

    protected function setUp(): void
    {
        self::$pdo?->exec('DELETE FROM answers');
        self::$pdo?->exec('DELETE FROM attempts');
    }

    public function testDatabaseSchemaIncludesIdempotencyConstraints(): void
    {
        $attemptIndexes = self::$pdo->query("SHOW INDEX FROM attempts WHERE Key_name='uq_attempt_active_student_exam'")->fetchAll();
        $answerIndexes = self::$pdo->query("SHOW INDEX FROM answers WHERE Key_name='uq_answer_attempt_question'")->fetchAll();
        self::assertNotEmpty($attemptIndexes, 'The active-attempt uniqueness constraint is missing.');
        self::assertNotEmpty($answerIndexes, 'The per-attempt answer uniqueness constraint is missing.');
    }

    public function testDuplicateActiveAttemptAndAnswerAreRejectedByDatabase(): void
    {
        $pdo = self::$pdo;
        $pdo->exec("INSERT INTO users (role,full_name,mobile,password_hash) VALUES ('student','CI student','ci-" . bin2hex(random_bytes(5)) . "', 'not-a-login-hash')");
        $student = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO subjects (title,created_by) VALUES ('CI subject',1)");
        $subject = (int) $pdo->lastInsertId();
        $pdo->exec("INSERT INTO classes (title,created_by) VALUES ('CI class',1)");
        $class = (int) $pdo->lastInsertId();
        $stmt = $pdo->prepare("INSERT INTO exams (subject_id,class_id,title,created_by) VALUES (?,?,'CI exam',1)");
        $stmt->execute([$subject, $class]);
        $exam = (int) $pdo->lastInsertId();
        $stmt = $pdo->prepare("INSERT INTO attempts (exam_id,student_id,started_at) VALUES (?,?,NOW())");
        $stmt->execute([$exam, $student]);
        $attempt = (int) $pdo->lastInsertId();
        try {
            $stmt->execute([$exam, $student]);
            self::fail('A second active attempt was accepted.');
        } catch (PDOException) {
            self::assertTrue(true);
        }
        $pdo->exec("INSERT INTO questions (exam_id,question_text,question_type,score) VALUES ({$exam},'CI question','short',1)");
        $question = (int) $pdo->lastInsertId();
        $answer = $pdo->prepare('INSERT INTO answers (attempt_id,question_id,answer_text) VALUES (?,?,?)');
        $answer->execute([$attempt, $question, 'first']);
        try {
            $answer->execute([$attempt, $question, 'duplicate']);
            self::fail('A duplicate answer for the same attempt/question was accepted.');
        } catch (PDOException) {
            self::assertTrue(true);
        }
    }
}
