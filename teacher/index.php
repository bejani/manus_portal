<?php
require_once __DIR__ . '/../lib/bootstrap.php';
require_role('teacher', 'admin');

$uid = (int) current_user()['id'];
$isAdmin = current_user()['role'] === 'admin';
$scopeSql = $isAdmin ? '' : ' WHERE e.created_by=?';
$scopeParams = $isAdmin ? [] : [$uid];

$summaryStmt = db()->prepare(
    "SELECT COUNT(*) exam_count,
            COALESCE(SUM(CASE WHEN e.status='published' THEN 1 ELSE 0 END),0) published_count,
            COALESCE(SUM(CASE WHEN e.status='draft' THEN 1 ELSE 0 END),0) draft_count,
            COALESCE(SUM(CASE WHEN e.status='closed' THEN 1 ELSE 0 END),0) closed_count
     FROM exams e$scopeSql"
);
$summaryStmt->execute($scopeParams);
$examSummary = $summaryStmt->fetch();
$examCount = (int) ($examSummary['exam_count'] ?? 0);
$publishedCount = (int) ($examSummary['published_count'] ?? 0);
$examStatusCounts = [
    'draft' => (int) ($examSummary['draft_count'] ?? 0),
    'published' => $publishedCount,
    'closed' => (int) ($examSummary['closed_count'] ?? 0),
];

$questionCountStmt = db()->prepare('SELECT COUNT(q.id) FROM questions q JOIN exams e ON e.id=q.exam_id' . $scopeSql);
$questionCountStmt->execute($scopeParams);
$questionCount = (int) $questionCountStmt->fetchColumn();
$attemptCountStmt = db()->prepare('SELECT COUNT(a.id) FROM attempts a JOIN exams e ON e.id=a.exam_id' . $scopeSql);
$attemptCountStmt->execute($scopeParams);
$attemptCount = (int) $attemptCountStmt->fetchColumn();
$teacherDashboardChartStmt = db()->prepare(
    "SELECT e.id,e.title,s.title subject_title,
            COALESCE(SUM(CASE WHEN a.revoked_at IS NULL AND a.status IN ('submitted','reviewed') THEN 1 ELSE 0 END),0) submitted_count,
            COALESCE(SUM(CASE WHEN a.id IS NOT NULL AND a.revoked_at IS NULL AND a.status='in_progress' THEN 1 ELSE 0 END),0) in_progress_count
     FROM exams e
     JOIN subjects s ON s.id=e.subject_id
     LEFT JOIN attempts a ON a.exam_id=e.id$scopeSql
     GROUP BY e.id,e.title,s.title
     ORDER BY e.id DESC
     LIMIT 8"
);
$teacherDashboardChartStmt->execute($scopeParams);
$teacherDashboardChartRows = $teacherDashboardChartStmt->fetchAll();
$teacherDashboardChartData = [
    'status' => [
        'labels' => ['پیش‌نویس', 'منتشرشده', 'بسته'],
        'values' => [$examStatusCounts['draft'], $examStatusCounts['published'], $examStatusCounts['closed']],
    ],
    'activity' => [
        'labels' => array_map(static fn($row) => (string) $row['title'] . ' · ' . (string) $row['subject_title'], $teacherDashboardChartRows),
        'submitted' => array_map(static fn($row) => (int) $row['submitted_count'], $teacherDashboardChartRows),
        'inProgress' => array_map(static fn($row) => (int) $row['in_progress_count'], $teacherDashboardChartRows),
    ],
];
$teacherDashboardChartDataJson = json_encode(
    $teacherDashboardChartData,
    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
) ?: '{}';

$pageSize = 12;
$requestedPage = max(1, get_int('page'));
$totalPages = max(1, (int) ceil($examCount / $pageSize));
$page = min($requestedPage, $totalPages);
$offset = ($page - 1) * $pageSize;
$examStmt = db()->prepare(
    'SELECT e.*,s.title subject_title,c.title class_title,
            (SELECT COUNT(*) FROM questions q WHERE q.exam_id=e.id) question_count,
            (SELECT COUNT(*) FROM attempts a WHERE a.exam_id=e.id) attempt_count
     FROM exams e
     JOIN subjects s ON s.id=e.subject_id
     JOIN classes c ON c.id=e.class_id' . $scopeSql .
    ' ORDER BY e.id DESC LIMIT ' . (int) $pageSize . ' OFFSET ' . (int) $offset
);
$examStmt->execute($scopeParams);
$exams = $examStmt->fetchAll();

$teacherCoursesStmt = db()->prepare('SELECT DISTINCT s.title subject_title,c.title class_title,c.grade_level,c.section_name FROM class_subjects cs JOIN subjects s ON s.id=cs.subject_id JOIN classes c ON c.id=cs.class_id WHERE cs.teacher_id=? AND s.is_active=1 ORDER BY s.title,c.title');
$teacherCoursesStmt->execute([$uid]);
$teacherCourses = $teacherCoursesStmt->fetchAll();
$title = $isAdmin ? 'پنل معلم' : 'داشبورد همکار';
$brandText = $isAdmin ? null : 'داشبورد همکار';
require __DIR__ . '/../partials/header.php';
?>
<div class="teacher-hero">
    <div><span class="eyebrow">مرکز مدیریت آموزشی</span><h1>سلام، <?=e(current_user()['full_name'])?></h1><p>آزمون‌ها، پرسش‌ها و نتایج کلاس‌ها را حرفه‌ای مدیریت کنید.</p></div>
    <div class="hero-mark">آموزش</div>
</div>
<section class="teacher-subject-panel" aria-labelledby="teacher-subjects-title">
    <div class="teacher-subject-heading"><div><span class="eyebrow">برنامهٔ تدریس</span><h2 id="teacher-subjects-title">درس‌ها و کلاس‌های شما</h2><p>درس‌هایی که برای کلاس‌ها به شما اختصاص داده شده‌اند.</p></div><span class="teacher-subject-count"><?=number_format(count($teacherCourses))?> مورد</span></div>
    <?php if ($teacherCourses): ?>
        <div class="teacher-subject-grid">
            <?php foreach ($teacherCourses as $course): ?>
                <article class="teacher-subject-card"><span class="teacher-subject-mark" aria-hidden="true"></span><div><strong><?=e($course['subject_title'])?></strong><span class="teacher-subject-class"><?=e($course['class_title'])?><?php if (!empty($course['grade_level'])): ?> · <?=e($course['grade_level'])?><?php endif; ?><?php if (!empty($course['section_name'])): ?> · <?=e($course['section_name'])?><?php endif; ?></span></div></article>
            <?php endforeach; ?>
        </div>
    <?php else: ?><div class="teacher-subject-empty">هنوز درس فعالی به حساب شما اختصاص داده نشده است.</div><?php endif; ?>
</section>
<div class="teacher-overview-label"><strong>آمار کلی</strong><span>خلاصهٔ فعالیت‌های شما</span></div>
<div class="role-stat-grid teacher-dashboard-stats">
    <div class="role-stat-card teacher-stat-main teacher-stat-exams"><span class="teacher-stat-icon" aria-hidden="true"></span><span class="teacher-stat-label">کل آزمون‌ها</span><strong><?=number_format($examCount)?></strong><small>آزمون‌های شما</small></div>
    <div class="role-stat-card teacher-stat-published"><span class="teacher-stat-icon" aria-hidden="true"></span><span class="teacher-stat-label">منتشرشده</span><strong><?=number_format($publishedCount)?></strong><small>در دسترس دانش‌آموزان</small></div>
    <div class="role-stat-card teacher-stat-questions"><span class="teacher-stat-icon" aria-hidden="true"></span><span class="teacher-stat-label">پرسش‌ها</span><strong><?=number_format($questionCount)?></strong><small>مجموع پرسش‌ها</small></div>
    <div class="role-stat-card teacher-stat-attempts"><span class="teacher-stat-icon" aria-hidden="true"></span><span class="teacher-stat-label">پاسخ‌ها</span><strong><?=number_format($attemptCount)?></strong><small>تلاش‌های ثبت‌شده</small></div>
</div>
<section class="teacher-attention-entry" aria-label="مرکز نیازمند اقدام">
    <div><span class="eyebrow">پیگیری کارهای مهم</span><strong>پاسخ‌های منتظر بررسی و آزمون‌های نزدیک به شروع را یک‌جا ببینید.</strong></div>
    <a class="btn btn-primary" href="<?=e(url('attention.php'))?>">بازکردن مرکز نیازمند اقدام</a>
</section>
<div class="teacher-dashboard-workspace">
    <aside class="teacher-dashboard-sidebar" aria-label="منوی داشبورد همکار">
        <section class="bank-navigation-panel teacher-dashboard-navigation-panel" aria-label="بخش‌های داشبورد">
            <div class="bank-navigation-heading"><div><span class="eyebrow">دسترسی سریع</span><h2>بخش‌های داشبورد</h2></div><p>برای نمایش یک بخش، آن را انتخاب کنید.</p></div>
            <nav class="bank-section-nav" aria-label="بخش‌های داشبورد">
                <a href="#teacher-dashboard-charts" class="bank-section-link" data-teacher-dashboard-link="teacher-dashboard-charts"><span class="bank-section-link-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M4 19V5m0 14h16M7 15l4-4 3 2 5-7" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></span><span class="bank-section-link-copy"><strong>نمودارهای عملکرد</strong><small>آمار آزمون‌ها و تلاش‌های اخیر</small></span><span class="bank-section-link-state" aria-hidden="true">←</span></a>
                <a href="#teacher-dashboard-actions" class="bank-section-link" data-teacher-dashboard-link="teacher-dashboard-actions"><span class="bank-section-link-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M4 5h16v14H4zM8 9h8M8 13h5M8 17h3" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></span><span class="bank-section-link-copy"><strong>دسترسی‌های سریع</strong><small>آزمون، بانک سؤال، دانش‌آموز و بازخورد</small></span><span class="bank-section-link-state" aria-hidden="true">←</span></a>
                <a href="#teacher-dashboard-exams" class="bank-section-link" data-teacher-dashboard-link="teacher-dashboard-exams"><span class="bank-section-link-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M6 3h9l4 4v14H6zM14 3v5h5M9 13h7M9 17h7" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></span><span class="bank-section-link-copy"><strong>آزمون‌های اخیر</strong><small>مدیریت آزمون‌ها و مشاهدهٔ نتایج</small></span><span class="bank-section-link-state" aria-hidden="true">←</span></a>
            </nav>
        </section>
    </aside>
    <div class="teacher-dashboard-content">
        <section id="teacher-dashboard-charts" data-teacher-dashboard-panel>
            <?php require __DIR__ . '/../partials/teacher_dashboard_charts.php'; ?>
        </section>
        <section id="teacher-dashboard-actions" data-teacher-dashboard-panel>
            <div class="section-heading role-section-heading"><div><span class="eyebrow">کارهای پرتکرار</span><h2>دسترسی‌های سریع</h2><p class="muted">ابزارهای اصلی مدیریت کلاس و آزمون</p></div></div>
            <div class="teacher-actions">
    <a class="teacher-action-card teacher-action-exams" href="<?=e(url('teacher/exams.php'))?>"><span class="action-icon" aria-hidden="true"></span><h3>ساخت آزمون جدید</h3><p>ساخت آزمون برای کلاس‌های منتسب</p><b>شروع ساخت ←</b></a>
    <a class="teacher-action-card teacher-action-bank" href="<?=e(url('teacher/question_bank.php'))?>"><span class="action-icon" aria-hidden="true"></span><h3>بانک سؤال</h3><p>ذخیره و استفادهٔ مجدد از پرسش‌ها</p><b>مشاهده بانک ←</b></a>
    <a class="teacher-action-card teacher-action-students purple" href="<?=e(url('teacher/students.php'))?>"><span class="action-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="9" cy="8" r="3.5"/><path d="M2.5 20v-1.5A5.5 5.5 0 0 1 8 13h2a5.5 5.5 0 0 1 5.5 5.5V20"/><path d="M17.5 8.5v6M14.5 11.5h6"/></svg></span><h3>مدیریت دانش‌آموزان</h3><p>تعریف حساب دانش‌آموز و افزودن به کلاس‌های منتسب</p><b>مدیریت کلاس ←</b></a>
    <a class="teacher-action-card teacher-action-feedback" href="<?=e(url('teacher/feedback.php'))?>"><span class="action-icon" aria-hidden="true"></span><h3>بازخورد دانش‌آموزان</h3><p>ثبت برنامهٔ تمرینی و نکات آموزشی</p><b>ثبت بازخورد ←</b></a>
            </div>
        </section>
        <section id="teacher-dashboard-exams" data-teacher-dashboard-panel>
<div class="section-heading role-section-heading">
    <div><span class="eyebrow">مدیریت آزمون‌ها</span><h2>آزمون‌های اخیر</h2><span class="muted"><?=number_format($examCount)?> آزمون — صفحهٔ <?=number_format($page)?> از <?=number_format($totalPages)?></span></div>
    <a class="btn btn-light btn-sm" href="<?=e(url('teacher/exams.php'))?>">آزمون جدید</a>
</div>
<div class="teacher-exam-grid">
    <?php if (!$exams): ?>
        <div class="empty-card"><h3>هنوز آزمونی ساخته نشده است</h3><p class="muted">اولین آزمون خود را ایجاد کنید.</p><a class="btn btn-primary" href="<?=e(url('teacher/exams.php'))?>">ساخت آزمون</a></div>
    <?php else: foreach ($exams as $exam): ?>
        <article class="teacher-exam-card">
            <div class="exam-card-top"><span class="exam-chip"><?=e($exam['subject_title'])?></span><span class="badge <?=$exam['status'] === 'published' ? 'success' : 'warning'?>"><?=e($exam['status'])?></span></div>
            <h3><?=e($exam['title'])?></h3><p class="muted"><?=e($exam['class_title'])?></p>
            <div class="exam-meta"><span><?=e((string) $exam['question_count'])?> پرسش</span><span><?=e((string) $exam['attempt_count'])?> پاسخ</span></div>
            <div class="actions"><a class="btn btn-sm btn-primary" href="<?=e(url('teacher/exams.php?id=' . $exam['id']))?>">مدیریت</a><a class="btn btn-sm btn-light" href="<?=e(url('teacher/results.php?exam_id=' . $exam['id']))?>">نتایج</a><?php if ($exam['status'] === 'draft'): ?><form method="post" action="<?=e(url('teacher/exams.php'))?>" style="display:inline" data-confirm="آزمون پیش‌نویس حذف شود؟ این عملیات قابل بازگشت نیست." data-confirm-title="حذف آزمون پیش‌نویس" data-confirm-tone="danger" data-confirm-accept="بله، حذف شود"><?=csrf_field()?><input type="hidden" name="action" value="delete_exam"><input type="hidden" name="exam_id" value="<?=$exam['id']?>"><button class="btn btn-sm btn-danger" type="submit">حذف آزمون</button></form><?php endif; ?></div>
        </article>
    <?php endforeach; endif; ?>
</div>
<?php if ($totalPages > 1): ?>
    <nav class="pagination" aria-label="صفحه‌بندی آزمون‌های معلم">
        <span class="muted">نمایش <?=number_format(count($exams))?> آزمون از <?=number_format($examCount)?></span>
        <div class="pagination-links">
            <?php if ($page > 1): ?><a class="btn btn-light btn-sm" href="<?=e(url('teacher/index.php?page=' . ($page - 1)))?>">قبلی</a><?php endif; ?>
            <?php for ($pg = max(1, $page - 2); $pg <= min($totalPages, $page + 2); $pg++): ?><a class="btn btn-sm <?=$pg === $page ? 'btn-primary' : 'btn-light'?>" href="<?=e(url('teacher/index.php?page=' . $pg))?>"><?=number_format($pg)?></a><?php endfor; ?>
            <?php if ($page < $totalPages): ?><a class="btn btn-light btn-sm" href="<?=e(url('teacher/index.php?page=' . ($page + 1)))?>">بعدی</a><?php endif; ?>
        </div>
    </nav>
<?php endif; ?>
        </section>
    </div>
</div>
<?php require __DIR__ . '/../partials/footer.php'; ?>
