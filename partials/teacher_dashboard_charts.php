<section class="analytics-chart-section dashboard-chart-section" aria-labelledby="teacher-chart-title">
    <div class="section-heading analytics-chart-section-heading"><div><span class="eyebrow">نمای کلی فعالیت</span><h2 id="teacher-chart-title">نمودارهای کلاس و آزمون</h2><p class="muted">آمار فقط مربوط به آزمون‌های قابل‌دسترسی شماست؛ تلاش‌های لغوشده در نمودار پاسخ‌ها شمرده نمی‌شوند.</p></div></div>
    <div class="analytics-chart-grid">
        <article class="card analytics-chart-card" aria-labelledby="teacher-status-title">
            <div class="analytics-chart-heading"><div><h3 id="teacher-status-title">وضعیت آزمون‌ها</h3><p>تعداد آزمون‌ها برحسب پیش‌نویس، منتشرشده و بسته.</p></div></div>
            <?php if ($examCount > 0): ?><div class="analytics-chart-canvas analytics-chart-donut"><canvas id="teacher-exam-status" role="img" aria-label="توزیع آزمون‌های معلم بر اساس وضعیت"></canvas></div><?php else: ?><div class="analytics-chart-empty">هنوز آزمونی برای نمایش ثبت نشده است.</div><?php endif; ?>
        </article>
        <article class="card analytics-chart-card" aria-labelledby="teacher-activity-title">
            <div class="analytics-chart-heading"><div><h3 id="teacher-activity-title">فعالیت در آزمون‌های اخیر</h3><p>تلاش‌های تکمیل‌شده و نهایی‌نشده؛ ۸ آزمون اخیر.</p></div></div>
            <?php if ($teacherDashboardChartRows): ?><div class="analytics-chart-canvas analytics-chart-bars teacher-activity-chart"><canvas id="teacher-exam-activity" role="img" aria-label="تعداد تلاش‌های تکمیل‌شده و نهایی‌نشده در آزمون‌های اخیر"></canvas></div><?php else: ?><div class="analytics-chart-empty">برای نمایش فعالیت، آزمونی در دسترس نیست.</div><?php endif; ?>
        </article>
    </div>
</section>
<script type="application/json" id="teacher-dashboard-chart-data"><?= $teacherDashboardChartDataJson ?></script>
<script src="<?= e(url('assets/vendor/chartjs/chart.umd.js').'?v=4.4.7') ?>"></script>
<script src="<?= e(url('assets/dashboard-charts.js').'?v='.(string)filemtime(__DIR__.'/../assets/dashboard-charts.js')) ?>" defer></script>
