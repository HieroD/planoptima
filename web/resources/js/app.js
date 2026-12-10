import Alpine from 'alpinejs';
import Chart from 'chart.js/auto';

window.Alpine = Alpine;
window.Chart = Chart;

const colors = {
    ink: '#17324d',
    muted: '#5b7a94',
    brand: '#4893c6',
    line: '#b7d7ea',
    brandStrong: '#35779f',
    brandMid: '#8dbedc',
};

const formatDate = (value) =>
    new Intl.DateTimeFormat('id-ID', {
        day: '2-digit',
        month: 'short',
        year: 'numeric',
    }).format(new Date(value));

const compactNumber = (value) => {
    const number = Number(value);

    if (!Number.isFinite(number)) {
        return '';
    }

    if (Math.abs(number) >= 1_000_000) {
        return `${(number / 1_000_000).toLocaleString('id-ID', { maximumFractionDigits: 1 })} jt`;
    }

    if (Math.abs(number) >= 1_000) {
        return `${(number / 1_000).toLocaleString('id-ID', { maximumFractionDigits: 0 })} rb`;
    }

    return number.toLocaleString('id-ID', { maximumFractionDigits: 0 });
};

Alpine.data('trendChart', (config = {}) => {
    let chart = null;
    let abortController = null;

    return {
        weeks: Number(config.initial?.weeks || 12),
        loading: false,
        error: null,
        payload: config.initial || {},
        endpoint: config.endpoint || '',

        init() {
            this.$nextTick(() => this.render());
        },

        destroy() {
            abortController?.abort();
            chart?.destroy();
            chart = null;
        },

        setWeeks(weeks) {
            if (this.loading || this.weeks === weeks) {
                return;
            }

            this.weeks = weeks;
            this.loading = true;
            this.error = null;
            abortController?.abort();
            abortController = new AbortController();

            fetch(`${this.endpoint}?weeks=${weeks}`, {
                headers: { Accept: 'application/json' },
                signal: abortController.signal,
            })
                .then(async (response) => {
                    if (! response.ok) {
                        const body = await response.json().catch(() => ({}));
                        throw new Error(body.message || 'Tidak dapat memuat data tren.');
                    }

                    return response.json();
                })
                .then((data) => {
                    this.payload = data;
                    this.$nextTick(() => this.render());
                })
                .catch((error) => {
                    if (error.name !== 'AbortError') {
                        this.error = error.message;
                    }
                })
                .finally(() => {
                    this.loading = false;
                });
        },

        render() {
            const canvas = this.$refs.canvas;

            if (! canvas) {
                return;
            }

            const data = JSON.parse(JSON.stringify(this.payload || {}));
            const dates = data.dates ?? [];
            const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

            const datasets = [
                {
                    label: 'Batas bawah',
                    data: data.lower ?? [],
                    borderColor: 'transparent',
                    backgroundColor: 'transparent',
                    pointRadius: 0,
                    fill: false,
                    spanGaps: false,
                },
                {
                    label: 'Rentang perkiraan',
                    data: data.upper ?? [],
                    borderColor: 'transparent',
                    backgroundColor: 'rgba(183, 215, 234, 0.45)',
                    pointRadius: 0,
                    fill: '-1',
                },
                {
                    label: 'Perkiraan',
                    data: data.forecast ?? [],
                    borderColor: colors.brand,
                    backgroundColor: colors.brand,
                    borderWidth: 2,
                    pointRadius: 0,
                    pointHoverRadius: 3,
                    tension: 0.35,
                    spanGaps: true,
                },
                {
                    label: 'Aktual',
                    data: data.actual ?? [],
                    borderColor: colors.ink,
                    backgroundColor: colors.ink,
                    borderWidth: 2,
                    pointRadius: 0,
                    pointHoverRadius: 3,
                    tension: 0.35,
                    spanGaps: true,
                },
            ];

            if (chart) {
                chart.data.labels = dates;
                datasets.forEach((dataset, index) => {
                    chart.data.datasets[index].data = dataset.data;
                });
                chart.update();

                return;
            }

            chart = new Chart(canvas.getContext('2d'), {
                type: 'line',
                data: {
                    labels: dates,
                    datasets,
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    animation: { duration: reducedMotion ? 0 : 350 },
                    interaction: { mode: 'index', intersect: false },
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            backgroundColor: colors.ink,
                            titleColor: '#ffffff',
                            bodyColor: '#ffffff',
                            padding: 10,
                            cornerRadius: 8,
                            displayColors: true,
                            callbacks: {
                                title: (items) => (items[0]?.label ? formatDate(items[0].label) : ''),
                                label: (item) => {
                                    if (item.raw === null || item.raw === undefined) {
                                        return null;
                                    }

                                    return `${item.dataset.label}: ${compactNumber(item.raw)} unit`;
                                },
                            },
                        },
                    },
                    scales: {
                        x: {
                            grid: { display: false },
                            border: { display: false },
                            ticks: {
                                color: colors.muted,
                                font: { family: 'Inter', size: 10 },
                                autoSkip: false,
                                maxRotation: 0,
                                callback: (value, index) => (index % 7 === 0 ? `M${Math.floor(index / 7) + 1}` : ''),
                            },
                        },
                        y: {
                            grid: { color: colors.line },
                            border: { display: false },
                            beginAtZero: true,
                            ticks: {
                                color: colors.muted,
                                font: { family: 'Inter', size: 10 },
                                maxTicksLimit: 5,
                                callback: (value) => compactNumber(value),
                            },
                        },
                    },
                },
            });
        },
    };
});

// Static payload chart: data is rendered server-side from forecastMetrics,
// so there is no fetch/toggle/endpoint here (unlike trendChart above).
Alpine.data('forecastChart', (config = {}) => {
    let chart = null;
    const payload = config.payload || {};

    return {
        payload,

        init() {
            this.$nextTick(() => this.render());
        },

        destroy() {
            chart?.destroy();
            chart = null;
        },

        render() {
            const canvas = this.$refs.canvas;

            if (! canvas) {
                return;
            }

            const data = JSON.parse(JSON.stringify(this.payload || {}));
            const labels = data.labels ?? [];
            const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

            const datasets = [
                {
                    label: 'Aktual',
                    data: data.actual ?? [],
                    borderColor: colors.ink,
                    backgroundColor: colors.ink,
                    borderWidth: 2,
                    pointRadius: 0,
                    pointHoverRadius: 3,
                    tension: 0.35,
                    spanGaps: true,
                },
                {
                    label: 'ARIMA',
                    data: data.y_arima ?? [],
                    borderColor: colors.brandStrong,
                    backgroundColor: colors.brandStrong,
                    borderWidth: 2,
                    pointRadius: 0,
                    pointHoverRadius: 3,
                    tension: 0.35,
                    spanGaps: true,
                },
                {
                    label: 'LSTM',
                    data: data.y_lstm ?? [],
                    borderColor: colors.brandMid,
                    backgroundColor: colors.brandMid,
                    borderWidth: 2,
                    pointRadius: 0,
                    pointHoverRadius: 3,
                    tension: 0.35,
                    spanGaps: true,
                },
                {
                    label: 'Ensemble',
                    data: data.y_ensemble ?? [],
                    borderColor: colors.brand,
                    backgroundColor: colors.brand,
                    borderWidth: 2,
                    pointRadius: 0,
                    pointHoverRadius: 3,
                    tension: 0.35,
                    spanGaps: true,
                },
            ];

            if (chart) {
                chart.data.labels = labels;
                datasets.forEach((dataset, index) => {
                    chart.data.datasets[index].data = dataset.data;
                });
                chart.update();

                return;
            }

            chart = new Chart(canvas.getContext('2d'), {
                type: 'line',
                data: {
                    labels,
                    datasets,
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    animation: { duration: reducedMotion ? 0 : 350 },
                    interaction: { mode: 'index', intersect: false },
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            backgroundColor: colors.ink,
                            titleColor: '#ffffff',
                            bodyColor: '#ffffff',
                            padding: 10,
                            cornerRadius: 8,
                            displayColors: true,
                            callbacks: {
                                title: (items) => (items[0]?.label ? formatDate(items[0].label) : ''),
                                label: (item) => {
                                    if (item.raw === null || item.raw === undefined) {
                                        return null;
                                    }

                                    return `${item.dataset.label}: ${compactNumber(item.raw)} unit`;
                                },
                            },
                        },
                    },
                    scales: {
                        x: {
                            grid: { display: false },
                            border: { display: false },
                            ticks: {
                                color: colors.muted,
                                font: { family: 'Inter', size: 10 },
                            },
                        },
                        y: {
                            grid: { color: colors.line },
                            border: { display: false },
                            beginAtZero: true,
                            ticks: {
                                color: colors.muted,
                                font: { family: 'Inter', size: 10 },
                                maxTicksLimit: 5,
                                callback: (value) => compactNumber(value),
                            },
                        },
                    },
                },
            });
        },
    };
});

Alpine.data('staffingChart', (config = {}) => {
    let chart = null;
    const payload = config.payload || {};

    return {
        payload,

        init() {
            this.$nextTick(() => this.render());
        },

        destroy() {
            chart?.destroy();
            chart = null;
        },

        render() {
            const canvas = this.$refs.canvas;

            if (! canvas) {
                return;
            }

            const data = JSON.parse(JSON.stringify(this.payload || {}));
            const labels = data.labels ?? [];
            const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

            const datasets = [
                {
                    label: 'Pekerja',
                    data: data.xl ?? [],
                    backgroundColor: colors.brand,
                    borderRadius: 6,
                    maxBarThickness: 28,
                },
                {
                    label: 'Mesin',
                    data: data.xm ?? [],
                    backgroundColor: colors.brandStrong,
                    borderRadius: 6,
                    maxBarThickness: 28,
                },
            ];

            if (chart) {
                chart.data.labels = labels;
                datasets.forEach((dataset, index) => {
                    chart.data.datasets[index].data = dataset.data;
                });
                chart.update();

                return;
            }

            chart = new Chart(canvas.getContext('2d'), {
                type: 'bar',
                data: {
                    labels,
                    datasets,
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    animation: { duration: reducedMotion ? 0 : 350 },
                    interaction: { mode: 'index', intersect: false },
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            backgroundColor: colors.ink,
                            titleColor: '#ffffff',
                            bodyColor: '#ffffff',
                            padding: 10,
                            cornerRadius: 8,
                            displayColors: true,
                            callbacks: {
                                title: (items) => (items[0]?.label ? `Stasiun ${items[0].label}` : ''),
                                label: (item) => {
                                    if (item.raw === null || item.raw === undefined) {
                                        return null;
                                    }

                                    return `${item.dataset.label}: ${compactNumber(item.raw)}`;
                                },
                            },
                        },
                    },
                    scales: {
                        x: {
                            grid: { display: false },
                            border: { display: false },
                            ticks: {
                                color: colors.muted,
                                font: { family: 'Inter', size: 10 },
                            },
                        },
                        y: {
                            grid: { color: colors.line },
                            border: { display: false },
                            beginAtZero: true,
                            ticks: {
                                color: colors.muted,
                                font: { family: 'Inter', size: 10 },
                                maxTicksLimit: 5,
                                stepSize: 1,
                                callback: (value) => compactNumber(value),
                            },
                        },
                    },
                },
            });
        },
    };
});

// Static payload bar chart: data is rendered server-side from activity_logs
// (unlike trendChart above, which fetches a weekly endpoint).
Alpine.data('activityTrend', (config = {}) => {
    let chart = null;
    const payload = config.payload || {};

    return {
        payload,

        init() {
            this.$nextTick(() => this.render());
        },

        destroy() {
            chart?.destroy();
            chart = null;
        },

        render() {
            const canvas = this.$refs.canvas;

            if (! canvas) {
                return;
            }

            const data = JSON.parse(JSON.stringify(this.payload || {}));
            const labels = data.labels ?? [];
            const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

            if (chart) {
                chart.data.labels = labels;
                chart.data.datasets[0].data = data.counts ?? [];
                chart.update();

                return;
            }

            chart = new Chart(canvas.getContext('2d'), {
                type: 'bar',
                data: {
                    labels,
                    datasets: [
                        {
                            label: 'Aktivitas',
                            data: data.counts ?? [],
                            backgroundColor: colors.brand,
                            borderRadius: 6,
                            maxBarThickness: 28,
                        },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    animation: { duration: reducedMotion ? 0 : 350 },
                    interaction: { mode: 'index', intersect: false },
                    plugins: {
                        legend: { display: false },
                        tooltip: {
                            backgroundColor: colors.ink,
                            titleColor: '#ffffff',
                            bodyColor: '#ffffff',
                            padding: 10,
                            cornerRadius: 8,
                            displayColors: true,
                            callbacks: {
                                title: (items) => (items[0]?.label ? formatDate(items[0].label) : ''),
                                label: (item) => `${item.dataset.label}: ${compactNumber(item.raw)} aktivitas`,
                            },
                        },
                    },
                    scales: {
                        x: {
                            grid: { display: false },
                            border: { display: false },
                            ticks: {
                                color: colors.muted,
                                font: { family: 'Inter', size: 10 },
                            },
                        },
                        y: {
                            grid: { color: colors.line },
                            border: { display: false },
                            beginAtZero: true,
                            ticks: {
                                color: colors.muted,
                                font: { family: 'Inter', size: 10 },
                                maxTicksLimit: 5,
                                stepSize: 1,
                                callback: (value) => compactNumber(value),
                            },
                        },
                    },
                },
            });
        },
    };
});

Alpine.start();
