(() => {
    const payload = document.getElementById('analytics-chart-data');
    if (!payload || typeof Chart === 'undefined') return;

    let data;
    try {
        data = JSON.parse(payload.textContent || '{}');
    } catch (error) {
        return;
    }

    Chart.defaults.font.family = 'Vazirmatn, Tahoma, sans-serif';
    Chart.defaults.font.size = 11;
    Chart.defaults.color = '#667085';
    Chart.defaults.plugins.legend.rtl = true;
    Chart.defaults.plugins.legend.textDirection = 'rtl';

    const faNumber = new Intl.NumberFormat('fa-IR', { maximumFractionDigits: 1 });
    const percent = value => `${faNumber.format(Number(value) || 0)}٪`;
    const gridColor = 'rgba(148,163,184,.18)';

    const trendCanvas = document.getElementById('analytics-month-trend');
    if (trendCanvas && data.trend?.labels?.length) {
        new Chart(trendCanvas, {
            type: 'line',
            data: {
                labels: data.trend.labels,
                datasets: [{
                    label: 'میانگین درصد',
                    data: data.trend.averages,
                    borderColor: '#6557d9',
                    backgroundColor: 'rgba(101,87,217,.12)',
                    fill: true,
                    tension: .36,
                    borderWidth: 3,
                    pointRadius: 3,
                    pointHoverRadius: 5,
                    pointBackgroundColor: '#fff',
                    pointBorderColor: '#6557d9',
                    pointBorderWidth: 2
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { intersect: false, mode: 'index' },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        rtl: true,
                        textDirection: 'rtl',
                        callbacks: {
                            label: context => ` میانگین: ${percent(context.parsed.y)}`,
                            afterLabel: context => `تعداد نتایج: ${faNumber.format(data.trend.counts[context.dataIndex] || 0)}`
                        }
                    }
                },
                scales: {
                    x: { grid: { display: false }, border: { display: false }, ticks: { maxRotation: 0, autoSkip: true } },
                    y: { min: 0, max: 100, ticks: { stepSize: 20, callback: value => percent(value) }, grid: { color: gridColor }, border: { display: false } }
                }
            }
        });
    }

    const scoreCanvas = document.getElementById('analytics-score-bands');
    if (scoreCanvas && data.scoreBands?.counts?.some(count => count > 0)) {
        const total = data.scoreBands.counts.reduce((sum, count) => sum + Number(count || 0), 0);
        const centerText = {
            id: 'analyticsScoreBandCenter',
            afterDraw(chart) {
                const area = chart.chartArea;
                if (!area) return;
                const ctx = chart.ctx;
                const x = (area.left + area.right) / 2;
                const y = (area.top + area.bottom) / 2;
                ctx.save();
                ctx.textAlign = 'center';
                ctx.textBaseline = 'middle';
                ctx.fillStyle = '#172033';
                ctx.font = '700 21px Vazirmatn';
                ctx.fillText(faNumber.format(total), x, y - 7);
                ctx.fillStyle = '#667085';
                ctx.font = '11px Vazirmatn';
                ctx.fillText('نتیجه', x, y + 15);
                ctx.restore();
            }
        };
        new Chart(scoreCanvas, {
            type: 'doughnut',
            plugins: [centerText],
            data: {
                labels: data.scoreBands.labels,
                datasets: [{ data: data.scoreBands.counts, backgroundColor: ['#6557d9', '#27b69e', '#4f8fe8', '#f1a24d'], borderWidth: 0, spacing: 3, borderRadius: 4, hoverOffset: 4 }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '72%',
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        rtl: true,
                        textDirection: 'rtl',
                        callbacks: {
                            label: context => ` ${context.label}: ${faNumber.format(context.raw)} (${percent(total ? context.raw / total * 100 : 0)})`
                        }
                    }
                }
            }
        });
    }

    const shorten = (value, max = 27) => {
        const chars = Array.from(String(value ?? ''));
        return chars.length > max ? `${chars.slice(0, max - 1).join('')}…` : chars.join('');
    };

    const buildComparison = (canvasId, series, afterLabel) => {
        const canvas = document.getElementById(canvasId);
        if (!canvas || !series?.labels?.length) return;
        new Chart(canvas, {
            type: 'bar',
            data: {
                labels: series.labels,
                datasets: [{
                    label: 'میانگین درصد',
                    data: series.averages,
                    backgroundColor: ['#6557d9', '#27b69e', '#4f8fe8', '#f1a24d', '#db5a9b', '#258c9b', '#8666d8', '#5b6b83'],
                    borderRadius: 7,
                    borderSkipped: false,
                    maxBarThickness: 27
                }]
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        rtl: true,
                        textDirection: 'rtl',
                        callbacks: {
                            title: items => items.length ? series.labels[items[0].dataIndex] : '',
                            label: context => ` میانگین: ${percent(context.parsed.x)}`,
                            afterLabel
                        }
                    }
                },
                scales: {
                    x: { min: 0, max: 100, ticks: { stepSize: 20, callback: value => percent(value) }, grid: { color: gridColor }, border: { display: false } },
                    y: { position: 'right', grid: { display: false }, border: { display: false }, ticks: { callback: (value, index) => shorten(series.labels[index] ?? value) } }
                }
            }
        });
    };

    buildComparison('analytics-class-comparison', data.classes, context => {
        const index = context.dataIndex;
        return [`تعداد نتایج: ${faNumber.format(data.classes.counts[index] || 0)}`, `دانش‌آموزان: ${faNumber.format(data.classes.students[index] || 0)}`];
    });
    buildComparison('analytics-exam-comparison', data.exams, context => `تعداد نتایج: ${faNumber.format(data.exams.counts[context.dataIndex] || 0)}`);
})();
