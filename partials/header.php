<?php
require_once __DIR__ . '/../lib/bootstrap.php';
$title = $title ?? $config['app']['name'];
$currentPage = basename($_SERVER['SCRIPT_NAME'] ?? '');
require_once __DIR__ . '/../lib/attention_badges.php';
$adminNav = [
    ['admin/index.php', '⌂', 'داشبورد'],
    ['admin/users.php', '♙', 'کاربران'],
    ['admin/classes.php', '▦', 'کلاس‌ها'],
    ['admin/exams.php', '✎', 'آزمون‌ها'],
    ['admin/question_bank.php', '?', 'بانک سؤال'],
    ['admin/analytics.php', '▥', 'گزارش‌ها'],
];
$adminMoreNav = [
    ['admin/subjects.php', '◫', 'درس‌ها'],
    ['attention.php', '⚑', 'نیازمند اقدام'],
    ['admin/audit_logs.php', '⚙', 'امنیت و لاگ‌ها'],
    ['admin/backup.php', '▣', 'پشتیبان‌گیری'],
];
$teacherNav = [
    ['teacher/index.php', '⌂', 'داشبورد', ['index.php']],
    ['teacher/question_bank.php', '▤', 'بانک سؤال', ['question_bank.php', 'import_questions.php']],
    ['teacher/exams.php', '✎', 'آزمون‌ها', ['exams.php', 'attempts.php', 'results.php', 'exam_report.php', 'exam_report_export.php', 'exam_scores_export.php', 'exam_questions_export.php', 'preview_exam.php', 'grade.php', 'review_short_answers.php']],
    ['teacher/students.php', '♙', 'دانش‌آموزان', ['students.php']],
    ['teacher/feedback.php', '✦', 'بازخورد', ['feedback.php']],
    ['attention.php', '⚑', 'نیازمند اقدام', ['attention.php']],
    ['teacher/account.php', '⚙', 'حساب کاربری', ['account.php']],
];
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title><?= e($title) ?> | <?= e($config['app']['name']) ?></title>
    <script src="<?= e(url('assets/portal-theme.js').'?v='.(string)filemtime(__DIR__.'/../assets/portal-theme.js')) ?>"></script>
    <link rel="stylesheet" href="<?= e(url('assets/app.css').'?v='.(string)filemtime(__DIR__.'/../assets/app.css')) ?>">
    <link rel="stylesheet" href="<?= e(url('assets/portal-theme.css').'?v='.(string)filemtime(__DIR__.'/../assets/portal-theme.css')) ?>">
</head>
<body class="role-<?= e(current_user()['role'] ?? 'guest') ?><?= $currentPage === 'exams.php' ? ' page-exams' : '' ?>">
<header class="site-header">
    <div class="container header-inner">
        <a class="brand" href="<?= e(url('index.php')) ?>"><?= e($brandText ?? $config['app']['name']) ?></a>
        <?php if ($u = current_user()): ?>
            <div class="user-menu">
                <form class="global-search" action="<?= e(url('search.php')) ?>" method="get" role="search" data-global-search>
                    <label class="visually-hidden" for="portal-global-search">جست‌وجو در سامانه</label>
                    <div class="global-search-field">
                        <span class="global-search-icon" aria-hidden="true">⌕</span>
                        <input id="portal-global-search" type="search" name="q" value="<?= $currentPage === 'search.php' ? e((string) ($_GET['q'] ?? '')) : '' ?>" placeholder="جست‌وجو در سامانه..." autocomplete="off" aria-autocomplete="list" aria-controls="portal-search-suggestions" aria-expanded="false" data-search-input>
                        <button type="submit" aria-label="جست‌وجو">جست‌وجو</button>
                        <div id="portal-search-suggestions" class="global-search-suggestions" role="listbox" aria-label="پیشنهادهای جست‌وجو" data-search-suggestions hidden></div>
                    </div>
                </form>
                <?php if (in_array(($u['role'] ?? ''), ['admin', 'teacher', 'student'], true)): ?>
                    <button class="theme-toggle" type="button" data-theme-toggle aria-label="فعال‌سازی حالت تاریک" aria-pressed="false"><span class="theme-toggle-icon" data-theme-icon aria-hidden="true">☾</span><span data-theme-label>حالت تیره</span></button>
                <?php endif; ?>
                <?php $unreadNotifications = function_exists('unread_notification_count') ? unread_notification_count((int)$u['id']) : 0; ?>
                <?php $attentionBadgeCount = attention_badge_count((int) $u['id'], (string) ($u['role'] ?? '')); ?>
                <?php if (($u['role'] ?? '') === 'student'): ?><a class="account-header-link" href="<?= e(url('student/account.php')) ?>">حساب کاربری</a><?php endif; ?>
                <a class="notification-link" href="<?= e(url('notifications.php')) ?>">اعلان‌ها<?php if ($unreadNotifications > 0): ?><span class="notification-badge"><?= e((string)$unreadNotifications) ?></span><?php endif; ?></a>
                <?php if (($u['role'] ?? '') === 'admin'): ?>
                    <details class="header-account-menu">
                        <summary><span class="header-account-name"><?= e($u['full_name']) ?></span><span class="header-account-role">مدیر</span></summary>
                        <div class="header-account-panel">
                            <a href="<?= e(url('admin/user_edit.php?id=' . (int) $u['id'])) ?>">تنظیمات حساب</a>
                            <a class="header-account-logout" href="<?= e(url('logout.php')) ?>">خروج از حساب</a>
                        </div>
                    </details>
                <?php else: ?>
                    <span><?= e($u['full_name']) ?> — <?= e($u['role']) ?></span>
                    <a class="btn btn-light btn-sm" href="<?= e(url('logout.php')) ?>">خروج</a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
    <?php if (($u['role'] ?? '') === 'admin'): ?>
        <nav class="admin-nav" aria-label="ناوبری مدیریت">
            <div class="container admin-nav-inner">
                <span class="admin-nav-label">مدیریت سامانه</span>
                <div class="admin-nav-links">
                    <?php foreach ($adminNav as [$path, $icon, $label]): ?>
                        <?php $isActive = $currentPage === basename($path); ?>
                        <a class="admin-nav-link<?= $isActive ? ' is-active' : '' ?>" href="<?= e(url($path)) ?>"<?= $isActive ? ' aria-current="page"' : '' ?>><span class="admin-nav-icon" aria-hidden="true"><?= e($icon) ?></span><span><?= e($label) ?></span></a>
                    <?php endforeach; ?>
                    <?php $adminMorePageNames = array_map(static fn(array $item): string => basename($item[0]), $adminMoreNav); $adminMoreActive = in_array($currentPage, $adminMorePageNames, true); ?>
                    <details class="admin-nav-more-menu"<?= $adminMoreActive ? ' open' : '' ?>>
                        <summary class="admin-nav-more<?= $adminMoreActive ? ' is-active' : '' ?>"><span class="admin-nav-icon" aria-hidden="true">⋯</span><span>بیشتر</span><span class="admin-nav-more-chevron" aria-hidden="true">⌄</span></summary>
                        <div class="admin-nav-more-panel">
                            <?php foreach ($adminMoreNav as [$path, $icon, $label]): ?>
                                <?php $isMoreItemActive = $currentPage === basename($path); ?>
                                <a class="admin-nav-more-item<?= $isMoreItemActive ? ' is-active' : '' ?>" href="<?= e(url($path)) ?>"<?= $isMoreItemActive ? ' aria-current="page"' : '' ?>><span class="admin-nav-icon" aria-hidden="true"><?= e($icon) ?></span><span><?= e($label) ?></span><?php if ($path === 'attention.php' && $attentionBadgeCount > 0): ?><span class="attention-nav-badge" aria-label="<?= number_format($attentionBadgeCount) ?> مورد نیازمند اقدام"><?= $attentionBadgeCount > 99 ? '۹۹+' : number_format($attentionBadgeCount) ?></span><?php endif; ?></a>
                            <?php endforeach; ?>
                        </div>
                    </details>
                </div>
            </div>
        </nav>
    <?php endif; ?>
    <?php if (($u['role'] ?? '') === 'teacher'): ?>
        <nav class="teacher-nav" aria-label="ناوبری همکاران">
            <div class="container teacher-nav-inner">
                <span class="teacher-nav-label">ناوبری همکار</span>
                <div class="teacher-nav-links">
                    <?php foreach ($teacherNav as [$path, $icon, $label, $pages]): ?>
                        <?php $isActive = in_array($currentPage, $pages, true); ?>
                        <a class="teacher-nav-link<?= $isActive ? ' is-active' : '' ?>" href="<?= e(url($path)) ?>"<?= $isActive ? ' aria-current="page"' : '' ?>><span class="teacher-nav-icon" aria-hidden="true"><?= e($icon) ?></span><span><?= e($label) ?></span><?php if ($path === 'attention.php' && $attentionBadgeCount > 0): ?><span class="attention-nav-badge" aria-label="<?= number_format($attentionBadgeCount) ?> مورد نیازمند اقدام"><?= $attentionBadgeCount > 99 ? '۹۹+' : number_format($attentionBadgeCount) ?></span><?php endif; ?></a>
                    <?php endforeach; ?>
                </div>
            </div>
        </nav>
    <?php endif; ?>
</header>
<main class="container page-content">
    <?php
    $flashDefinitions = [
        'success' => ['title' => 'با موفقیت انجام شد', 'icon' => '✓', 'role' => 'status', 'autoHide' => true],
        'error' => ['title' => 'انجام عملیات ممکن نشد', 'icon' => '!', 'role' => 'alert', 'autoHide' => false],
        'warning' => ['title' => 'نیاز به توجه', 'icon' => '!', 'role' => 'alert', 'autoHide' => false],
        'info' => ['title' => 'اطلاع‌رسانی', 'icon' => 'i', 'role' => 'status', 'autoHide' => true],
    ];
    $flashMessages = [];
    foreach ($flashDefinitions as $flashType => $flashMeta) {
        if ($flashText = flash($flashType)) $flashMessages[] = ['type' => $flashType, 'text' => $flashText] + $flashMeta;
    }
    ?>
    <?php if ($flashMessages): ?>
        <div class="flash-stack" aria-label="پیام‌های سامانه">
            <?php foreach ($flashMessages as $flashItem): ?>
                <div class="alert flash-alert <?= $flashItem['type'] === 'error' ? 'danger' : e($flashItem['type']) ?>" role="<?= e($flashItem['role']) ?>"<?= $flashItem['autoHide'] ? ' data-autohide="true"' : '' ?>>
                    <span class="flash-alert-icon" aria-hidden="true"><?= e($flashItem['icon']) ?></span>
                    <div class="flash-alert-copy"><strong><?= e($flashItem['title']) ?></strong><p><?= e($flashItem['text']) ?></p></div>
                    <button type="button" class="flash-alert-close" data-dismiss-alert aria-label="بستن پیام">×</button>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
