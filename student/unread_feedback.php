<?php
declare(strict_types=1);

require_once __DIR__ . '/../lib/bootstrap.php';
require_role('student');

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, max-age=0');

$stmt = db()->prepare(
    "SELECT COUNT(*) unread_count, COALESCE(MAX(id), 0) latest_id
     FROM notifications
     WHERE user_id=? AND type='feedback' AND is_read=0"
);
$stmt->execute([(int) current_user()['id']]);
$row = $stmt->fetch() ?: ['unread_count' => 0, 'latest_id' => 0];

echo json_encode([
    'count' => (int) $row['unread_count'],
    'latest_id' => (int) $row['latest_id'],
], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
