<?php
require_once __DIR__ . '/../lib/bootstrap.php';
require_once __DIR__ . '/../lib/attempt_policy.php';

$token = preg_replace('/[^a-f0-9]/', '', (string) ($_GET['token'] ?? ''));
$shareStmt = db()->prepare("SELECT a.*, e.title AS exam_title, e.total_score, u.full_name AS student_name, s.title AS subject_title
    FROM report_shares r
    JOIN attempts a ON a.id = r.attempt_id
    JOIN exams e ON e.id = a.exam_id
    JOIN users u ON u.id = a.student_id
    JOIN subjects s ON s.id = e.subject_id
    JOIN users creator ON creator.id = r.created_by
    WHERE r.token = ?
      AND (r.expires_at IS NULL OR r.expires_at > NOW())
      AND a.status IN ('submitted', 'reviewed')
      AND a.revoked_at IS NULL
      AND (r.created_by = a.student_id OR creator.role = 'admin')");
$shareStmt->execute([$token]);
$report = $shareStmt->fetch();
if (!$report) {
    http_response_code(404);
    exit('لینک گزارش نامعتبر یا منقضی شده است.');
}

$bestStmt = db()->prepare("SELECT a.id, a.attempt_no, a.score, a.percentage
    FROM attempts a
    WHERE a.exam_id = ? AND a.student_id = ? AND " . best_completed_attempt_condition('a') . "
    ORDER BY a.score DESC, a.attempt_no DESC, a.id DESC
    LIMIT 1");
$bestStmt->execute([(int) $report['exam_id'], (int) $report['student_id']]);
$officialScore = $bestStmt->fetch() ?: null;

$answersStmt = db()->prepare('SELECT q.question_text, q.score, a.awarded_score, a.is_correct
    FROM answers a
    JOIN questions q ON q.id = a.question_id
    WHERE a.attempt_id = ?
    ORDER BY q.sort_order');
$answersStmt->execute([(int) $report['id']]);
$answers = $answersStmt->fetchAll();

$title = 'گزارش اشتراکی';
require __DIR__ . '/../partials/header.php';
?>
<div class="card">
    <h1>گزارش نتیجه آزمون</h1>
    <p>دانش‌آموز: <?= e($report['student_name']) ?> | آزمون: <?= e($report['exam_title']) ?> | درس: <?= e($report['subject_title']) ?></p>
    <div class="grid grid-2">
        <div><strong>نمرهٔ همین تلاش:</strong> <?= format_score($report['score']) ?> از <?= format_score($report['total_score']) ?></div>
        <div><strong>درصد همین تلاش:</strong> <?= format_score($report['percentage']) ?>%</div>
    </div>
    <?php if ($officialScore): ?>
        <div class="alert info" style="margin-top:16px">
            <strong>نمرهٔ نهایی آزمون:</strong> <?= format_score($officialScore['score']) ?> از <?= format_score($report['total_score']) ?>
            (بهترین تلاش تکمیل‌شده و لغونشده؛ تلاش شمارهٔ <?= e((string) $officialScore['attempt_no']) ?>).
        </div>
    <?php else: ?>
        <div class="alert info" style="margin-top:16px">هنوز تلاش تکمیل‌شده و لغونشده‌ای برای تعیین نمرهٔ نهایی وجود ندارد.</div>
    <?php endif; ?>
</div>
<div class="card">
    <h2>تحلیل پرسش‌ها</h2>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>پرسش</th><th>نمره</th><th>وضعیت</th></tr></thead>
            <tbody>
            <?php foreach ($answers as $answer): ?>
                <tr>
                    <td><?= e($answer['question_text']) ?></td>
                    <td><?= format_score($answer['awarded_score'] ?? 0) ?> / <?= format_score($answer['score']) ?></td>
                    <td><?= ((int) $answer['is_correct'] === 1 ? 'صحیح' : ((int) $answer['is_correct'] === 0 ? 'نادرست' : 'نیازمند بررسی')) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php require __DIR__ . '/../partials/footer.php'; ?>
