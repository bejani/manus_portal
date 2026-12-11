<?php
require_once __DIR__ . '/../lib/bootstrap.php';
require_once __DIR__ . '/../lib/attempt_policy.php';
require_once __DIR__ . '/../lib/pagination.php';
require_role('student');

$sid = (int) current_user()['id'];
$unreadFeedbackStmt = db()->prepare("SELECT COUNT(*) unread_count, COALESCE(MAX(id),0) latest_id FROM notifications WHERE user_id=? AND type='feedback' AND is_read=0");
$unreadFeedbackStmt->execute([$sid]);
$unreadFeedback = $unreadFeedbackStmt->fetch() ?: ['unread_count'=>0,'latest_id'=>0];
$examStmt = db()->prepare("SELECT e.*, s.title subject_title, c.title class_title,
    (SELECT COUNT(*) FROM attempts ax WHERE ax.exam_id=e.id AND ax.student_id=?) attempt_count,
    (SELECT ax.id FROM attempts ax WHERE ax.exam_id=e.id AND ax.student_id=? AND ax.revoked_at IS NULL ORDER BY ax.attempt_no DESC,ax.id DESC LIMIT 1) attempt_id,
    (SELECT ax.status FROM attempts ax WHERE ax.exam_id=e.id AND ax.student_id=? AND ax.revoked_at IS NULL ORDER BY ax.attempt_no DESC,ax.id DESC LIMIT 1) attempt_status,
    (SELECT ax.score FROM attempts ax WHERE ax.exam_id=e.id AND ax.student_id=? AND ax.revoked_at IS NULL ORDER BY ax.attempt_no DESC,ax.id DESC LIMIT 1) attempt_score,
    exam_teacher.full_name teacher_name
    FROM exams e
    JOIN subjects s ON s.id=e.subject_id
    JOIN classes c ON c.id=e.class_id
    JOIN class_students cs ON cs.class_id=e.class_id AND cs.student_id=?
    LEFT JOIN class_subjects exam_cs ON exam_cs.class_id=e.class_id AND exam_cs.subject_id=e.subject_id
    LEFT JOIN users exam_teacher ON exam_teacher.id=exam_cs.teacher_id
    WHERE e.archived_at IS NULL AND e.status='published'
      AND (e.starts_at IS NULL OR e.starts_at<=NOW())
      AND (e.ends_at IS NULL OR e.ends_at>=NOW())
    ORDER BY e.id DESC");
$examStmt->execute([$sid, $sid, $sid, $sid, $sid]);
$exams = $examStmt->fetchAll();
foreach ($exams as &$exam) {
    $exam['max_attempts'] = exam_attempt_limit($exam);
    $exam['attempt_count'] = (int) $exam['attempt_count'];
    $exam['attempts_remaining'] = exam_attempts_remaining($exam, $exam['attempt_count']);
    $exam['can_enter'] = $exam['attempts_remaining'] > 0 || $exam['attempt_status'] === 'in_progress';
}
unset($exam);

$resultCountStmt = db()->prepare("SELECT COUNT(*)
    FROM attempts a
    JOIN exams e ON e.id=a.exam_id
    JOIN subjects s ON s.id=e.subject_id
    WHERE a.student_id=? AND a.revoked_at IS NULL AND a.status IN ('submitted','reviewed')");
$resultCountStmt->execute([$sid]);
$totalCompletedResults = (int) $resultCountStmt->fetchColumn();
$resultPagination = pagination_state(
    max(1, get_int('results_page')),
    get_int('results_page_size') ?: 10,
    $totalCompletedResults,
    [10, 20, 50],
    10
);
$resultPage = $resultPagination['page'];
$resultPageSize = $resultPagination['page_size'];

$resultStmt = db()->prepare('SELECT a.*,e.title exam_title,s.title subject_title
    FROM attempts a
    JOIN exams e ON e.id=a.exam_id
    JOIN subjects s ON s.id=e.subject_id
    WHERE a.student_id=? AND a.revoked_at IS NULL AND a.status IN ("submitted","reviewed")
    ORDER BY a.submitted_at DESC,a.attempt_no DESC,a.id DESC
    LIMIT ' . (int) $resultPagination['page_size'] . ' OFFSET ' . (int) $resultPagination['offset']);
$resultStmt->execute([$sid]);
$results = $resultStmt->fetchAll();

// Keep the score contract and dashboard charts independent of the visible page.
$bestResultsStmt = db()->prepare("SELECT a.id,a.exam_id,a.attempt_no,a.status,a.revoked_at,a.score,a.percentage,a.submitted_at,a.started_at,e.title exam_title,s.title subject_title
    FROM attempts a
    JOIN exams e ON e.id=a.exam_id
    JOIN subjects s ON s.id=e.subject_id
    WHERE a.student_id=? AND " . best_completed_attempt_condition('a'));
$bestResultsStmt->execute([$sid]);
$bestResultsByExam = [];
foreach ($bestResultsStmt->fetchAll() as $bestResult) {
    $bestResultsByExam[(int) $bestResult['exam_id']] = $bestResult;
}

// Fetch comparison candidates only for exams represented on this page.
$attemptGroups = [];
$comparisonExamIds = array_values(array_unique(array_map(static fn(array $row): int => (int) $row['exam_id'], $results)));
if ($comparisonExamIds) {
    $placeholders = implode(',', array_fill(0, count($comparisonExamIds), '?'));
    $comparisonStmt = db()->prepare("SELECT id,exam_id,attempt_no,status,revoked_at,score,percentage
        FROM attempts
        WHERE student_id=? AND exam_id IN ($placeholders)
          AND status IN ('submitted','reviewed') AND revoked_at IS NULL");
    $comparisonStmt->execute(array_merge([$sid], $comparisonExamIds));
    foreach ($comparisonStmt->fetchAll() as $attemptRow) {
        $attemptGroups[(int) $attemptRow['exam_id']][] = $attemptRow;
    }
}

foreach ($results as &$resultRow) {
    $examAttempts = $attemptGroups[(int) $resultRow['exam_id']] ?? [];
    $bestOtherAttempt = best_completed_attempt($examAttempts, (int) $resultRow['id']);
    $resultRow['status_label'] = $resultRow['status'] === 'reviewed' ? 'بررسی‌شده و نهایی' : 'ثبت‌شده';
    if ($bestOtherAttempt === null) {
        $resultRow['comparison_state'] = 'first';
        $resultRow['comparison_text'] = 'اولین تلاش ثبت‌شده برای این آزمون';
    } else {
        $delta = (float) ($resultRow['percentage'] ?? 0) - (float) ($bestOtherAttempt['percentage'] ?? 0);
        $resultRow['comparison_other_no'] = (int) ($bestOtherAttempt['attempt_no'] ?? 1);
        $resultRow['comparison_delta'] = abs($delta);
        if ($delta > 0.009) {
            $resultRow['comparison_state'] = 'better';
            $resultRow['comparison_text'] = 'بهتر از تلاش‌های دیگر شما';
        } elseif ($delta < -0.009) {
            $resultRow['comparison_state'] = 'worse';
            $resultRow['comparison_text'] = 'پایین‌تر از بهترین تلاش دیگر شما';
        } else {
            $resultRow['comparison_state'] = 'equal';
            $resultRow['comparison_text'] = 'برابر با بهترین تلاش دیگر شما';
        }
    }
    $resultRow['is_final_score'] = (int) $resultRow['id'] === (int) ($bestResultsByExam[(int) $resultRow['exam_id']]['id'] ?? 0);
}
unset($resultRow);

$average = $bestResultsByExam
    ? array_sum(array_map(static fn($row) => (float) ($row['percentage'] ?? 0), $bestResultsByExam)) / count($bestResultsByExam)
    : 0;

$studentFinalScoreRows = array_values(array_filter(
    $bestResultsByExam,
    static fn($row) => isset($row['percentage']) && is_numeric($row['percentage'])
));
usort($studentFinalScoreRows, static function ($left, $right): int {
    $leftDate = $left['submitted_at'] ?? ($left['started_at'] ?? '');
    $rightDate = $right['submitted_at'] ?? ($right['started_at'] ?? '');
    return (strtotime((string) $leftDate) ?: 0) <=> (strtotime((string) $rightDate) ?: 0);
});
$studentTrendRows = array_slice($studentFinalScoreRows, -12);
$studentSubjectAverages = [];
foreach ($studentFinalScoreRows as $finalRow) {
    $subjectTitle = (string) ($finalRow['subject_title'] ?? 'بدون نام');
    if (!isset($studentSubjectAverages[$subjectTitle])) {
        $studentSubjectAverages[$subjectTitle] = ['total' => 0.0, 'count' => 0];
    }
    $studentSubjectAverages[$subjectTitle]['total'] += (float) $finalRow['percentage'];
    $studentSubjectAverages[$subjectTitle]['count']++;
}
$studentSubjectRows = [];
foreach ($studentSubjectAverages as $subjectTitle => $subjectStats) {
    $studentSubjectRows[] = [
        'label' => $subjectTitle,
        'average' => $subjectStats['total'] / max(1, $subjectStats['count']),
        'count' => $subjectStats['count'],
    ];
}
usort($studentSubjectRows, static fn($left, $right) => $right['average'] <=> $left['average']);
$studentSubjectRows = array_slice($studentSubjectRows, 0, 8);
$studentDashboardChartData = [
    'trend' => [
        'labels' => array_map(static fn($row) => (string) ($row['exam_title'] ?? 'آزمون'), $studentTrendRows),
        'values' => array_map(static fn($row) => (float) $row['percentage'], $studentTrendRows),
    ],
    'subjects' => [
        'labels' => array_column($studentSubjectRows, 'label'),
        'values' => array_column($studentSubjectRows, 'average'),
    ],
];
$studentDashboardChartDataJson = json_encode(
    $studentDashboardChartData,
    JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT
) ?: '{}';

$title = 'پنل دانش‌آموز';
require __DIR__ . '/../partials/header.php';
?><dialog id="student-feedback-alert" class="student-feedback-alert" aria-labelledby="student-feedback-alert-title" aria-describedby="student-feedback-alert-message" data-feedback-count="<?= (int) $unreadFeedback['unread_count'] ?>" data-feedback-latest="<?= (int) $unreadFeedback['latest_id'] ?>"><div class="student-feedback-alert-card"><span class="student-feedback-alert-icon" aria-hidden="true">✦</span><span class="eyebrow">پیام تازه از معلم</span><h2 id="student-feedback-alert-title">بازخورد آموزشی جدید داری</h2><p id="student-feedback-alert-message">یک پیام تازه برایت ثبت شده است. برای دیدن متن و برنامهٔ تمرینی، بازخوردهایت را باز کن.</p><div class="student-feedback-alert-actions"><form method="post" action="<?=e(url('student/feedback.php'))?>"><?=csrf_field()?><input type="hidden" name="action" value="mark_feedback_notifications_read"><button class="btn btn-primary" type="submit">مشاهدهٔ بازخوردها</button></form><button class="btn btn-light" type="button" data-feedback-alert-dismiss>بعداً</button></div></div></dialog><div class="student-hero"><div><span class="eyebrow">باشگاه یادگیری</span><h1>سلام <?=e(current_user()['full_name'])?>!</h1><p>آماده‌ای مهارت‌های جدیدت را محک بزنی؟</p><div class="student-hero-actions"><a class="btn btn-light" href="#active-exams">مشاهده آزمون‌ها</a><a class="btn student-outline-btn" href="#results">کارنامه من</a><a class="btn student-outline-btn" href="<?=e(url('student/feedback.php'))?>">بازخوردهای من</a></div></div><div class="student-orbit"><span>یاد بگیر</span><b>پیشرفت کن</b></div></div><div class="alert info" role="note"><strong>قاعدهٔ نمره‌دهی:</strong> همهٔ دانش‌آموزان هر آزمون سقف فرصت یکسانی دارند؛ تلاش اول عادی و تلاش‌های بعدی تا سقف آزمون اختیاری‌اند. نمرهٔ نهایی بالاترین نمرهٔ تلاش‌های تکمیل‌شده و لغونشده است؛ تلاش مجدد برای نشان‌دادن یادگیری بیشتر است و نمرهٔ پایین‌ترِ قبلی جای نمرهٔ بالاتر را نمی‌گیرد. تلاش بازنشانی‌شده از سوابق حذف نمی‌شود و در سقف حساب می‌شود.</div><div id="student-overview" class="student-stat-grid report-anchor"><div class="student-stat-card sky"><span class="stat-emoji">آزمون</span><strong><?=number_format(count($exams))?></strong><small>آزمون فعال</small></div><div class="student-stat-card mint"><span class="stat-emoji">نتیجه</span><strong><?=number_format(count($bestResultsByExam))?></strong><small>کارنامهٔ نهایی</small></div><div class="student-stat-card pink"><span class="stat-emoji">رشد</span><strong><?=format_score($average)?>%</strong><small>میانگین عملکرد</small></div><div class="student-stat-card yellow"><span class="stat-emoji">هدف</span><strong><?=count(array_filter($exams,fn($e)=>!$e['attempt_id']))?></strong><small>در انتظار پاسخ</small></div></div><div class="student-workspace bank-workspace"><aside class="student-bank-navigation-sidebar bank-navigation-sidebar"><section class="bank-navigation-panel"><div class="bank-navigation-heading"><div><span class="eyebrow">پنل دانش‌آموز</span><h2>بخش‌های من</h2></div><p>هر بار یک بخش را ببین.</p></div><nav class="bank-section-nav" aria-label="بخش‌های داشبورد دانش‌آموز"><a id="student-tab-exams" href="#active-exams" data-student-panel-link="active-exams" aria-controls="active-exams" aria-current="location" class="bank-section-link active"><span class="bank-section-link-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M6 3h9l4 4v14H6zM14 3v5h5M9 13h7M9 17h7" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></span><span class="bank-section-link-copy"><strong>آزمون‌های فعال</strong><small>آزمون‌های آمادهٔ پاسخ‌گویی</small></span><span class="bank-section-link-state" aria-hidden="true">بخش فعلی</span></a><a id="student-tab-results" href="#results" data-student-panel-link="results" aria-controls="results" class="bank-section-link"><span class="bank-section-link-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M4 19h16M6 16V9m6 7V5m6 11v-4" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg></span><span class="bank-section-link-copy"><strong>آخرین کارنامه‌ها</strong><small>نتایج و تلاش‌های قبلی</small></span><span class="bank-section-link-state" aria-hidden="true">←</span></a><a id="student-tab-progress" href="#student-progress" data-student-panel-link="student-progress" aria-controls="student-progress" class="bank-section-link"><span class="bank-section-link-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M4 19V5M4 19h16M7 15l4-4 3 2 5-7" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></span><span class="bank-section-link-copy"><strong>نمودارهای پیشرفت</strong><small>روند عملکرد آزمون‌ها</small></span><span class="bank-section-link-state" aria-hidden="true">←</span></a><a href="<?=e(url('student/feedback.php'))?>" class="bank-section-link"><span class="bank-section-link-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M21 11.5a8.4 8.4 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.4 8.4 0 0 1-3.8-.9L3 21l1.9-5.7a8.4 8.4 0 0 1-.9-3.8A8.5 8.5 0 0 1 8.7 3.9a8.4 8.4 0 0 1 3.8-.9h.5a8.5 8.5 0 0 1 8 8v.5Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></span><span class="bank-section-link-copy"><strong>بازخوردهای من</strong><small>پیام‌های آموزشی</small></span><span class="bank-section-link-state" aria-hidden="true">←</span></a><a href="<?=e(url('student/account.php'))?>" class="bank-section-link"><span class="bank-section-link-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2M12 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></span><span class="bank-section-link-copy"><strong>حساب کاربری</strong><small>رمز و تنظیمات حساب</small></span><span class="bank-section-link-state" aria-hidden="true">←</span></a></nav></section></aside><div class="bank-workspace-content"><section id="student-progress" class="student-dashboard-panel" data-student-panel aria-labelledby="student-tab-progress"><?php require __DIR__ . '/../partials/student_dashboard_charts.php'; ?></section><section id="active-exams" class="student-section student-dashboard-panel" data-student-panel aria-labelledby="student-tab-exams"><div class="section-heading"><div><span class="eyebrow">وقت درخشیدن</span><h2>آزمون‌های فعال</h2></div><span class="student-section-badge">آماده‌ای؟</span></div><div class="student-exam-grid"><?php if(!$exams):?><div class="student-empty"><div class="empty-bubble">خوبی!</div><h3>فعلاً آزمون فعالی نداری</h3><p>به‌محض انتشار آزمون جدید، اینجا نمایش داده می‌شود.</p></div><?php else:foreach($exams as $i=>$exam):?><article class="student-exam-card card-tone-<?=($i%4)+1?>"><div class="student-card-shape"></div><div class="student-card-content"><div class="student-exam-head"><span class="student-subject"><?=e($exam['subject_title'])?></span><span class="student-duration"><?=e((string)$exam['duration_minutes'])?> دقیقه</span></div><h3><?=e($exam['title'])?></h3><p><?=e($exam['class_title'])?></p><p class="student-exam-teacher"><span>معلم:</span> <strong><?=e($exam['teacher_name']?:'تعیین نشده')?></strong></p><div class="student-card-footer"><span><?php if($exam['can_enter']): ?><?= $exam['attempt_count'] ? 'تلاش '.$exam['attempt_count'].' از '.$exam['max_attempts'].' انجام شده' : 'هنوز شروع نشده' ?><?php else: ?>همهٔ تلاش‌ها استفاده شده<?php endif; ?></span><?php if($exam['can_enter']):?><a class="btn btn-sm student-start-btn" href="<?=e(url('student/exam.php?id='.$exam['id']))?>"><?= $exam['attempt_status']==='in_progress' ? 'ادامه آزمون' : ($exam['attempt_count'] ? 'شروع تلاش '.((int)$exam['attempt_count']+1) : 'شروع آزمون') ?></a><?php elseif($exam['attempt_id']):?><a class="btn btn-sm student-result-btn" href="<?=e(url('student/result.php?id='.$exam['attempt_id']))?>">مشاهده نتیجه</a><?php endif;?></div></div></article><?php endforeach;endif;?></div></section><section id="results" class="student-section student-dashboard-panel" data-student-panel aria-labelledby="student-tab-results"><div class="section-heading"><div><span class="eyebrow">مسیر پیشرفت</span><h2>آخرین کارنامه‌ها</h2></div><span class="student-section-badge">ادامه بده!</span></div><form method="get" action="<?=e(url('student/index.php#results'))?>" class="search-form" style="margin-bottom:14px"><label>کارنامه در هر صفحه <select name="results_page_size"><?php foreach ([10,20,50] as $size): ?><option value="<?=$size?>" <?=$resultPageSize === $size ? 'selected' : ''?>><?=number_format($size)?></option><?php endforeach; ?></select></label><button class="btn btn-light">اعمال</button></form><p class="muted">نمایش <?=number_format($resultPagination['from'])?> تا <?=number_format($resultPagination['to'])?> از <?=number_format($resultPagination['total_rows'])?> کارنامه — صفحه <?=number_format($resultPagination['page'])?> از <?=number_format($resultPagination['total_pages'])?></p><div class="student-results-grid"><?php if(!$results):?><div class="student-empty"><h3>هنوز کارنامه‌ای ثبت نشده</h3><p>اولین آزمونت را انجام بده تا نتیجه‌ات اینجا دیده شود.</p></div><?php else:foreach($results as $result):?><a class="student-result-card" href="<?=e(url('student/result.php?id='.$result['id']))?>"><span class="result-dot"></span><div><strong><?=e($result['exam_title'])?></strong><small class="student-attempt-meta"><?=e($result['subject_title'])?> · تلاش شمارهٔ <?=e((string)$result['attempt_no'])?> · <?=e($result['status_label'])?></small><?php if(!empty($result['is_final_score'])):?><span class="attempt-comparison-pill comparison-better">نمرهٔ ملاک نهایی</span><?php endif;?><?php if($result['comparison_state']==='first'):?><span class="attempt-comparison-pill comparison-first"><?=e($result['comparison_text'])?></span><?php else:?><span class="attempt-comparison-pill comparison-<?=e($result['comparison_state'])?>"><?=e($result['comparison_text'])?> · تلاش شمارهٔ <?=e((string)$result['comparison_other_no'])?> · <?=format_score($result['comparison_delta'])?> درصد</span><?php endif;?></div><b><?=format_score($result['percentage'])?>%</b><span class="result-arrow">←</span></a><?php endforeach;endif;?></div><?php if ($resultPagination['total_pages'] > 1): ?><nav class="pagination" aria-label="صفحه‌بندی کارنامه‌ها"><div class="pagination-links"><?php if ($resultPage > 1): ?><a class="btn btn-light btn-sm" href="<?=e(url('student/index.php?results_page=' . ($resultPage - 1) . '&results_page_size=' . $resultPageSize . '#results'))?>">قبلی</a><?php endif; ?><?php for ($pg = max(1, $resultPage - 2); $pg <= min($resultPagination['total_pages'], $resultPage + 2); $pg++): ?><a class="btn btn-sm <?=$pg === $resultPage ? 'btn-primary' : 'btn-light'?>" href="<?=e(url('student/index.php?results_page=' . $pg . '&results_page_size=' . $resultPageSize . '#results'))?>"<?=$pg === $resultPage ? ' aria-current="page"' : ''?>><?=number_format($pg)?></a><?php endfor; ?><?php if ($resultPage < $resultPagination['total_pages']): ?><a class="btn btn-light btn-sm" href="<?=e(url('student/index.php?results_page=' . ($resultPage + 1) . '&results_page_size=' . $resultPageSize . '#results'))?>">بعدی</a><?php endif; ?></div></nav><?php endif; ?></section></div></div>
<script>
(function () {
    var dialog = document.getElementById('student-feedback-alert');
    if (!dialog || !dialog.showModal) return;
    var message = document.getElementById('student-feedback-alert-message');
    var dismiss = dialog.querySelector('[data-feedback-alert-dismiss]');
    var endpoint = <?=json_encode(url('student/unread_feedback.php'), JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT)?>;
    var storageKey = 'student-feedback-alert-dismissed-<?=$sid?>';
    var latestId = String(dialog.getAttribute('data-feedback-latest') || '0');
    var dismissedInMemory = '';

    function getDismissed() {
        try { return window.sessionStorage.getItem(storageKey) || dismissedInMemory; }
        catch (error) { return dismissedInMemory; }
    }
    function rememberDismissal() {
        if (!latestId || latestId === '0') return;
        dismissedInMemory = latestId;
        try { window.sessionStorage.setItem(storageKey, latestId); } catch (error) {}
    }
    function renderCount(count) {
        var formatted = Number(count).toLocaleString('fa-IR');
        message.textContent = count === 1
            ? 'یک بازخورد تازه برایت ثبت شده است. برای دیدن متن و برنامهٔ تمرینی، بازخوردهایت را باز کن.'
            : formatted + ' بازخورد خوانده‌نشده داری. برای دیدن متن و برنامه‌های تمرینی، بازخوردهایت را باز کن.';
    }
    function showIfNew(payload) {
        var count = Math.max(0, Number(payload.count || 0));
        var incomingId = String(payload.latest_id || '0');
        if (!count || incomingId === '0') return;
        latestId = incomingId;
        renderCount(count);
        if (getDismissed() === latestId) return;
        if (!dialog.open) dialog.showModal();
    }
    function checkForFeedback() {
        fetch(endpoint, {headers: {'Accept': 'application/json'}, credentials: 'same-origin', cache: 'no-store'})
            .then(function (response) { if (!response.ok) throw new Error('feedback_check_failed'); return response.json(); })
            .then(showIfNew)
            .catch(function () {});
    }

    renderCount(Number(dialog.getAttribute('data-feedback-count') || 0));
    showIfNew({count: Number(dialog.getAttribute('data-feedback-count') || 0), latest_id: latestId});
    if (dismiss) dismiss.addEventListener('click', function () { dialog.close('dismiss'); });
    dialog.addEventListener('close', rememberDismissal);
    window.setInterval(checkForFeedback, 60000);
    document.addEventListener('visibilitychange', function () { if (!document.hidden) checkForFeedback(); });
})();
</script>
<?php require __DIR__.'/../partials/footer.php'; ?>
