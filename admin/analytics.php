<?php
require_once __DIR__ . '/../lib/bootstrap.php';
require_once __DIR__ . '/../lib/attempt_policy.php';
require_role('admin');

$classId = get_int('class_id');
$subjectId = get_int('subject_id');
$examId = get_int('exam_id');
$parseReportDate = static function ($value): ?string {
    if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value)) return null;
    $parts = explode('-', $value);
    return checkdate((int)$parts[1], (int)$parts[2], (int)$parts[0]) ? $value : null;
};
$rawDateFrom = $_GET['date_from'] ?? '';
$rawDateTo = $_GET['date_to'] ?? '';
$dateFrom = $parseReportDate($rawDateFrom);
$dateTo = $parseReportDate($rawDateTo);
$dateFilterNotice = (($rawDateFrom !== '' && $dateFrom === null) || ($rawDateTo !== '' && $dateTo === null)) ? 'یکی از تاریخ‌ها معتبر نبود و نادیده گرفته شد.' : '';
if ($dateFrom !== null && $dateTo !== null && $dateFrom > $dateTo) {
    [$dateFrom, $dateTo] = [$dateTo, $dateFrom];
    $dateFilterNotice = 'تاریخ آغاز پس از تاریخ پایان بود؛ برای گزارش جابه‌جا شد.';
}
$resultDateExpression = 'COALESCE(a.submitted_at,a.started_at)';
$examSortInput = $_GET['exam_sort'] ?? 'newest';
$examSort = is_string($examSortInput) ? $examSortInput : 'newest';
$sortOptions = [
    'newest' => 'e.id DESC',
    'title' => 'e.title ASC',
    'average_desc' => 'average_percentage DESC,e.title ASC',
    'average_asc' => 'average_percentage ASC,e.title ASC',
    'attempts_desc' => 'result_rows DESC,e.title ASC',
];
if (!isset($sortOptions[$examSort])) $examSort = 'newest';
$examOrderBy = $sortOptions[$examSort];

$classes = db()->query('SELECT id,title FROM classes ORDER BY title')->fetchAll();
$subjects = db()->query('SELECT id,title FROM subjects ORDER BY title')->fetchAll();
$exams = db()->query('SELECT e.id,e.title,e.class_id,e.subject_id,c.title class_title,s.title subject_title FROM exams e LEFT JOIN classes c ON c.id=e.class_id LEFT JOIN subjects s ON s.id=e.subject_id ORDER BY e.id DESC')->fetchAll();

$where = [best_completed_attempt_condition('a')];
$params = [];
if ($classId > 0) { $where[] = 'e.class_id=?'; $params[] = $classId; }
if ($subjectId > 0) { $where[] = 'e.subject_id=?'; $params[] = $subjectId; }
if ($examId > 0) { $where[] = 'a.exam_id=?'; $params[] = $examId; }
if ($dateFrom !== null) { $where[] = "$resultDateExpression >= ?"; $params[] = $dateFrom . ' 00:00:00'; }
if ($dateTo !== null) { $where[] = "$resultDateExpression < DATE_ADD(?, INTERVAL 1 DAY)"; $params[] = $dateTo . ' 00:00:00'; }
$whereSql = implode(' AND ', $where);

$summaryStmt = db()->prepare("SELECT COUNT(*) result_rows,COUNT(DISTINCT a.student_id) students,COALESCE(AVG(a.percentage),0) average_percentage,COALESCE(MAX(a.percentage),0) best_percentage FROM attempts a JOIN exams e ON e.id=a.exam_id WHERE $whereSql");
$summaryStmt->execute($params);
$summary = $summaryStmt->fetch() ?: ['result_rows'=>0,'students'=>0,'average_percentage'=>0,'best_percentage'=>0];

$trendStmt = db()->prepare("SELECT DATE_FORMAT($resultDateExpression,'%Y-%m') month_key,COUNT(*) result_rows,COALESCE(AVG(a.percentage),0) average_percentage FROM attempts a JOIN exams e ON e.id=a.exam_id WHERE $whereSql GROUP BY month_key ORDER BY month_key");
$trendStmt->execute($params);
$trendRows = $trendStmt->fetchAll();

$classStmt = db()->prepare("SELECT c.id,c.title,COUNT(a.id) result_rows,COUNT(DISTINCT a.student_id) students,COALESCE(AVG(a.percentage),0) average_percentage,COALESCE(MAX(a.percentage),0) best_percentage FROM classes c JOIN exams e ON e.class_id=c.id JOIN attempts a ON a.exam_id=e.id WHERE $whereSql GROUP BY c.id,c.title ORDER BY average_percentage DESC,c.title");
$classStmt->execute($params);
$classRows = $classStmt->fetchAll();

$examWhere = ['1=1'];
$examParams = [];
if ($classId > 0) { $examWhere[] = 'e.class_id=?'; $examParams[] = $classId; }
if ($subjectId > 0) { $examWhere[] = 'e.subject_id=?'; $examParams[] = $subjectId; }
if ($examId > 0) { $examWhere[] = 'e.id=?'; $examParams[] = $examId; }
$bestCondition = best_completed_attempt_condition('a');
$attemptJoin = [$bestCondition];
$attemptJoinParams = [];
if ($dateFrom !== null) { $attemptJoin[] = "$resultDateExpression >= ?"; $attemptJoinParams[] = $dateFrom . ' 00:00:00'; }
if ($dateTo !== null) { $attemptJoin[] = "$resultDateExpression < DATE_ADD(?, INTERVAL 1 DAY)"; $attemptJoinParams[] = $dateTo . ' 00:00:00'; }
$examStmt = db()->prepare("SELECT e.id,e.title,c.title class_title,s.title subject_title,COUNT(a.id) result_rows,COALESCE(AVG(a.percentage),0) average_percentage,COALESCE(MAX(a.percentage),0) best_percentage FROM exams e LEFT JOIN classes c ON c.id=e.class_id LEFT JOIN subjects s ON s.id=e.subject_id LEFT JOIN attempts a ON a.exam_id=e.id AND " . implode(' AND ', $attemptJoin) . " WHERE " . implode(' AND ', $examWhere) . " GROUP BY e.id,e.title,c.title,s.title ORDER BY $examOrderBy LIMIT 30");
$examStmt->execute(array_merge($attemptJoinParams, $examParams));
$examRows = $examStmt->fetchAll();
$chartTrendRows = array_slice($trendRows, -12);
$scoreBandStmt = db()->prepare("SELECT COALESCE(SUM(CASE WHEN a.percentage >= 90 THEN 1 ELSE 0 END),0) band_90,COALESCE(SUM(CASE WHEN a.percentage >= 70 AND a.percentage < 90 THEN 1 ELSE 0 END),0) band_70,COALESCE(SUM(CASE WHEN a.percentage >= 50 AND a.percentage < 70 THEN 1 ELSE 0 END),0) band_50,COALESCE(SUM(CASE WHEN a.percentage < 50 THEN 1 ELSE 0 END),0) band_low FROM attempts a JOIN exams e ON e.id=a.exam_id WHERE $whereSql AND a.percentage IS NOT NULL");
$scoreBandStmt->execute($params);
$scoreBandRow = $scoreBandStmt->fetch() ?: [];
$scoreBandLegend = [
    ['label' => '۹۰ تا ۱۰۰٪', 'color' => '#6557d9', 'count' => (int) ($scoreBandRow['band_90'] ?? 0)],
    ['label' => '۷۰ تا ۸۹٪', 'color' => '#27b69e', 'count' => (int) ($scoreBandRow['band_70'] ?? 0)],
    ['label' => '۵۰ تا ۶۹٪', 'color' => '#4f8fe8', 'count' => (int) ($scoreBandRow['band_50'] ?? 0)],
    ['label' => 'کمتر از ۵۰٪', 'color' => '#f1a24d', 'count' => (int) ($scoreBandRow['band_low'] ?? 0)],
];
$chartClassRows = array_slice($classRows, 0, 8);
$chartExamRows = array_slice(array_values(array_filter($examRows, static fn(array $row): bool => (int) ($row['result_rows'] ?? 0) > 0)), 0, 8);
$analyticsChartData = [
    'trend' => [
        'labels' => array_map(static fn(array $row): string => (string) $row['month_key'], $chartTrendRows),
        'averages' => array_map(static fn(array $row): float => (float) $row['average_percentage'], $chartTrendRows),
        'counts' => array_map(static fn(array $row): int => (int) $row['result_rows'], $chartTrendRows),
    ],
    'scoreBands' => [
        'labels' => array_column($scoreBandLegend, 'label'),
        'counts' => array_column($scoreBandLegend, 'count'),
    ],
    'classes' => [
        'labels' => array_map(static fn(array $row): string => (string) $row['title'], $chartClassRows),
        'averages' => array_map(static fn(array $row): float => (float) $row['average_percentage'], $chartClassRows),
        'counts' => array_map(static fn(array $row): int => (int) $row['result_rows'], $chartClassRows),
        'students' => array_map(static fn(array $row): int => (int) $row['students'], $chartClassRows),
    ],
    'exams' => [
        'labels' => array_map(static fn(array $row): string => (string) $row['title'], $chartExamRows),
        'averages' => array_map(static fn(array $row): float => (float) $row['average_percentage'], $chartExamRows),
        'counts' => array_map(static fn(array $row): int => (int) $row['result_rows'], $chartExamRows),
    ],
];
$analyticsChartDataJson = json_encode($analyticsChartData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
$scoreBandTotal = array_sum(array_column($scoreBandLegend, 'count'));
$exportQuery = http_build_query(['class_id'=>$classId,'subject_id'=>$subjectId,'exam_id'=>$examId,'exam_sort'=>$examSort,'date_from'=>$dateFrom ?? '', 'date_to'=>$dateTo ?? '']);
$title = 'گزارش جامع مدیریتی';
require __DIR__ . '/../partials/header.php';
?>
<div class="card class-toolbar"><div><span class="eyebrow">تحلیل مدیریتی</span><h1>گزارش جامع سامانه</h1><p class="muted">مقایسهٔ نتایج نهایی، عملکرد کلاس‌ها و آزمون‌ها و روند ماهانه.</p></div><div class="actions"><a class="btn btn-success" href="<?= e(url('admin/analytics_export.php?' . $exportQuery)) ?>">خروجی Excel</a><button class="btn btn-primary" onclick="window.print()">چاپ گزارش</button><a class="btn btn-light" href="<?= e(url('admin/index.php')) ?>">بازگشت به داشبورد</a></div></div>
<div class="report-workspace"><aside class="report-sidebar"><section class="report-sidebar-card"><span class="eyebrow">دسترسی سریع</span><h2>بخش‌های گزارش</h2><nav class="report-side-nav" aria-label="بخش‌های گزارش"><a href="#report-filters"><span class="report-nav-index">01</span><span class="report-nav-copy"><strong>فیلتر گزارش</strong><small>انتخاب کلاس، درس و بازه</small></span></a><a href="#report-summary"><span class="report-nav-index">02</span><span class="report-nav-copy"><strong>خلاصه عملکرد</strong><small>شاخص‌های اصلی</small></span></a><a href="#report-charts"><span class="report-nav-index">03</span><span class="report-nav-copy"><strong>نمودارها</strong><small>روند و مقایسه تصویری</small></span></a><a href="#report-trend"><span class="report-nav-index">04</span><span class="report-nav-copy"><strong>روند ماهانه</strong><small>جدول نتایج در زمان</small></span></a><a href="#report-classes"><span class="report-nav-index">05</span><span class="report-nav-copy"><strong>عملکرد کلاس‌ها</strong><small>مقایسهٔ میانگین‌ها</small></span></a><a href="#report-exams"><span class="report-nav-index">06</span><span class="report-nav-copy"><strong>عملکرد آزمون‌ها</strong><small>جزئیات و گزارش هر آزمون</small></span></a></nav></section></aside><div class="report-workspace-content">
<div id="report-filters" data-report-panel class="card analytics-filter-panel report-anchor"><div class="section-heading"><div><span class="eyebrow">محدودهٔ گزارش</span><h2>فیلتر و مرتب‌سازی</h2></div><a class="btn btn-light btn-sm" href="<?= e(url('admin/analytics.php')) ?>">پاک‌کردن فیلترها</a></div>
<form method="get" class="analytics-filters">
    <input type="hidden" name="report_section" value="report-filters">
    <div class="form-group"><label for="analytics-class">کلاس</label><select id="analytics-class" name="class_id"><option value="0">همهٔ کلاس‌ها</option><?php foreach ($classes as $class): ?><option value="<?= (int)$class['id'] ?>" <?= $classId === (int)$class['id'] ? 'selected' : '' ?>><?= e($class['title']) ?></option><?php endforeach; ?></select></div>
    <div class="form-group"><label for="analytics-subject">درس</label><select id="analytics-subject" name="subject_id"><option value="0">همهٔ درس‌ها</option><?php foreach ($subjects as $subject): ?><option value="<?= (int)$subject['id'] ?>" <?= $subjectId === (int)$subject['id'] ? 'selected' : '' ?>><?= e($subject['title']) ?></option><?php endforeach; ?></select></div>
    <div class="form-group"><label for="analytics-exam">آزمون</label><select id="analytics-exam" name="exam_id"><option value="0">همهٔ آزمون‌ها</option><?php foreach ($exams as $exam): ?><option value="<?= (int)$exam['id'] ?>" data-class-id="<?= (int)($exam['class_id'] ?? 0) ?>" data-subject-id="<?= (int)($exam['subject_id'] ?? 0) ?>" <?= $examId === (int)$exam['id'] ? 'selected' : '' ?>><?= e($exam['title'] . ' — ' . ($exam['class_title'] ?? 'بدون کلاس') . ' / ' . ($exam['subject_title'] ?? 'بدون درس')) ?></option><?php endforeach; ?></select></div>
    <div class="form-group"><label for="analytics-sort">ترتیب آزمون‌ها</label><select id="analytics-sort" name="exam_sort"><option value="newest" <?= $examSort === 'newest' ? 'selected' : '' ?>>جدیدترین</option><option value="title" <?= $examSort === 'title' ? 'selected' : '' ?>>نام آزمون</option><option value="average_desc" <?= $examSort === 'average_desc' ? 'selected' : '' ?>>میانگین عملکرد: بیشترین</option><option value="average_asc" <?= $examSort === 'average_asc' ? 'selected' : '' ?>>میانگین عملکرد: کمترین</option><option value="attempts_desc" <?= $examSort === 'attempts_desc' ? 'selected' : '' ?>>بیشترین نتایج نهایی</option></select></div>
    <div class="form-group"><label for="analytics-date-from">از تاریخ</label><input type="date" id="analytics-date-from" name="date_from" value="<?= e($dateFrom ?? '') ?>"></div>
    <div class="form-group"><label for="analytics-date-to">تا تاریخ</label><input type="date" id="analytics-date-to" name="date_to" value="<?= e($dateTo ?? '') ?>"></div>
    <div class="analytics-filter-actions"><button class="btn btn-primary" type="submit">اعمال فیلتر</button></div>
</form>
<p class="muted">بازهٔ تاریخ بر اساس ثبت بهترین کارنامهٔ نهایی انتخاب‌شده اعمال می‌شود؛ اگر تاریخ ارسال موجود نباشد، تاریخ شروع تلاش به‌کار می‌رود. خالی‌گذاشتن تاریخ یعنی همهٔ سوابق.</p>
<?php if ($dateFilterNotice !== ''): ?><div class="alert warning" role="alert"><?= e($dateFilterNotice) ?></div><?php endif; ?></div>
<div id="report-summary" data-report-panel class="grid grid-4 analytics-summary report-anchor"><div class="card stat"><span>نتایج نهایی</span><strong><?= number_format((int)$summary['result_rows']) ?></strong></div><div class="card stat"><span>دانش‌آموزان</span><strong><?= number_format((int)$summary['students']) ?></strong></div><div class="card stat"><span>میانگین درصد</span><strong><?= format_score($summary['average_percentage']) ?>%</strong></div><div class="card stat"><span>بیشترین درصد</span><strong><?= format_score($summary['best_percentage']) ?>%</strong></div></div>
<section id="report-charts" data-report-panel class="analytics-chart-section report-anchor" aria-labelledby="analytics-charts-title">
    <div class="section-heading analytics-chart-section-heading"><div><span class="eyebrow">نمایش تصویری گزارش</span><h2 id="analytics-charts-title">نمودارهای عملکرد</h2><p class="muted">همهٔ نمودارها با فیلترهای همین گزارش به‌روزرسانی می‌شوند.</p></div></div>
    <div class="analytics-chart-grid">
        <article class="card analytics-chart-card" aria-labelledby="analytics-trend-title"><div class="analytics-chart-heading"><div><h3 id="analytics-trend-title">روند ماهانهٔ میانگین درصد</h3><p>۱۲ ماه آخرِ منطبق با فیلترها؛ راهنما تعداد نتایج هر ماه را هم نشان می‌دهد.</p></div><span class="analytics-chart-chip">از ۱۰۰٪</span></div><?php if ($chartTrendRows): ?><div class="analytics-chart-canvas analytics-chart-trend"><canvas id="analytics-month-trend" role="img" aria-label="روند ماهانهٔ میانگین درصد نتایج نهایی"></canvas></div><?php else: ?><div class="analytics-chart-empty">برای این فیلتر، نتیجهٔ نهایی‌ای در بازهٔ زمانی وجود ندارد.</div><?php endif; ?></article>
        <article class="card analytics-chart-card" aria-labelledby="analytics-score-bands-title"><div class="analytics-chart-heading"><div><h3 id="analytics-score-bands-title">توزیع درصد نمره‌ها</h3><p>فقط نتایج دارای درصد ثبت‌شده در محاسبه آمده‌اند.</p></div></div><?php if ($scoreBandTotal > 0): ?><div class="analytics-chart-canvas analytics-chart-donut"><canvas id="analytics-score-bands" role="img" aria-label="توزیع نتیجه‌های نهایی در چهار بازهٔ درصدی"></canvas></div><?php else: ?><div class="analytics-chart-empty">در این فیلتر نتیجهٔ نهاییِ دارای درصد برای نمایش وجود ندارد.</div><?php endif; ?><ul class="analytics-chart-legend"><?php foreach ($scoreBandLegend as $item): ?><li><span class="analytics-chart-legend-label"><i style="--legend-color:<?= e($item['color']) ?>"></i><?= e($item['label']) ?></span><strong><?= number_format($item['count']) ?></strong></li><?php endforeach; ?></ul></article>
        <article class="card analytics-chart-card" aria-labelledby="analytics-class-chart-title"><div class="analytics-chart-heading"><div><h3 id="analytics-class-chart-title">مقایسهٔ میانگین کلاس‌ها</h3><p>هشت کلاس نخست بر اساس میانگین درصد؛ جزئیات در راهنما.</p></div></div><?php if ($chartClassRows): ?><div class="analytics-chart-canvas analytics-chart-bars"><canvas id="analytics-class-comparison" role="img" aria-label="مقایسهٔ میانگین درصد نهایی کلاس‌ها"></canvas></div><?php else: ?><div class="analytics-chart-empty">کلاسی با نتیجهٔ نهایی در این فیلتر پیدا نشد.</div><?php endif; ?></article>
        <article class="card analytics-chart-card" aria-labelledby="analytics-exam-chart-title"><div class="analytics-chart-heading"><div><h3 id="analytics-exam-chart-title">مقایسهٔ میانگین آزمون‌ها</h3><p>تا هشت آزمون دارای نتیجه، بر پایهٔ ترتیب انتخاب‌شده در فیلترها.</p></div></div><?php if ($chartExamRows): ?><div class="analytics-chart-canvas analytics-chart-bars"><canvas id="analytics-exam-comparison" role="img" aria-label="مقایسهٔ میانگین درصد نهایی آزمون‌ها"></canvas></div><?php else: ?><div class="analytics-chart-empty">آزمونی با نتیجهٔ نهایی در این فیلتر وجود ندارد.</div><?php endif; ?></article>
    </div>
</section>
<script type="application/json" id="analytics-chart-data"><?= $analyticsChartDataJson ?></script>
<script src="<?= e(url('assets/vendor/chartjs/chart.umd.js').'?v=4.4.7') ?>"></script>
<script src="<?= e(url('assets/admin-analytics-charts.js').'?v='.(string)filemtime(__DIR__.'/../assets/admin-analytics-charts.js')) ?>" defer></script>
<section id="report-trend" data-report-panel class="card report-anchor"><div class="section-heading"><div><span class="eyebrow">روند زمانی</span><h2>روند ماهانهٔ نتایج نهایی</h2><p class="muted">میانگین فقط از کارنامه‌های نهایی منتخب همان ماه محاسبه شده است.</p></div></div><div class="table-wrap"><table class="table"><thead><tr><th>ماه</th><th>تعداد نتایج نهایی</th><th>میانگین درصد</th></tr></thead><tbody><?php if (!$trendRows): ?><tr><td colspan="3" class="muted text-center">داده‌ای برای این فیلتر وجود ندارد.</td></tr><?php else: foreach ($trendRows as $row): ?><tr><td><?= e($row['month_key']) ?></td><td><?= number_format((int)$row['result_rows']) ?></td><td><?= format_score($row['average_percentage']) ?>%</td></tr><?php endforeach; endif; ?></tbody></table></div></section>
<section id="report-classes" data-report-panel class="card report-anchor"><div class="section-heading"><div><span class="eyebrow">مقایسهٔ کلاس‌ها</span><h2>عملکرد کلاس‌ها</h2></div></div><div class="table-wrap"><table class="table"><thead><tr><th>کلاس</th><th>دانش‌آموز</th><th>نتایج نهایی</th><th>میانگین درصد</th><th>بهترین درصد</th><th>وضعیت</th></tr></thead><tbody><?php if (!$classRows): ?><tr><td colspan="6" class="muted text-center">داده‌ای برای این فیلتر وجود ندارد.</td></tr><?php else: foreach ($classRows as $row): $rate = (float)$row['average_percentage']; ?><tr><td><strong><?= e($row['title']) ?></strong></td><td><?= number_format((int)$row['students']) ?></td><td><?= number_format((int)$row['result_rows']) ?></td><td><?= format_score($rate) ?>%</td><td><?= format_score($row['best_percentage']) ?>%</td><td><?= e($rate >= 80 ? 'قوی' : ($rate >= 50 ? 'نیازمند مرور' : 'نیازمند برنامهٔ تقویتی')) ?></td></tr><?php endforeach; endif; ?></tbody></table></div></section>
<section id="report-exams" data-report-panel class="card report-anchor"><div class="section-heading"><div><span class="eyebrow">مقایسهٔ آزمون‌ها</span><h2>عملکرد آزمون‌ها</h2><p class="muted">بر اساس فیلترهای بالا؛ نمایش حداکثر ۳۰ آزمون</p></div></div><div class="table-wrap"><table class="table"><thead><tr><th>آزمون</th><th>درس</th><th>کلاس</th><th>نتایج نهایی</th><th>میانگین درصد</th><th>بهترین درصد</th><th>گزارش تفصیلی</th></tr></thead><tbody><?php if (!$examRows): ?><tr><td colspan="7" class="muted text-center">آزمونی برای نمایش وجود ندارد.</td></tr><?php else: foreach ($examRows as $row): ?><tr><td><?= e($row['title']) ?></td><td><?= e($row['subject_title'] ?? '—') ?></td><td><?= e($row['class_title'] ?? '—') ?></td><td><?= number_format((int)$row['result_rows']) ?></td><td><?= format_score($row['average_percentage']) ?>%</td><td><?= format_score($row['best_percentage']) ?>%</td><td><a class="btn btn-sm btn-primary" href="<?= e(url('teacher/exam_report.php?exam_id=' . $row['id'])) ?>">مشاهده</a></td></tr><?php endforeach; endif; ?></tbody></table></div></section>
</div></div><?php require __DIR__ . '/../partials/footer.php'; ?>
