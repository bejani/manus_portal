<?php
$bankChartTypeLabels = ['mcq' => 'چهارگزینه‌ای', 'true_false' => 'درست / نادرست', 'short' => 'پاسخ کوتاه'];
$bankChartTypeCounts = array_fill_keys(array_keys($bankChartTypeLabels), 0);
$bankChartDifficultyLabels = ['easy' => 'آسان', 'medium' => 'متوسط', 'hard' => 'سخت'];
$bankChartDifficultyCounts = array_fill_keys(array_keys($bankChartDifficultyLabels), 0);
$bankChartSubjectCounts = [];
foreach ($bankChartRows as $row) {
    $type = strtolower(trim((string)($row['question_type'] ?? '')));
    $difficulty = strtolower(trim((string)($row['difficulty'] ?? '')));
    $count = (int)($row['total'] ?? 0);
    if (isset($bankChartTypeCounts[$type])) $bankChartTypeCounts[$type] += $count;
    if (isset($bankChartDifficultyCounts[$difficulty])) $bankChartDifficultyCounts[$difficulty] += $count;
    $subjectId = (int)($row['subject_id'] ?? 0);
    if ($subjectId > 0) {
        if (!isset($bankChartSubjectCounts[$subjectId])) {
            $bankChartSubjectCounts[$subjectId] = ['label' => (string)($row['subject_title'] ?? 'بدون نام'), 'total' => 0];
        }
        $bankChartSubjectCounts[$subjectId]['total'] += $count;
    }
}
$bankChartSubjects = array_values($bankChartSubjectCounts);
usort($bankChartSubjects, static fn($a, $b) => $b['total'] <=> $a['total']);
$bankChartSubjects = array_slice($bankChartSubjects, 0, 8);
$bankChartHasData = array_sum($bankChartTypeCounts) > 0;
$bankChartDataJson = json_encode([
    'types' => ['labels' => array_values($bankChartTypeLabels), 'values' => array_values($bankChartTypeCounts)],
    'difficulty' => ['labels' => array_values($bankChartDifficultyLabels), 'values' => array_values($bankChartDifficultyCounts)],
    'subjects' => ['labels' => array_column($bankChartSubjects, 'label'), 'values' => array_column($bankChartSubjects, 'total')],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) ?: '{}';
?>
<section class="analytics-chart-section question-bank-chart-section" aria-labelledby="question-bank-charts-title">
    <div class="section-heading analytics-chart-section-heading"><div><span class="eyebrow">نمایش تصویری موجودی</span><h2 id="question-bank-charts-title">نمودارهای بانک سؤال</h2><p class="muted">آمار با سطح دسترسی و فیلترهای جست‌وجوی فعلی هماهنگ است؛ نمودار درس‌ها ۸ درس پرتعداد را نشان می‌دهد.</p></div></div>
    <div class="analytics-chart-grid">
        <article class="card analytics-chart-card" aria-labelledby="question-bank-type-title">
            <div class="analytics-chart-heading"><div><h3 id="question-bank-type-title">ترکیب نوع سؤال‌ها</h3><p>تعداد سؤال‌های منطبق با فیلترها برحسب نوع.</p></div></div>
            <?php if ($bankChartHasData): ?><div class="analytics-chart-canvas analytics-chart-donut"><canvas id="question-bank-type-chart" role="img" aria-label="توزیع انواع سؤال‌های بانک"></canvas></div><?php else: ?><div class="analytics-chart-empty">برای این فیلتر سؤالی در بانک پیدا نشد.</div><?php endif; ?>
        </article>
        <article class="card analytics-chart-card" aria-labelledby="question-bank-difficulty-title">
            <div class="analytics-chart-heading"><div><h3 id="question-bank-difficulty-title">توزیع سطح دشواری</h3><p>تعداد سؤال‌های آسان، متوسط و سخت.</p></div></div>
            <?php if ($bankChartHasData): ?><div class="analytics-chart-canvas analytics-chart-bars"><canvas id="question-bank-difficulty-chart" role="img" aria-label="تعداد سؤال‌ها به تفکیک سطح دشواری"></canvas></div><?php else: ?><div class="analytics-chart-empty">داده‌ای برای نمایش سطح دشواری وجود ندارد.</div><?php endif; ?>
        </article>
        <article class="card analytics-chart-card" aria-labelledby="question-bank-subject-title">
            <div class="analytics-chart-heading"><div><h3 id="question-bank-subject-title">تعداد سؤال در هر درس</h3><p>هشت درس با بیشترین تعداد سؤال در محدودهٔ فعلی.</p></div></div>
            <?php if ($bankChartHasData): ?><div class="analytics-chart-canvas analytics-chart-bars question-bank-subject-chart"><canvas id="question-bank-subject-chart" role="img" aria-label="مقایسهٔ تعداد سؤال‌ها در درس‌های پرتعدادتر"></canvas></div><?php else: ?><div class="analytics-chart-empty">برای این فیلتر درسی با سؤال ثبت‌شده پیدا نشد.</div><?php endif; ?>
        </article>
    </div>
</section>
<script type="application/json" id="question-bank-chart-data"><?= $bankChartDataJson ?></script>
<script src="<?= e(url('assets/vendor/chartjs/chart.umd.js').'?v=4.4.7') ?>"></script>
<script src="<?= e(url('assets/question-bank-charts.js').'?v='.(string)filemtime(__DIR__.'/../assets/question-bank-charts.js')) ?>" defer></script>
