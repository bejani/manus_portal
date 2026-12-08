(function () {
    'use strict';

    if (typeof window.Chart === 'undefined') return;

    Chart.defaults.font.family = 'Vazirmatn, Tahoma, sans-serif';
    Chart.defaults.color = '#68738a';
    Chart.defaults.plugins.legend.labels.usePointStyle = true;
    Chart.defaults.plugins.legend.labels.pointStyle = 'circle';

    var numberFormat = new Intl.NumberFormat('fa-IR', { maximumFractionDigits: 1 });
    var colors = {
        purple: '#7653d6',
        blue: '#3788d8',
        teal: '#27a99a',
        orange: '#e99a3b',
        red: '#df6671',
        gray: '#a4adbd'
    };

    function readPayload(id) {
        var node = document.getElementById(id);
        if (!node) return null;
        try {
            return JSON.parse(node.textContent || '{}');
        } catch (error) {
            console.error('Dashboard chart data could not be parsed.', error);
            return null;
        }
    }

    function parsedValue(context) {
        var value = context.parsed;
        if (typeof value === 'object' && value !== null) {
            value = value.x !== undefined ? value.x : value.y;
        }
        return Number(value || 0);
    }

    var student = readPayload('student-dashboard-chart-data');
    if (student) {
        var trendCanvas = document.getElementById('student-score-trend');
        if (trendCanvas) {
            new Chart(trendCanvas, {
                type: 'line',
                data: {
                    labels: student.trend.labels,
                    datasets: [{
                        label: 'درصد نمرهٔ نهایی',
                        data: student.trend.values,
                        borderColor: colors.purple,
                        backgroundColor: 'rgba(118,83,214,.13)',
                        pointBackgroundColor: '#ffffff',
                        pointBorderColor: colors.purple,
                        pointBorderWidth: 2,
                        pointRadius: 4,
                        pointHoverRadius: 6,
                        borderWidth: 3,
                        tension: 0.32,
                        fill: true
                    }]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            rtl: true,
                            callbacks: {
                                label: function (context) { return ' ' + numberFormat.format(parsedValue(context)) + '٪'; }
                            }
                        }
                    },
                    scales: {
                        x: { grid: { display: false }, ticks: { maxRotation: 35, minRotation: 0, autoSkip: true, textDirection: 'rtl' } },
                        y: { min: 0, max: 100, ticks: { callback: function (value) { return numberFormat.format(value) + '٪'; } }, grid: { color: 'rgba(112,122,145,.12)' } }
                    }
                }
            });
        }

        var subjectCanvas = document.getElementById('student-subject-averages');
        if (subjectCanvas) {
            new Chart(subjectCanvas, {
                type: 'bar',
                data: {
                    labels: student.subjects.labels,
                    datasets: [{
                        label: 'میانگین درصد نهایی',
                        data: student.subjects.values,
                        backgroundColor: student.subjects.values.map(function (_, index) {
                            return [colors.teal, colors.blue, colors.purple, colors.orange, colors.red, colors.gray][index % 6];
                        }),
                        borderRadius: 8,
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
                            callbacks: {
                                label: function (context) { return ' میانگین: ' + numberFormat.format(parsedValue(context)) + '٪'; }
                            }
                        }
                    },
                    scales: {
                        x: { min: 0, max: 100, ticks: { callback: function (value) { return numberFormat.format(value) + '٪'; } }, grid: { color: 'rgba(112,122,145,.12)' } },
                        y: { grid: { display: false }, ticks: { textDirection: 'rtl', autoSkip: false } }
                    }
                }
            });
        }
    }

    var teacher = readPayload('teacher-dashboard-chart-data');
    if (teacher) {
        var statusCanvas = document.getElementById('teacher-exam-status');
        if (statusCanvas) {
            new Chart(statusCanvas, {
                type: 'doughnut',
                data: {
                    labels: teacher.status.labels,
                    datasets: [{
                        data: teacher.status.values,
                        backgroundColor: [colors.orange, colors.teal, colors.gray],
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
                        tooltip: { rtl: true, callbacks: { label: function (context) { return ' ' + numberFormat.format(parsedValue(context)) + ' آزمون'; } } }
                    }
                }
            });
        }

        var activityCanvas = document.getElementById('teacher-exam-activity');
        if (activityCanvas) {
            new Chart(activityCanvas, {
                type: 'bar',
                data: {
                    labels: teacher.activity.labels,
                    datasets: [
                        { label: 'تلاش تکمیل‌شده', data: teacher.activity.submitted, backgroundColor: colors.blue, borderRadius: 5, maxBarThickness: 24 },
                        { label: 'تلاش نهایی‌نشده', data: teacher.activity.inProgress, backgroundColor: colors.orange, borderRadius: 5, maxBarThickness: 24 }
                    ]
                },
                options: {
                    indexAxis: 'y',
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { position: 'bottom', rtl: true, labels: { padding: 12, textDirection: 'rtl' } },
                        tooltip: { rtl: true, callbacks: { label: function (context) { return ' ' + context.dataset.label + ': ' + numberFormat.format(parsedValue(context)); } } }
                    },
                    scales: {
                        x: { beginAtZero: true, stacked: true, ticks: { precision: 0 }, grid: { color: 'rgba(112,122,145,.12)' } },
                        y: { stacked: true, grid: { display: false }, ticks: { textDirection: 'rtl', autoSkip: false } }
                    }
                }
            });
        }
    }
})();
