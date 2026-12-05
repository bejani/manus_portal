<?php
require_once __DIR__ . '/../lib/bootstrap.php';
require_login();
// Initialize a non-empty token before POST verification; an empty expected and submitted token must never pass.
csrf_token();

$actorId = (int) (current_user()['id'] ?? 0);
if ($actorId <= 0) {
    http_response_code(403);
    exit('مجوز دسترسی ندارید.');
}

$actorStmt = db()->prepare('SELECT role, is_active FROM users WHERE id = ? LIMIT 1');
$actorStmt->execute([$actorId]);
$actor = $actorStmt->fetch();
if (!$actor || !(int) $actor['is_active'] || !in_array($actor['role'], ['student', 'admin'], true)) {
    http_response_code(403);
    exit('فقط دانش‌آموزِ مالک تلاش یا مدیر فعال می‌تواند لینک اشتراک بسازد.');
}
$actorRole = (string) $actor['role'];
$attemptId = get_int('id');

$loadAuthorizedAttempt = static function (bool $forUpdate = false) use ($actorId, $actorRole, $attemptId): ?array {
    $sql = "SELECT a.*, e.title AS exam_title, u.full_name AS student_name
            FROM attempts a
            JOIN exams e ON e.id = a.exam_id
            JOIN users u ON u.id = a.student_id
            JOIN users actor ON actor.id = ?
            WHERE a.id = ?
              AND actor.role = ?
              AND actor.is_active = 1
              AND a.status IN ('submitted', 'reviewed')
              AND a.revoked_at IS NULL";
    $params = [$actorId, $attemptId, $actorRole];

    if ($actorRole === 'student') {
        $sql .= ' AND a.student_id = actor.id';
    }
    if ($forUpdate) {
        $sql .= ' FOR UPDATE';
    }

    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    $attempt = $stmt->fetch();
    return $attempt ?: null;
};

$attempt = $loadAuthorizedAttempt();
if (!$attempt) {
    http_response_code(404);
    exit('کارنامه پیدا نشد یا دسترسی ندارید.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $pdo = db();

    try {
        $pdo->beginTransaction();
        // Recheck role, ownership, active account, and attempt state while locking the attempt row.
        $attempt = $loadAuthorizedAttempt(true);
        if (!$attempt) {
            $pdo->rollBack();
            http_response_code(404);
            exit('کارنامه پیدا نشد یا دسترسی ندارید.');
        }

        $daysInput = $_POST['days'] ?? 7;
        $days = is_scalar($daysInput) ? (int) $daysInput : 7;
        $days = max(1, min(30, $days));
        $token = bin2hex(random_bytes(32));
        $expiresAt = date('Y-m-d H:i:s', time() + ($days * 86400));

        $insert = $pdo->prepare('INSERT INTO report_shares (attempt_id, token, expires_at, created_by) VALUES (?, ?, ?, ?)');
        $insert->execute([$attemptId, $token, $expiresAt, $actorId]);
        $pdo->commit();

        $created = url('reports/view.php?token=' . $token);
        flash('success', 'لینک گزارش ایجاد شد: ' . $created);
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        app_log('Report share creation failed', $e);
        http_response_code(500);
        exit('ایجاد لینک گزارش انجام نشد. لطفاً دوباره تلاش کنید.');
    }
}

$title = 'اشتراک گزارش';
require __DIR__ . '/../partials/header.php';
?>
<div class="card">
    <h1>اشتراک گزارش</h1>
    <p>گزارش آزمون <strong><?= e($attempt['exam_title']) ?></strong> برای <?= e($attempt['student_name']) ?></p>
    <p class="muted">فقط دانش‌آموزِ صاحب کارنامه و مدیر سامانه مجاز به ایجاد لینک هستند. این لینک، گزارشِ یک تلاشِ تکمیل‌شده و لغونشده را به اشتراک می‌گذارد.</p>
    <form method="post" action="<?= e(url('reports/share.php?id=' . $attemptId)) ?>">
        <?= csrf_field() ?>
        <div class="form-group">
            <label for="share-days">اعتبار لینک (روز)</label>
            <input type="number" id="share-days" name="days" value="7" min="1" max="30">
        </div>
        <button class="btn btn-primary" type="submit">ایجاد لینک</button>
    </form>
    <?php if (!empty($created)): ?>
        <div class="alert success" style="margin-top:20px">
            <input value="<?= e($created) ?>" readonly onclick="this.select()">
        </div>
    <?php endif; ?>
</div>
<?php require __DIR__ . '/../partials/footer.php'; ?>
