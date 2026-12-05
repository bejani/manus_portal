<?php
require_once __DIR__ . '/../lib/bootstrap.php';
require_once __DIR__ . '/../lib/attempt_policy.php';
require_role('teacher', 'admin');

$examId = get_int('exam_id');
$userId = (int) current_user()['id'];
$isAdmin = current_user()['role'] === 'admin';
$ownerFilter = $isAdmin ? '' : ' AND e.created_by = ?';
$params = $isAdmin ? [$examId] : [$examId, $userId];

$statement = db()->prepare(
    "SELECT e.*, s.title subject_title, c.title class_title
     FROM exams e
     JOIN subjects s ON s.id = e.subject_id
     JOIN classes c ON c.id = e.class_id
     WHERE e.id = ?$ownerFilter"
);
$statement->execute($params);
$exam = $statement->fetch();

if (!$exam) {
    http_response_code(404);
    exit('آزمون پیدا نشد یا دسترسی ندارید.');
}

$statement = db()->prepare(
    "SELECT a.*, u.full_name, u.mobile
     FROM attempts a
     JOIN exams e ON e.id = a.exam_id
     JOIN users u ON u.id = a.student_id
     WHERE a.exam_id = ?
       AND " . best_completed_attempt_condition('a') . "$ownerFilter
     ORDER BY " . best_completed_attempt_order('a') . ", u.full_name ASC, a.student_id ASC"
);
$statement->execute($params);
$rows = $statement->fetchAll();

$scores = array_map(fn($row) => (float) ($row['score'] ?? 0), $rows);
$average = $scores ? array_sum($scores) / count($scores) : 0;
$highest = $scores ? max($scores) : 0;
$lowest = $scores ? min($scores) : 0;
$title = 'نتایج آزمون';
require __DIR__ . '/../partials/header.php';
?>
<h1>نتایج: <?= e($exam['title']) ?></h1>
<p class="muted"><?= e($exam['subject_title']) ?> — <?= e($exam['class_title']) ?></p>
<div class="grid grid-3">
    <div class="card stat"><span>تعداد پاسخ‌ها</span><strong><?= count($rows) ?></strong></div>
    <div class="card stat"><span>میانگین نمره (از <?= format_score($exam['total_score']) ?>)</span><strong><?= format_score($average) ?></strong></div>
    <div class="card stat"><span>بیشینه / کمینه (از <?= format_score($exam['total_score']) ?>)</span><strong><?= format_score($highest) ?> / <?= format_score($lowest) ?></strong></div>
</div>
<div class="card table-wrap">
    <table class="table">
        <thead>
            <tr>
                <?php if (count($rows) > 10): ?><th>ردیف</th><?php endif; ?>
                <th>دانش‌آموز</th><th>موبایل</th><th>وضعیت</th><th>نمره نهایی (بهترین تلاش تکمیل‌شده)</th><th>درصد</th><th>مدت پاسخ‌گویی</th><th>ثبت</th><th>داوری</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($rows as $rowIndex => $row): ?>
                <tr>
                    <?php if (count($rows) > 10): ?><td><?= number_format($rowIndex + 1) ?></td><?php endif; ?>
                    <td><?= e($row['full_name']) ?></td>
                    <td><?= e($row['mobile']) ?></td>
                    <td><?= e($row['status']) ?></td>
                    <td><?= format_score($row['score']) ?> / <?= format_score($exam['total_score']) ?></td>
                    <td><?= format_score($row['percentage']) ?>%</td>
                    <td><?= e(format_attempt_duration($row['started_at'] ?? null, $row['submitted_at'] ?? null)) ?></td>
                    <td><?= e($row['submitted_at']) ?></td>
                    <td><a class="btn btn-sm btn-primary" href="<?= e(url('teacher/grade.php?attempt_id=' . $row['id'])) ?>">داوری تشریحی</a></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>
<a class="btn btn-light" href="<?= e(url('teacher/index.php')) ?>">بازگشت</a>
<?php require __DIR__ . '/../partials/footer.php'; ?>
