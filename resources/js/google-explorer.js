/*
 * Module 5 (static frontend): Chart.js wrapper for the Google performance pages (Module 11 reuses it on the Monitoring page).
 * Loaded by resources/views/integrations/google/index.blade.php and resources/views/monitoring/index.blade.php. Colours come from the design tokens (CSS variables), so the
 * chart follows the light/dark theme; `update` re-reads them. No network access, no data of its own.
 */
import { Chart, LineController, LineElement, PointElement, LinearScale, CategoryScale, Tooltip, Legend, Filler, BarController, BarElement } from 'chart.js';

Chart.register(LineController, LineElement, PointElement, LinearScale, CategoryScale, Tooltip, Legend, Filler, BarController, BarElement);

const token = (name) => getComputedStyle(document.documentElement).getPropertyValue(name).trim();
const palette = () => ({ action: token('--color-action'), success: token('--color-success'), warning: token('--color-warning'), muted: token('--color-muted'), line: token('--color-border'), surface: token('--color-surface'), text: token('--color-text') });

function build(cfg) {
    const c = palette();
    const colours = [c.action, c.warning, c.success, c.muted];
    const datasets = cfg.datasets.map((d, i) => ({
        type: d.type || cfg.type || 'line',   // Module 11: a dataset may be bars (completed-action markers) inside a line chart
        label: d.label,
        data: d.data,
        yAxisID: d.axis || 'y',
        borderColor: d.compare ? c.muted : colours[d.colour ?? i],
        backgroundColor: d.compare ? 'transparent' : colours[d.colour ?? i],
        borderDash: d.compare ? [6, 4] : [],
        borderWidth: d.compare ? 1.5 : 2.5,
        pointRadius: 0,
        pointHoverRadius: 4,
        tension: 0.3,
        maxBarThickness: 8,
    }));
    const scale = (id, position, title, grid, fmt) => ({
        type: 'linear', position, display: true, title: { display: !!title, text: title, color: c.muted },
        grid: { drawOnChartArea: grid, color: c.line }, border: { color: c.line }, ticks: { color: c.muted, callback: fmt },
        reverse: false, beginAtZero: true,
    });
    const scales = { x: { grid: { display: false }, border: { color: c.line }, ticks: { color: c.muted, maxTicksLimit: 8, autoSkip: true } }, y: scale('y', 'left', cfg.axes?.y, true) };
    if (cfg.axes?.y1) scales.y1 = scale('y1', 'right', cfg.axes.y1, false);
    // Module 11: a hidden axis for marker bars, so they stand at the foot of the chart whatever the other values are.
    if (cfg.axes?.markers) scales.markers = { ...scale('markers', 'right', '', false), display: false, max: cfg.axes.markers };
    return {
        data: { labels: cfg.labels, datasets },
        options: {
            responsive: true, maintainAspectRatio: false, interaction: { mode: 'index', intersect: false }, animation: { duration: 250 },
            plugins: { legend: { labels: { color: c.text, usePointStyle: true, boxWidth: 8 } }, tooltip: { backgroundColor: c.surface, titleColor: c.text, bodyColor: c.text, borderColor: c.line, borderWidth: 1 } },
            scales,
        },
    };
}

window.GoogleCharts = {
    draw(canvas, cfg) {
        const { data, options } = build(cfg);
        return new Chart(canvas, { type: cfg.type || 'line', data, options });
    },
    update(chart, cfg) {
        const { data, options } = build(cfg);
        chart.data = data;
        chart.options = options;
        chart.update();
    },
};
window.__resolveGoogleCharts?.();
