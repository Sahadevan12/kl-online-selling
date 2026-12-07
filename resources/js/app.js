import './bootstrap';
import Chart from 'chart.js/auto';
import { fullSetEntry, setScan, singleEntry, ticketPhoto, ticketScanner } from './scanner';

/*
 * Charts follow the data-viz reference palette (validated light mode):
 * series 1 blue #2a78d6, series 2 orange #eb6834, neutral #c3c2b7 for
 * "not decided yet". Thin bars with 4px rounded data ends, a 2px surface
 * gap between stacked segments, recessive grid, one y-axis.
 */
const SURFACE = '#ffffff';
const INK = '#52514e';
const GRID = '#ecebe8';
const BLUE = '#2a78d6';
const ORANGE = '#eb6834';
const NEUTRAL = '#c3c2b7';

const inr = new Intl.NumberFormat('en-IN', { style: 'currency', currency: 'INR', maximumFractionDigits: 0 });
const inrCompact = (v) => {
    if (v >= 1e7) return '₹' + (v / 1e7).toFixed(1).replace(/\.0$/, '') + 'Cr';
    if (v >= 1e5) return '₹' + (v / 1e5).toFixed(1).replace(/\.0$/, '') + 'L';
    if (v >= 1e3) return '₹' + (v / 1e3).toFixed(1).replace(/\.0$/, '') + 'k';
    return '₹' + v;
};
const num = new Intl.NumberFormat('en-IN');

Chart.defaults.font.family = 'Figtree, ui-sans-serif, system-ui, sans-serif';
Chart.defaults.color = INK;

const baseScales = (yTick) => ({
    x: { grid: { display: false }, border: { display: false }, ticks: { color: INK } },
    y: {
        beginAtZero: true,
        border: { display: false },
        grid: { color: GRID, drawTicks: false },
        ticks: { color: INK, padding: 8, maxTicksLimit: 5, callback: yTick },
    },
});

const tooltip = {
    backgroundColor: '#0b0b0b',
    padding: 10,
    cornerRadius: 8,
    displayColors: true,
    boxPadding: 4,
};

const builders = {
    /** One series: ₹ sales per day. Title names it, so no legend. */
    dailySales(data) {
        return {
            type: 'bar',
            data: {
                labels: data.map((d) => d.label),
                datasets: [{
                    label: 'Sales',
                    data: data.map((d) => d.amount),
                    backgroundColor: BLUE,
                    hoverBackgroundColor: '#256abf',
                    borderRadius: { topLeft: 4, topRight: 4 },
                    borderSkipped: 'bottom',
                    maxBarThickness: 32,
                }],
            },
            options: {
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        ...tooltip,
                        displayColors: false,
                        callbacks: {
                            title: (items) => data[items[0].dataIndex].date,
                            label: (item) => {
                                const d = data[item.dataIndex];
                                return [inr.format(d.amount), `${num.format(d.tickets)} tickets · ${num.format(d.sales)} sales`];
                            },
                        },
                    },
                },
                scales: baseScales((v) => inrCompact(v)),
            },
        };
    },

    /** Stacked per draw: sold / unsold / still on sale. Legend + tooltip. */
    soldUnsold(data) {
        const series = [
            { key: 'sold', label: 'Sold', color: BLUE },
            { key: 'unsold', label: 'Unsold', color: ORANGE },
            { key: 'open', label: 'Still on sale', color: NEUTRAL },
        ];

        return {
            type: 'bar',
            data: {
                labels: data.map((d) => d.label),
                datasets: series.map((s, i) => ({
                    label: s.label,
                    data: data.map((d) => d[s.key]),
                    backgroundColor: s.color,
                    borderColor: SURFACE,
                    borderWidth: { top: 2 },
                    borderSkipped: 'bottom',
                    // Round only the topmost visible segment's data end.
                    borderRadius: (ctx) => {
                        const d = data[ctx.dataIndex];
                        if (!d) return 0;
                        const keys = series.map((x) => x.key);
                        const top = [...keys].reverse().find((k) => d[k] > 0);
                        return top === s.key ? { topLeft: 4, topRight: 4 } : 0;
                    },
                    maxBarThickness: 32,
                    stack: 'tickets',
                })),
            },
            options: {
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { position: 'top', align: 'start', labels: { usePointStyle: true, pointStyle: 'rectRounded', boxWidth: 10, color: INK } },
                    tooltip: {
                        ...tooltip,
                        callbacks: {
                            title: (items) => `${data[items[0].dataIndex].draw_number} · ${data[items[0].dataIndex].date} (${data[items[0].dataIndex].status})`,
                            label: (item) => ` ${item.dataset.label}: ${num.format(item.raw)} tickets`,
                        },
                    },
                },
                scales: (() => {
                    const s = baseScales((v) => num.format(v));
                    s.x.stacked = true;
                    s.y.stacked = true;
                    return s;
                })(),
            },
        };
    },
};

document.addEventListener('alpine:init', () => {
    window.Alpine.data('ticketScanner', ticketScanner);
    window.Alpine.data('ticketPhoto', ticketPhoto);
    window.Alpine.data('singleEntry', singleEntry);
    window.Alpine.data('setScan', setScan);
    window.Alpine.data('fullSetEntry', fullSetEntry);
    window.Alpine.data('luckyChart', (kind, data) => ({
        chart: null,
        init() {
            this.chart = new Chart(this.$refs.canvas, builders[kind](data));
        },
        destroy() {
            this.chart?.destroy();
        },
    }));
});
