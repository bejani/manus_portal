<?php
require_once __DIR__ . '/../lib/bootstrap.php';
require_role('student');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
$studentId = (int) current_user()['id'];
$attemptId = get_int('attempt_id');
$stmt = db()->prepare("SELECT a.deadline_at FROM attempts a JOIN exams e ON e.id=a.exam_id WHERE a.id=? AND a.student_id=? AND a.status='in_progress' AND a.revoked_at IS NULL AND e.status='published' AND e.archived_at IS NULL");
$stmt->execute([$attemptId, $studentId]);
$attempt = $stmt->fetch();
if (!$attempt || empty($attempt['deadline_at'])) {
    http_response_code(404);
    echo json_encode(['ok' => false], JSON_UNESCAPED_UNICODE);
    exit;
}
echo json_encode([
    'ok' => true,
    'server_now' => time(),
    'deadline' => strtotime((string) $attempt['deadline_at']),
], JSON_UNESCAPED_UNICODE);
