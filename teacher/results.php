<?php
require_once __DIR__ . '/../lib/bootstrap.php';
require_once __DIR__ . '/../lib/attempt_policy.php';
require_role('teacher', 'admin');

$examId = get_int('exam_id');
$userId = (int) current_user()['id'];
$isAdmin = current_user()['role'] === 'admin';
$ownerFilter = $isAdmin ? '' : ' AND e.created_by = ?';
$examParams = $isAdmin ? [$examId] : [$examId, $userId];

$statement = db()->prepare(
    "SELECT e.*, s.title subject_title, c.title class_title
     FROM exams e
     JOIN subjects s ON s.id = e.subject_id
     JOIN classes c ON c.id = e.class_id
     WHERE e.id = ?$ownerFilter"
);
$statement->execute($examParams);
$exam = $statement->fetch();
if (!$exam) {
    http_response_code(404);
    exit('آزمون پیدا نشد یا دسترسی ندارید.');
}

$search = trim((string) ($_GET['q'] ?? ''));
$pageSize = 50;
$requestedPage = max(1, get_int('page'));
$baseFrom = ' FROM attempts a JOIN exams e ON e.id=a.exam_id JOIN users u ON u.id=a.student_id WHERE a.exam_id=? AND ' . best_completed_attempt_condition('a') . $ownerFilter;
$params = $examParams;
if ($search !== '') {
    $baseFrom .= ' AND (u.full_name LIKE ? OR u.mobile LIKE ?)';
    $like = '%' . $search . '%';
    $params[] = $like;
    $params[] = $like;
}

$summaryStmt = db()->prepare(
    'SELECT COUNT(*) result_count, COALESCE(AVG(a.score),0) average_score, COALESCE(MAX(a.score),0) highest_score, COALESCE(MIN(a.score),0) lowest_score' . $baseFrom
);
$summaryStmt->execute($params);
$summary = $summaryStmt->fetch();
$totalRows = (int) ($summary['result_count'] ?? 0);
$average = (float) ($summary['average_score'] ?? 0);
$highest = (float) ($summary['highest_score'] ?? 0);
$lowest = (float) ($summary['lowest_score'] ?? 0);
$totalPages = max(1, (int) ceil($totalRows / $pageSize));
$page = min($requestedPage, $totalPages);
$offset = ($page - 1) * $pageSize;

$listStmt = db()->prepare(
    'SELECT a.*, u.full_name, u.mobile' . $baseFrom .
    ' ORDER BY ' . best_completed_attempt_order('a') . ', u.full_name ASC, a.student_id ASC LIMIT ' . (int) $pageSize . ' OFFSET ' . (int) $offset
);
$listStmt->execute($params);
$rows = $listStmt->fetchAll();
$paginationBase = 'teacher/results.php?' . http_build_query(['exam_id'=>$examId, 'q'=>$search]);
$title = 'نتایج آزمون';
require __DIR__ . '/../partials/header.php';
?>
<div class="report-workspace"><aside class="report-sidebar"><section class="report-sidebar-card"><span class="eyebrow">دسترسی سریع</span><h2>بخش‌های نتایج</h2><nav class="report-side-nav" aria-label="بخش‌های گزارش"><a href="#teacher-results-summary"><span class="report-nav-index">01</span><span class="report-nav-copy"><strong>خلاصهٔ نتایج</strong><small>میانگین و بازهٔ نمره‌ها</small></span></a><a href="#teacher-results-list"><span class="report-nav-index">02</span><span class="report-nav-copy"><strong>فهرست دانش‌آموزان</strong><small>جست‌وجو و صفحه‌بندی</small></span></a><a href="<?=e(url('teacher/exam_report.php?exam_id='.$examId))?>"><span class="report-nav-index">03</span><span class="report-nav-copy"><strong>گزارش تفصیلی آزمون</strong><small>تحلیل سؤال، فصل و نوع</small></span></a></nav></section></aside><div class="report-workspace-content"><h1>نتایج: <?=e($exam['title'])?></h1>
<p class="muted"><?=e($exam['subject_title'])?> — <?=e($exam['class_title'])?></p>
<div id="teacher-results-summary" data-report-panel class="grid grid-3 report-anchor">
    <div class="card stat"><span>تعداد پاسخ‌ها</span><strong><?=number_format($totalRows)?></strong></div>
    <div class="card stat"><span>میانگین نمره (از <?=format_score($exam['total_score'])?>)</span><strong><?=format_score($average)?></strong></div>
    <div class="card stat"><span>بیشینه / کمینه (از <?=format_score($exam['total_score'])?>)</span><strong><?=format_score($highest)?> / <?=format_score($lowest)?></strong></div>
</div>
<div id="teacher-results-list" data-report-panel class="card report-anchor">
    <form method="get" class="search-form" style="margin-bottom:16px">
        <input type="hidden" name="exam_id" value="<?=$examId?>">
        <label for="result-search">جست‌وجوی نام یا موبایل دانش‌آموز</label>
        <input id="result-search" name="q" value="<?=e($search)?>" placeholder="نام یا شمارهٔ موبایل">
        <button class="btn btn-primary">جست‌وجو</button>
        <?php if ($search !== ''): ?><a class="btn btn-light" href="<?=e(url('teacher/results.php?exam_id=' . $examId))?>">پاک‌کردن</a><?php endif; ?>
    </form>
    <p class="muted">نمایش <?=number_format(count($rows))?> مورد از <?=number_format($totalRows)?> نتیجه. آمار بالا بر اساس کل نتایج مطابق جست‌وجو محاسبه شده است.</p>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><?php if ($totalRows > 10): ?><th>ردیف</th><?php endif; ?><th>دانش‌آموز</th><th>موبایل</th><th>وضعیت</th><th>نمره نهایی (بهترین تلاش تکمیل‌شده)</th><th>درصد</th><th>مدت پاسخ‌گویی</th><th>ثبت</th><th>داوری</th></tr></thead>
            <tbody>
                <?php if (!$rows): ?><tr><td colspan="<?=$totalRows > 10 ? 9 : 8?>" class="muted text-center">نتیجه‌ای مطابق جست‌وجو پیدا نشد.</td></tr><?php endif; ?>
                <?php foreach ($rows as $rowIndex => $row): ?>
                    <tr>
                        <?php if ($totalRows > 10): ?><td><?=number_format($offset + $rowIndex + 1)?></td><?php endif; ?>
                        <td><?=e($row['full_name'])?></td>
                        <td><?=e($row['mobile'])?></td>
                        <td><?=e($row['status'])?></td>
                        <td><?=format_score($row['score'])?> / <?=format_score($exam['total_score'])?></td>
                        <td><?=format_score($row['percentage'])?>%</td>
                        <td><?=e(format_attempt_duration($row['started_at'] ?? null, $row['submitted_at'] ?? null))?></td>
                        <td><?=e($row['submitted_at'])?></td>
                        <td><a class="btn btn-sm btn-primary" href="<?=e(url('teacher/grade.php?attempt_id=' . $row['id']))?>">داوری تشریحی</a></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if ($totalPages > 1): ?>
        <nav class="pagination" aria-label="صفحه‌بندی نتایج آزمون">
            <span class="muted">صفحه <?=number_format($page)?> از <?=number_format($totalPages)?></span>
            <div class="pagination-links">
                <?php if ($page > 1): ?><a class="btn btn-light btn-sm" href="<?=e(url($paginationBase . '&page=' . ($page - 1)))?>">قبلی</a><?php endif; ?>
                <?php for ($pg = max(1, $page - 2); $pg <= min($totalPages, $page + 2); $pg++): ?><a class="btn btn-sm <?=$pg === $page ? 'btn-primary' : 'btn-light'?>" href="<?=e(url($paginationBase . '&page=' . $pg))?>"><?=number_format($pg)?></a><?php endfor; ?>
                <?php if ($page < $totalPages): ?><a class="btn btn-light btn-sm" href="<?=e(url($paginationBase . '&page=' . ($page + 1)))?>">بعدی</a><?php endif; ?>
            </div>
        </nav>
    <?php endif; ?>
</div>
<a class="btn btn-light" href="<?=e(url('teacher/index.php'))?>">بازگشت</a>
</div></div>
<?php require __DIR__ . '/../partials/footer.php'; ?>
