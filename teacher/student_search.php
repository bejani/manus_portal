<?php
declare(strict_types=1);

require_once __DIR__ . '/../lib/bootstrap.php';
require_role('teacher');

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, max-age=0');

$teacherId = (int) current_user()['id'];
$classId = get_int('class_id');
$queryInput = $_GET['q'] ?? '';
$query = is_string($queryInput) ? trim(text_substr($queryInput, 0, 120)) : '';
$characterCount = preg_match_all('/./us', $query);

if ($classId < 1) {
    http_response_code(400);
    echo json_encode(['items' => [], 'has_more' => false, 'message' => 'کلاس معتبر نیست.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$permission = db()->prepare(
    'SELECT COUNT(*) FROM classes c
     WHERE c.id = ? AND (
         EXISTS (SELECT 1 FROM teacher_classes tc WHERE tc.class_id = c.id AND tc.teacher_id = ?)
         OR EXISTS (SELECT 1 FROM class_subjects cs WHERE cs.class_id = c.id AND cs.teacher_id = ?)
     )'
);
$permission->execute([$classId, $teacherId, $teacherId]);
if ((int) $permission->fetchColumn() < 1) {
    http_response_code(403);
    echo json_encode(['items' => [], 'has_more' => false, 'message' => 'دسترسی به این کلاس مجاز نیست.'], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($query === '' || $characterCount === false || $characterCount < 2) {
    echo json_encode(['items' => [], 'has_more' => false, 'message' => 'برای جست‌وجو دست‌کم دو نویسه وارد کنید.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$like = '%' . $query . '%';
$stmt = db()->prepare(
    "SELECT u.id, u.full_name, u.mobile
     FROM users u
     WHERE u.role = 'student' AND u.is_active = 1
       AND NOT EXISTS (
           SELECT 1 FROM class_students cs
           WHERE cs.class_id = ? AND cs.student_id = u.id
       )
       AND (u.full_name LIKE ? OR u.mobile LIKE ?)
     ORDER BY u.full_name, u.id
     LIMIT 21"
);
$stmt->execute([$classId, $like, $like]);
$rows = $stmt->fetchAll();
$hasMore = count($rows) > 20;
if ($hasMore) $rows = array_slice($rows, 0, 20);

$items = array_map(static fn(array $row): array => [
    'id' => (int) $row['id'],
    'full_name' => (string) $row['full_name'],
    'mobile' => (string) $row['mobile'],
], $rows);

echo json_encode(['items' => $items, 'has_more' => $hasMore], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
