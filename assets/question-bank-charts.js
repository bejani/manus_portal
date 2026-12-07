(function () {
    'use strict';

    var dataNode = document.getElementById('question-bank-chart-data');
    if (!dataNode || typeof window.Chart === 'undefined') return;

    var data;
    try {
        data = JSON.parse(dataNode.textContent || '{}');
    } catch (error) {
        console.error('Question-bank chart data could not be parsed.', error);
        return;
    }

    var palette = {
        purple: '#7653d6',
        blue: '#3788d8',
        teal: '#27a99a',
        orange: '#e99a3b',
        red: '#df6671',
        gray: '#a4adbd'
    };
    var colors = [palette.purple, palette.blue, palette.teal, palette.orange, palette.red, palette.gray];
    var numberFormat = new Intl.NumberFormat('fa-IR');

    Chart.defaults.font.family = 'Vazirmatn, Tahoma, sans-serif';
    Chart.defaults.color = '#68738a';
    Chart.defaults.plugins.legend.labels.usePointStyle = true;
    Chart.defaults.plugins.legend.labels.pointStyle = 'circle';

    function countTooltip(context) {
        var value = context.parsed;
        if (typeof value === 'object' && value !== null) value = value.x !== undefined ? value.x : value.y;
        return ' ' + numberFormat.format(Number(value || 0)) + ' سؤال';
    }

    var typeCanvas = document.getElementById('question-bank-type-chart');
    if (typeCanvas) {
        new Chart(typeCanvas, {
            type: 'doughnut',
            data: {
                labels: data.types.labels,
                datasets: [{
                    data: data.types.values,
                    backgroundColor: colors.slice(0, data.types.labels.length),
                    borderColor: '#ffffff',
                    borderWidth: 3,
                    hoverOffset: 7
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '66%',
                plugins: {
                    legend: { position: 'bottom', rtl: true, labels: { padding: 16, textDirection: 'rtl' } },
                    tooltip: { rtl: true, callbacks: { label: countTooltip } }
                }
            }
        });
    }

    var difficultyCanvas = document.getElementById('question-bank-difficulty-chart');
    if (difficultyCanvas) {
        new Chart(difficultyCanvas, {
            type: 'bar',
            data: {
                labels: data.difficulty.labels,
                datasets: [{
                    label: 'تعداد سؤال',
                    data: data.difficulty.values,
                    backgroundColor: [palette.teal, palette.blue, palette.orange],
                    borderRadius: 8,
                    maxBarThickness: 45
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: { rtl: true, callbacks: { label: countTooltip } }
                },
                scales: {
                    x: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: 'rgba(112,122,145,.12)' } },
                    y: { grid: { display: false }, ticks: { textDirection: 'rtl' } }
                }
            }
        });
    }

    var subjectCanvas = document.getElementById('question-bank-subject-chart');
    if (subjectCanvas) {
        new Chart(subjectCanvas, {
            type: 'bar',
            data: {
                labels: data.subjects.labels,
                datasets: [{
                    label: 'تعداد سؤال',
                    data: data.subjects.values,
                    backgroundColor: data.subjects.values.map(function (_, index) { return colors[index % colors.length]; }),
                    borderRadius: 8,
                    maxBarThickness: 25
                }]
            },
            options: {
                indexAxis: 'y',
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: { rtl: true, callbacks: { label: countTooltip } }
                },
                scales: {
                    x: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: 'rgba(112,122,145,.12)' } },
                    y: { grid: { display: false }, ticks: { textDirection: 'rtl', autoSkip: false } }
                }
            }
        });
    }
})();
