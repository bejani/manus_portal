<section class="analytics-chart-section dashboard-chart-section" aria-labelledby="student-chart-title">
    <div class="section-heading analytics-chart-section-heading"><div><span class="eyebrow">مسیر یادگیری</span><h2 id="student-chart-title">نمودارهای پیشرفت من</h2><p class="muted">هر آزمون فقط یک‌بار و بر پایهٔ نمرهٔ نهایی رسمی آن نمایش داده می‌شود.</p></div></div>
    <div class="analytics-chart-grid">
        <article class="card analytics-chart-card" aria-labelledby="student-trend-title">
            <div class="analytics-chart-heading"><div><h3 id="student-trend-title">روند نمره‌های نهایی</h3><p>۱۲ کارنامهٔ نهایی آخر؛ تلاش‌های لغوشده یا نهایی‌نشده در نمودار نیستند.</p></div><span class="analytics-chart-chip">از ۱۰۰٪</span></div>
            <?php if (!empty($studentDashboardChartData['trend']['values'])): ?><div class="analytics-chart-canvas analytics-chart-trend"><canvas id="student-score-trend" role="img" aria-label="روند نمرهٔ نهایی آزمون‌های دانش‌آموز"></canvas></div><?php else: ?><div class="analytics-chart-empty">برای نمایش روند، هنوز کارنامهٔ نهاییِ دارای درصد ثبت نشده است.</div><?php endif; ?>
        </article>
        <article class="card analytics-chart-card" aria-labelledby="student-subject-title">
            <div class="analytics-chart-heading"><div><h3 id="student-subject-title">میانگین نهایی به تفکیک درس</h3><p>میانگین درصد نمرهٔ نهایی آزمون‌های هر درس.</p></div></div>
            <?php if (!empty($studentDashboardChartData['subjects']['values'])): ?><div class="analytics-chart-canvas analytics-chart-bars"><canvas id="student-subject-averages" role="img" aria-label="میانگین درصد نتایج نهایی دانش‌آموز به تفکیک درس"></canvas></div><?php else: ?><div class="analytics-chart-empty">هنوز دادهٔ نهایی برای مقایسهٔ درس‌ها وجود ندارد.</div><?php endif; ?>
        </article>
    </div>
</section>
<script type="application/json" id="student-dashboard-chart-data"><?= $studentDashboardChartDataJson ?></script>
<script src="<?= e(url('assets/vendor/chartjs/chart.umd.js').'?v=4.4.7') ?>"></script>
<script src="<?= e(url('assets/dashboard-charts.js').'?v='.(string)filemtime(__DIR__.'/../assets/dashboard-charts.js')) ?>" defer></script>
