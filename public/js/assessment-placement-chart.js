/**
 * Grafik garis perkembangan skor Tes Awal siswa (Chart.js 4.6.2).
 * Data dikirim lewat <script type="application/json" id="placement-history-chart-data">.
 */
(function (root) {
    var PALETTE = ['#007bff', '#28a745', '#fd7e14', '#6f42c1', '#17a2b8'];

    function toNumber(value) {
        if (value === null || value === undefined || value === '') {
            return null;
        }
        var num = Number(value);
        return Number.isFinite(num) ? num : null;
    }

    function buildPlacementChartConfig(payload) {
        var rows = Array.isArray(payload && payload.rows) ? payload.rows : [];
        var sections = Array.isArray(payload && payload.sections) ? payload.sections : [];
        var labels = rows.map(function (row, idx) {
            return '#' + (row.number || idx + 1) + ' (' + (row.short_date || '-') + ')';
        });

        var datasets = [];
        var overallData = rows.map(function (row) { return toNumber(row.overall); });
        if (overallData.some(function (v) { return v !== null; })) {
            datasets.push({
                label: 'Overall',
                data: overallData,
                borderColor: PALETTE[0],
                backgroundColor: PALETTE[0],
                tension: 0.2,
                spanGaps: true,
                borderWidth: 2.5
            });
        }

        sections.forEach(function (sec, idx) {
            var data = rows.map(function (row) {
                return toNumber(row.estimated && row.estimated[sec.code]);
            });
            if (!data.some(function (v) { return v !== null; })) {
                return;
            }
            var color = PALETTE[(idx + 1) % PALETTE.length];
            datasets.push({
                label: sec.label || sec.code,
                data: data,
                borderColor: color,
                backgroundColor: color,
                tension: 0.2,
                spanGaps: true,
                borderWidth: 2,
                borderDash: datasets.length > 0 ? [4, 3] : []
            });
        });

        return {
            type: 'line',
            data: {
                labels: labels,
                datasets: datasets
            },
            options: {
                responsive: true,
                maintainAspectRatio: true,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { position: 'bottom' }
                },
                scales: {
                    y: { beginAtZero: false }
                }
            }
        };
    }

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = { buildPlacementChartConfig: buildPlacementChartConfig };
        return;
    }

    if (typeof document === 'undefined') {
        return;
    }

    var canvas = document.getElementById('placement-history-chart');
    var dataEl = document.getElementById('placement-history-chart-data');
    if (!canvas || !dataEl || typeof root.Chart !== 'function') {
        return;
    }

    var payload;
    try {
        payload = JSON.parse(dataEl.textContent || '{}');
    } catch (e) {
        return;
    }

    var config = buildPlacementChartConfig(payload);
    if (!config.data.datasets.length) {
        canvas.style.display = 'none';
        return;
    }

    new root.Chart(canvas.getContext('2d'), config);
})(typeof window !== 'undefined' ? window : globalThis);
