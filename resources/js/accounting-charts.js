/**
 * Accounting charts — ApexCharts integration.
 *
 * Exposes a minimal global API (`window.AccountingCharts`) used by the
 * `<x-chart.line>` and `<x-chart.donut>` Blade components on the
 * accounting module dashboard and reports pages.
 *
 * Design constraints:
 *  - Vanilla JS (no Vue/React wrapper)
 *  - Survives Livewire 3 morphdom — every mount tears down a previous
 *    instance bound to the same DOM id before creating a new one
 *  - Loaded only on accounting pages via the Vite chunk-split entry
 *  - Hidden `<table>` fallback inside each Blade component handles
 *    screen readers + no-JS users (the JS just paints over a working
 *    semantic data table — see feedback_vite_lazy_assets_brittle.md)
 */

import ApexCharts from 'apexcharts';

const registry = new Map();

const INCOME_COLOR = '#10b981'; // emerald-500
const EXPENSE_COLOR = '#ef4444'; // red-500

/**
 * Read a CSS custom property at runtime, falling back to a hard-coded value.
 * Charts run inside the admin theme — when a theme token is available we
 * prefer it; otherwise we use the design-system defaults.
 */
const resolveColor = (varName, fallback) => {
    if (typeof window === 'undefined' || typeof document === 'undefined') {
        return fallback;
    }

    const value = getComputedStyle(document.documentElement).getPropertyValue(varName).trim();
    return value || fallback;
};

const baseChartOptions = (height) => ({
    chart: {
        height,
        fontFamily: 'inherit',
        toolbar: {
            show: true,
            tools: {
                download: true,
                selection: false,
                zoom: true,
                zoomin: true,
                zoomout: true,
                pan: true,
                reset: true,
            },
        },
        animations: {
            enabled: true,
            speed: 300,
        },
        background: 'transparent',
    },
    grid: {
        borderColor: resolveColor('--color-border', '#e5e7eb'),
        strokeDashArray: 4,
    },
    tooltip: {
        theme: 'light',
        shared: true,
    },
    noData: {
        text: 'No data available',
        align: 'center',
        verticalAlign: 'middle',
        style: {
            color: resolveColor('--color-text-muted', '#6b7280'),
            fontSize: '13px',
        },
    },
});

/**
 * Destroy any existing chart bound to this element id. Safe to call
 * repeatedly — used both as the public `destroy()` API and internally
 * before every mount to keep Livewire morphdom from leaving zombies.
 */
function destroy(elId) {
    const existing = registry.get(elId);
    if (existing) {
        try {
            existing.destroy();
        } catch (err) {
            // Chart was already destroyed by morphdom — ignore.
        }
        registry.delete(elId);
    }
}

/**
 * Build the ApexCharts options object for a line chart.
 * Data shape: { categories: [...], income: [...], expense: [...] }
 */
function lineOptions(data, height) {
    const incomeColor = resolveColor('--color-success', INCOME_COLOR);
    const expenseColor = resolveColor('--color-danger', EXPENSE_COLOR);

    return {
        ...baseChartOptions(height),
        chart: {
            ...baseChartOptions(height).chart,
            type: 'line',
            zoom: { enabled: true, type: 'x', autoScaleYaxis: true },
        },
        series: [
            { name: 'Income', data: Array.isArray(data?.income) ? data.income : [] },
            { name: 'Expense', data: Array.isArray(data?.expense) ? data.expense : [] },
        ],
        colors: [incomeColor, expenseColor],
        stroke: {
            curve: 'smooth',
            width: 3,
        },
        markers: {
            size: 4,
            strokeWidth: 2,
            hover: { sizeOffset: 2 },
        },
        xaxis: {
            categories: Array.isArray(data?.categories) ? data.categories : [],
            labels: {
                style: { colors: resolveColor('--color-text-muted', '#6b7280') },
            },
            axisBorder: { color: resolveColor('--color-border', '#e5e7eb') },
            axisTicks: { color: resolveColor('--color-border', '#e5e7eb') },
        },
        yaxis: {
            labels: {
                style: { colors: resolveColor('--color-text-muted', '#6b7280') },
                formatter: (value) => {
                    if (typeof value !== 'number' || !Number.isFinite(value)) {
                        return value;
                    }
                    return new Intl.NumberFormat('en-IN').format(Math.round(value));
                },
            },
        },
        legend: {
            position: 'top',
            horizontalAlign: 'right',
            labels: { colors: resolveColor('--color-text', '#111827') },
        },
        responsive: [
            {
                breakpoint: 640,
                options: {
                    chart: { height: Math.max(220, height - 40) },
                    legend: { position: 'bottom', horizontalAlign: 'center' },
                },
            },
        ],
    };
}

/**
 * Build the ApexCharts options object for a donut chart.
 * Data shape: { labels: [...], series: [...], colors: [...] }
 */
function donutOptions(data, height) {
    const labels = Array.isArray(data?.labels) ? data.labels : [];
    const series = Array.isArray(data?.series) ? data.series : [];
    const colors = Array.isArray(data?.colors) && data.colors.length > 0 ? data.colors : undefined;

    return {
        ...baseChartOptions(height),
        chart: {
            ...baseChartOptions(height).chart,
            type: 'donut',
        },
        series,
        labels,
        ...(colors ? { colors } : {}),
        dataLabels: {
            enabled: true,
            formatter: (val) => `${Number(val).toFixed(1)}%`,
        },
        legend: {
            position: 'bottom',
            horizontalAlign: 'center',
            labels: { colors: resolveColor('--color-text', '#111827') },
            itemMargin: { horizontal: 8, vertical: 4 },
        },
        stroke: { width: 2, colors: [resolveColor('--color-bg', '#ffffff')] },
        plotOptions: {
            pie: {
                donut: {
                    size: '62%',
                    labels: {
                        show: true,
                        total: {
                            show: true,
                            showAlways: false,
                            label: 'Total',
                            color: resolveColor('--color-text-muted', '#6b7280'),
                            formatter: (w) => {
                                const total = w.globals.seriesTotals.reduce((a, b) => a + b, 0);
                                return new Intl.NumberFormat('en-IN').format(Math.round(total));
                            },
                        },
                    },
                },
            },
        },
        tooltip: {
            ...baseChartOptions(height).tooltip,
            y: {
                formatter: (value) => new Intl.NumberFormat('en-IN').format(Math.round(value)),
            },
        },
        responsive: [
            {
                breakpoint: 640,
                options: {
                    chart: { height: Math.max(220, height - 40) },
                    legend: { position: 'bottom' },
                },
            },
        ],
    };
}

/**
 * Internal mount helper — destroys any existing chart bound to `elId`,
 * looks up the DOM node, builds options, renders. Returns the chart
 * instance or null if the target element is not in the DOM.
 */
function mount(elId, options) {
    const el = typeof elId === 'string' ? document.getElementById(elId) : null;
    if (!el) {
        return null;
    }

    // Tear down any previous chart attached to the same id — Livewire
    // morphdom can re-execute the inline script that calls mountLine/mountDonut.
    destroy(elId);

    // Capture the resolved id so chart.events.mounted can identify itself
    // even if the caller passed something unusual.
    const targetId = el.id || elId;

    const merged = {
        ...options,
        chart: {
            ...options.chart,
            events: {
                ...(options.chart?.events ?? {}),
                mounted: function () {
                    // If the DOM node has been replaced (morphdom) and the
                    // node we rendered into is now detached, clean ourselves
                    // up so the next mount has a fresh slate.
                    const stillMounted = document.getElementById(targetId);
                    if (!stillMounted || !stillMounted.isConnected) {
                        destroy(targetId);
                    }
                },
            },
        },
    };

    const chart = new ApexCharts(el, merged);
    chart.render();
    registry.set(targetId, chart);
    return chart;
}

function mountLine(elId, data, opts = {}) {
    const height = Number.isFinite(opts.height) ? opts.height : 280;
    return mount(elId, lineOptions(data, height));
}

function mountDonut(elId, data, opts = {}) {
    const height = Number.isFinite(opts.height) ? opts.height : 280;
    return mount(elId, donutOptions(data, height));
}

/**
 * Update an existing chart's data in place. If the chart has been
 * destroyed by morphdom, the caller should re-mount instead.
 */
function update(elId, data) {
    const chart = registry.get(elId);
    if (!chart) {
        return false;
    }

    if (Array.isArray(data?.series) && Array.isArray(data?.labels)) {
        // Donut shape
        chart.updateOptions({ labels: data.labels, ...(data.colors ? { colors: data.colors } : {}) }, false, false);
        chart.updateSeries(data.series, true);
        return true;
    }

    if (Array.isArray(data?.categories)) {
        // Line shape
        chart.updateOptions({ xaxis: { categories: data.categories } }, false, false);
        chart.updateSeries(
            [
                { name: 'Income', data: Array.isArray(data?.income) ? data.income : [] },
                { name: 'Expense', data: Array.isArray(data?.expense) ? data.expense : [] },
            ],
            true,
        );
        return true;
    }

    return false;
}

window.AccountingCharts = {
    mountLine,
    mountDonut,
    update,
    destroy,
    // Exposed for testing / debugging — not part of the documented surface.
    _registry: registry,
};

export { mountLine, mountDonut, update, destroy };
