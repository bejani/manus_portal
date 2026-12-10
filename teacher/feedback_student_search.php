<?php
declare(strict_types=1);

require_once __DIR__ . '/../lib/bootstrap.php';
require_role('teacher', 'admin');

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store, max-age=0');

$userId = (int) current_user()['id'];
$isAdmin = current_user()['role'] === 'admin';
$classId = get_int('class_id');
$rawQuery = $_GET['q'] ?? '';
$query = is_string($rawQuery) ? trim(text_substr($rawQuery, 0, 120)) : '';
$characterCount = preg_match_all('/./us', $query);

$deny = static function (int $status, string $message) {
    http_response_code($status);
    echo json_encode(['items' => [], 'message' => $message], JSON_UNESCAPED_UNICODE);
    exit;
};

if ($classId < 1) {
    $deny(400, 'کلاس معتبر نیست.');
}

$permissionSql = $isAdmin
    ? 'SELECT COUNT(*) FROM classes WHERE id=?'
    : 'SELECT COUNT(*) FROM classes c WHERE c.id=? AND (EXISTS (SELECT 1 FROM teacher_classes tc WHERE tc.class_id=c.id AND tc.teacher_id=?) OR EXISTS (SELECT 1 FROM class_subjects cs WHERE cs.class_id=c.id AND cs.teacher_id=?))';
$permission = db()->prepare($permissionSql);
$permission->execute($isAdmin ? [$classId] : [$classId, $userId, $userId]);
if ((int) $permission->fetchColumn() < 1) {
    $deny(403, 'دسترسی به این کلاس مجاز نیست.');
}

if ($query === '' || $characterCount === false || $characterCount < 2) {
    echo json_encode(['items' => [], 'message' => 'برای جست‌وجو دست‌کم دو نویسه وارد کنید.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$like = '%' . $query . '%';
$stmt = db()->prepare(
    "SELECT u.id, u.full_name, u.mobile
     FROM class_students cs
     JOIN users u ON u.id=cs.student_id
     WHERE cs.class_id=? AND u.role='student'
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
