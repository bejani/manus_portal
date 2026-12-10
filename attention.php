<?php
declare(strict_types=1);

require_once __DIR__ . '/lib/bootstrap.php';
require_role('admin', 'teacher');

$user = current_user();
$userId = (int) $user['id'];
$isAdmin = ($user['role'] ?? '') === 'admin';
$title = 'مرکز نیازمند اقدام';
$ownerSql = $isAdmin ? '' : ' AND e.created_by=?';
$ownerParams = $isAdmin ? [] : [$userId];
$pdo = db();

$pendingFrom = " FROM answers a
    JOIN questions q ON q.id=a.question_id
    JOIN attempts at ON at.id=a.attempt_id
    JOIN exams e ON e.id=at.exam_id
    JOIN subjects s ON s.id=e.subject_id
    JOIN classes c ON c.id=e.class_id
    WHERE at.revoked_at IS NULL
      AND at.status IN ('submitted','reviewed')
      AND q.question_type='short'
      AND a.awarded_score IS NULL
      AND a.answer_text IS NOT NULL
      AND TRIM(a.answer_text)<>''" . $ownerSql;
$pendingCountStmt = $pdo->prepare('SELECT COUNT(*)' . $pendingFrom);
$pendingCountStmt->execute($ownerParams);
$pendingCount = (int) $pendingCountStmt->fetchColumn();
$pendingListStmt = $pdo->prepare(
    'SELECT e.id,e.title,s.title subject_title,c.title class_title,
            COUNT(a.id) pending_answer_count,COUNT(DISTINCT at.id) pending_attempt_count,
            MIN(COALESCE(at.submitted_at,at.started_at)) oldest_at' . $pendingFrom . '
     GROUP BY e.id,e.title,s.title,c.title
     ORDER BY oldest_at ASC,e.id DESC LIMIT 8'
);
$pendingListStmt->execute($ownerParams);
$pendingExams = $pendingListStmt->fetchAll(PDO::FETCH_ASSOC);

$upcomingWhere = " FROM exams e
    JOIN subjects s ON s.id=e.subject_id
    JOIN classes c ON c.id=e.class_id
    WHERE e.archived_at IS NULL AND e.status='published'
      AND e.starts_at IS NOT NULL
      AND e.starts_at>CURRENT_TIMESTAMP
      AND e.starts_at<=DATE_ADD(CURRENT_TIMESTAMP,INTERVAL 7 DAY)
      AND (e.ends_at IS NULL OR e.ends_at>=CURRENT_TIMESTAMP)" . $ownerSql;
$upcomingCountStmt = $pdo->prepare('SELECT COUNT(*)' . $upcomingWhere);
$upcomingCountStmt->execute($ownerParams);
$upcomingCount = (int) $upcomingCountStmt->fetchColumn();
$upcomingListStmt = $pdo->prepare(
    'SELECT e.id,e.title,e.starts_at,s.title subject_title,c.title class_title' . $upcomingWhere . '
     ORDER BY e.starts_at ASC,e.id DESC LIMIT 8'
);
$upcomingListStmt->execute($ownerParams);
$upcomingExams = $upcomingListStmt->fetchAll(PDO::FETCH_ASSOC);

$notificationCountStmt = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0');
$notificationCountStmt->execute([$userId]);
$unreadNotificationCount = (int) $notificationCountStmt->fetchColumn();
$notificationListStmt = $pdo->prepare(
    'SELECT title,message,link,created_at FROM notifications
     WHERE user_id=? AND is_read=0 ORDER BY created_at DESC,id DESC LIMIT 6'
);
$notificationListStmt->execute([$userId]);
$unreadNotifications = $notificationListStmt->fetchAll(PDO::FETCH_ASSOC);

$setupIssues = [];
$setupIssueCount = 0;
if ($isAdmin) {
    $emptyExamStmt = $pdo->query(
        "SELECT e.id,e.title,s.title subject_title,c.title class_title,'no_questions' issue_type
         FROM exams e
         JOIN subjects s ON s.id=e.subject_id
         JOIN classes c ON c.id=e.class_id
         WHERE e.archived_at IS NULL AND e.status='published' AND e.random_per_student=0
           AND NOT EXISTS (SELECT 1 FROM questions q WHERE q.exam_id=e.id)
         ORDER BY e.id DESC LIMIT 4"
    );
    $emptyExams = $emptyExamStmt->fetchAll(PDO::FETCH_ASSOC);
    $emptyExamCount = (int) $pdo->query(
        "SELECT COUNT(*) FROM exams e
         WHERE e.archived_at IS NULL AND e.status='published' AND e.random_per_student=0
           AND NOT EXISTS (SELECT 1 FROM questions q WHERE q.exam_id=e.id)"
    )->fetchColumn();
    foreach ($emptyExams as $exam) {
        $setupIssues[] = [
            'title' => (string) $exam['title'],
            'detail' => (string) $exam['subject_title'] . ' — ' . (string) $exam['class_title'] . ' — آزمون منتشرشده بدون سؤال',
            'url' => url('teacher/exams.php?id=' . (int) $exam['id']),
            'action' => 'بررسی آزمون',
            'severity' => 'warning',
        ];
    }

    $emptyClassStmt = $pdo->query(
        "SELECT e.id,e.title,e.class_id,c.title class_title,s.title subject_title
         FROM exams e
         JOIN classes c ON c.id=e.class_id
         JOIN subjects s ON s.id=e.subject_id
         WHERE e.archived_at IS NULL AND e.status='published'
           AND NOT EXISTS (SELECT 1 FROM class_students cs WHERE cs.class_id=e.class_id)
         ORDER BY e.starts_at IS NULL,e.starts_at ASC,e.id DESC LIMIT 4"
    );
    $emptyClassExams = $emptyClassStmt->fetchAll(PDO::FETCH_ASSOC);
    $emptyClassCount = (int) $pdo->query(
        "SELECT COUNT(*) FROM exams e
         WHERE e.archived_at IS NULL AND e.status='published'
           AND NOT EXISTS (SELECT 1 FROM class_students cs WHERE cs.class_id=e.class_id)"
    )->fetchColumn();
    foreach ($emptyClassExams as $exam) {
        $setupIssues[] = [
            'title' => (string) $exam['title'],
            'detail' => (string) $exam['subject_title'] . ' — کلاس ' . (string) $exam['class_title'] . ' دانش‌آموزی ندارد',
            'url' => url('admin/classes.php?edit_id=' . (int) $exam['class_id']),
            'action' => 'بررسی کلاس',
            'severity' => 'warning',
        ];
    }
    $setupIssueCount = $emptyExamCount + $emptyClassCount;
}

$sections = [
    [
        'id' => 'attention-pending',
        'title' => 'پاسخ‌های تشریحی در انتظار بررسی',
        'description' => 'پاسخ‌های ثبت‌شده‌ای که هنوز نمره نگرفته‌اند؛ تلاش‌های فعال و لغوشده در این فهرست نیستند.',
        'count' => $pendingCount,
        'items' => array_map(static fn(array $exam): array => [
            'title' => (string) $exam['title'],
            'detail' => (string) $exam['subject_title'] . ' — ' . (string) $exam['class_title'],
            'meta' => number_format((int) $exam['pending_answer_count']) . ' پاسخ از ' . number_format((int) $exam['pending_attempt_count']) . ' تلاش',
            'url' => url('teacher/review_short_answers.php?exam_id=' . (int) $exam['id'] . '&review_filter=pending'),
            'action' => 'شروع بررسی',
            'severity' => 'warning',
        ], $pendingExams),
    ],
    [
        'id' => 'attention-upcoming',
        'title' => 'آزمون‌های نزدیک به شروع',
        'description' => 'آزمون‌های منتشرشده‌ای که در هفت روز آینده آغاز می‌شوند و هنوز به پایان نرسیده‌اند.',
        'count' => $upcomingCount,
        'items' => array_map(static fn(array $exam): array => [
            'title' => (string) $exam['title'],
            'detail' => (string) $exam['subject_title'] . ' — ' . (string) $exam['class_title'],
            'meta' => 'شروع: ' . (string) $exam['starts_at'],
            'url' => url('teacher/exams.php?id=' . (int) $exam['id']),
            'action' => 'مشاهدهٔ آزمون',
            'severity' => 'info',
        ], $upcomingExams),
    ],
    [
        'id' => 'attention-notifications',
        'title' => 'اعلان‌های خوانده‌نشده',
        'description' => 'آخرین اعلان‌های شخصی شما در کنار کارهای نیازمند پیگیری.',
        'count' => $unreadNotificationCount,
        'items' => array_map(static fn(array $notification): array => [
            'title' => (string) $notification['title'],
            'detail' => trim((string) ($notification['message'] ?? '')) ?: 'اعلان جدید برای شما ثبت شده است.',
            'meta' => (string) $notification['created_at'],
            'url' => url((string) ($notification['link'] ?? '') ?: 'notifications.php'),
            'action' => 'مشاهده اعلان',
            'severity' => 'info',
        ], $unreadNotifications),
    ],
];

if ($isAdmin) {
    $sections[] = [
        'id' => 'attention-setup',
        'title' => 'موارد پیکربندی نیازمند بررسی',
        'description' => 'آزمون‌های منتشرشدهٔ بدون سؤال یا آزمون‌هایی که کلاسشان دانش‌آموز ندارد.',
        'count' => $setupIssueCount,
        'items' => array_map(static fn(array $issue): array => [
            'title' => $issue['title'],
            'detail' => $issue['detail'],
            'meta' => 'نیازمند بررسی پیش از اجرای آزمون',
            'url' => $issue['url'],
            'action' => $issue['action'],
            'severity' => $issue['severity'],
        ], array_slice($setupIssues, 0, 8)),
    ];
}

require __DIR__ . '/partials/header.php';
?>
<section class="attention-hero">
    <div><span class="eyebrow">پیگیری کارهای مهم</span><h1>مرکز نیازمند اقدام</h1><p>مواردی را که به بررسی یا پیگیری شما نیاز دارند، یک‌جا ببینید.</p></div>
    <span class="attention-role-chip"><?= $isAdmin ? 'نمای مدیر سامانه' : 'نمای معلم' ?></span>
</section>
<div class="attention-summary-grid" aria-label="خلاصهٔ موارد نیازمند اقدام">
    <a class="attention-summary-card" href="#attention-pending"><span>پاسخ‌های نیازمند بررسی</span><strong><?= number_format($pendingCount) ?></strong><small>فقط تلاش‌های ثبت‌شده و فعال</small></a>
    <a class="attention-summary-card" href="#attention-upcoming"><span>آزمون‌های هفت روز آینده</span><strong><?= number_format($upcomingCount) ?></strong><small>آزمون منتشرشده با زمان شروع</small></a>
    <a class="attention-summary-card" href="#attention-notifications"><span>اعلان‌های خوانده‌نشده</span><strong><?= number_format($unreadNotificationCount) ?></strong><small>آخرین اعلان‌های شما</small></a>
    <?php if ($isAdmin): ?><a class="attention-summary-card attention-summary-warning" href="#attention-setup"><span>موارد پیکربندی</span><strong><?= number_format($setupIssueCount) ?></strong><small>آزمون ناقص یا کلاس بدون دانش‌آموز</small></a><?php endif; ?>
</div>
<?php foreach ($sections as $section): ?>
    <section class="attention-section" id="<?= e($section['id']) ?>" aria-labelledby="<?= e($section['id']) ?>-title">
        <div class="attention-section-heading"><div><span class="eyebrow">پیگیری</span><h2 id="<?= e($section['id']) ?>-title"><?= e($section['title']) ?></h2><p><?= e($section['description']) ?></p></div><span class="attention-count"><?= number_format((int) $section['count']) ?></span></div>
        <?php if (!$section['items']): ?>
            <div class="attention-empty"><span aria-hidden="true">✓</span><div><strong>موردی برای پیگیری نیست</strong><p>در حال حاضر کاری در این دسته منتظر شما نیست.</p></div></div>
        <?php else: ?>
            <div class="attention-list">
                <?php foreach ($section['items'] as $item): ?>
                    <article class="attention-item attention-item-<?= e($item['severity']) ?>">
                        <span class="attention-item-mark" aria-hidden="true"></span>
                        <div class="attention-item-copy"><strong><?= e($item['title']) ?></strong><span><?= e($item['detail']) ?></span><small><?= e($item['meta']) ?></small></div>
                        <a class="btn btn-sm <?= $item['severity'] === 'warning' ? 'btn-primary' : 'btn-light' ?>" href="<?= e($item['url']) ?>"><?= e($item['action']) ?></a>
                    </article>
                <?php endforeach; ?>
            </div>
            <?php if ((int) $section['count'] > count($section['items'])): ?><p class="attention-more"><?= number_format((int) $section['count'] - count($section['items'])) ?> مورد دیگر هم در این دسته وجود دارد.</p><?php endif; ?>
        <?php endif; ?>
    </section>
<?php endforeach; ?>
<?php require __DIR__ . '/partials/footer.php'; ?>
