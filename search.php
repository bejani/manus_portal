<?php
declare(strict_types=1);

require_once __DIR__ . '/lib/bootstrap.php';
require_login();
require_once __DIR__ . '/lib/global_search.php';

$query = text_substr(trim((string) ($_GET['q'] ?? '')), 0, 100);
$length = function_exists('mb_strlen') ? mb_strlen($query, 'UTF-8') : strlen($query);
$minimumLength = 2;
$groups = $length >= $minimumLength ? portal_global_search($query) : [];
$totalResults = array_sum(array_map(static fn(array $group): int => count($group['items']), $groups));

if (($_GET['ajax'] ?? '') === '1') {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store, private');
    echo json_encode([
        'query' => $query,
        'minimumLength' => $minimumLength,
        'groups' => $groups,
        'total' => $totalResults,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    exit;
}

$title = 'جست‌وجوی سراسری';
require __DIR__ . '/partials/header.php';
?>
<section class="global-search-hero">
    <span class="eyebrow">جست‌وجو در سامانه</span>
    <h1>نتایج جست‌وجو</h1>
    <?php if ($length >= $minimumLength): ?>
        <p>برای «<?= e($query) ?>» <?= number_format($totalResults) ?> نتیجهٔ مرتبط نمایش داده می‌شود.</p>
    <?php else: ?>
        <p>برای جست‌وجو، دست‌کم دو نویسه در کادر بالای صفحه بنویسید.</p>
    <?php endif; ?>
</section>
<?php if ($length >= $minimumLength && !$groups): ?>
    <section class="card global-search-empty" role="status">
        <span class="global-search-empty-icon" aria-hidden="true">⌕</span>
        <h2>نتیجه‌ای پیدا نشد</h2>
        <p class="muted">عبارت جست‌وجو را کوتاه‌تر یا با واژهٔ دیگری امتحان کنید.</p>
    </section>
<?php endif; ?>
<?php foreach ($groups as $group): ?>
    <section class="global-search-group" aria-label="<?= e($group['label']) ?>">
        <div class="global-search-group-heading"><h2><?= e($group['label']) ?></h2><span><?= number_format(count($group['items'])) ?> نتیجه</span></div>
        <div class="global-search-results">
            <?php foreach ($group['items'] as $result): ?>
                <a class="global-search-result" href="<?= e($result['url']) ?>">
                    <span class="global-search-result-icon" aria-hidden="true">↗</span>
                    <span class="global-search-result-copy"><strong><?= e($result['title']) ?></strong><small><?= e($result['detail']) ?></small></span>
                    <span class="global-search-result-arrow" aria-hidden="true">←</span>
                </a>
            <?php endforeach; ?>
        </div>
    </section>
<?php endforeach; ?>
<?php require __DIR__ . '/partials/footer.php'; ?>
