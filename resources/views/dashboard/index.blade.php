@extends('layouts.app')

@section('title', 'Dashboard')
@section('page-title', 'Dashboard')
@section('page-subtitle', 'Main store overview as of ' . now()->format('M j, Y'))

@section('content')
    <div class="asvi-page-header">
        <div>
            <div class="asvi-page-context">Main Store &middot; as of {{ now()->format('M j, Y') }}</div>
            <h2 class="h1 mb-0">Dashboard</h2>
        </div>

        <div class="d-flex flex-wrap gap-2">
            {{-- Only the actions this user can use; restricted ones (e.g. a turned-off module) are not shown. --}}
            @foreach(collect($quickActions)->filter(fn ($action) => $action['allowed'])->values() as $action)
                <a href="{{ $action['url'] }}"
                   class="btn btn-sm {{ $loop->first ? 'btn-asvi-primary' : 'btn-outline-secondary' }}">
                    <i class="bi {{ $action['icon'] }} me-1"></i>{{ $action['label'] }}
                </a>
            @endforeach
        </div>
    </div>

    {{-- Summary Strip --}}
    <div class="d-flex justify-content-end small text-muted mb-1"><span data-live-stamp><i class="bi bi-arrow-repeat me-1"></i>Updates by itself</span></div>
    <div class="asvi-stat-strip mb-3" data-live-refresh="dash-summary">
        <div class="row row-cols-2 row-cols-lg-4 g-0">
            <div class="col border-bottom border-lg-bottom-0 border-end">
                <div class="asvi-stat-cell">
                    <div class="text-muted fw-semibold" style="font-size: var(--asvi-font-label);">Total Items</div>
                    <div class="h3 fw-bold my-1 asvi-num text-start" style="color: var(--asvi-navy);">{{ $summary['total_items'] }}</div>
                    <div class="d-flex flex-wrap gap-3 text-muted" style="font-size: var(--asvi-font-label);">
                        <span><span class="asvi-dot asvi-dot-success me-1"></span>Active: {{ $summary['active_items'] }}</span>
                        <span><span class="asvi-dot asvi-dot-muted me-1"></span>Inactive: {{ $summary['inactive_items'] }}</span>
                    </div>
                </div>
            </div>

            <div class="col border-bottom border-lg-bottom-0 border-lg-end">
                <div class="asvi-stat-cell">
                    <div class="text-muted fw-semibold" style="font-size: var(--asvi-font-label);">Categories</div>
                    <div class="h3 fw-bold my-1 asvi-num text-start" style="color: var(--asvi-navy);">{{ $summary['total_categories'] }}</div>
                    <div class="text-muted" style="font-size: var(--asvi-font-label);">Catalog classifications</div>
                </div>
            </div>

            <div class="col border-end">
                <div class="asvi-stat-cell">
                    <div class="text-muted fw-semibold" style="font-size: var(--asvi-font-label);">Low Stock (Below Minimum)</div>
                    <div class="h3 fw-bold my-1 asvi-num text-start text-warning-emphasis">{{ $summary['low_stock'] }}</div>
                    <div class="text-muted" style="font-size: var(--asvi-font-label);">Active items needing reorder</div>
                </div>
            </div>

            <div class="col">
                <div class="asvi-stat-cell">
                    <div class="text-muted fw-semibold" style="font-size: var(--asvi-font-label);">Out of Stock</div>
                    <div class="h3 fw-bold my-1 asvi-num text-start text-danger">{{ $summary['out_of_stock'] }}</div>
                    <div class="text-muted" style="font-size: var(--asvi-font-label);">Zero available units</div>
                </div>
            </div>
        </div>
    </div>

    {{-- Chart figures, refreshed with the summary --}}
    <div data-live-refresh="dash-chart-data" hidden><script type="application/json" id="dashChartData">@json(['pie' => $pieChart, 'bar' => $barChart, 'hist' => $histogramChart])</script></div>

    {{-- Charts Row --}}
    <div class="row g-3 mb-3">
        <div class="col-12 col-lg-4">
            <div class="asvi-card p-3 h-100 d-flex flex-column">
                <h2 class="h6 fw-bold mb-0">Items by Category</h2>
                <p class="text-muted mb-2" style="font-size: var(--asvi-font-label);">Active catalog items</p>

                @if(array_sum($pieChart['data']) === 0)
                    <div class="flex-grow-1 d-flex align-items-center justify-content-center text-muted small py-5 border rounded bg-light bg-opacity-50">
                        No active items to chart yet.
                    </div>
                @else
                    <div class="position-relative mx-auto" style="height: 200px; width: 100%; max-width: 220px;">
                        <canvas id="itemsPieChart"></canvas>
                    </div>
                    {{-- Legend: name, count and share of every slice (filled in by the script below) --}}
                    <ul class="asvi-pie-legend" id="itemsPieLegend"></ul>
                @endif
            </div>
        </div>

        <div class="col-12 col-lg-4">
            <div class="asvi-card p-3 h-100 d-flex flex-column">
                <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                    <div>
                        <h2 class="h6 fw-bold mb-0">Stock Volume</h2>
                        <p class="text-muted mb-0" style="font-size: var(--asvi-font-label);" id="barChartSubtitle">Total on-hand units by category</p>
                    </div>
                    <div class="btn-group btn-group-sm" role="group" aria-label="Bar chart mode">
                        <button type="button" class="btn btn-outline-secondary active" data-bar-mode="by_category" aria-pressed="true">Category</button>
                        <button type="button" class="btn btn-outline-secondary" data-bar-mode="by_item" aria-pressed="false">Top Items</button>
                    </div>
                </div>

                @if(array_sum($barChart['by_category']['data']) <= 0 && array_sum($barChart['by_item']['data']) <= 0)
                    <div class="flex-grow-1 d-flex align-items-center justify-content-center text-muted small py-5 border rounded bg-light bg-opacity-50 mt-2">
                        No stock balances to chart yet.
                    </div>
                @else
                    <div class="flex-grow-1 position-relative mt-1" style="min-height: 220px;">
                        <canvas id="stockBarChart"></canvas>
                    </div>
                @endif
            </div>
        </div>

        <div class="col-12 col-lg-4">
            <div class="asvi-card p-3 h-100 d-flex flex-column">
                <h2 class="h6 fw-bold mb-0">Stock Level Distribution</h2>
                <p class="text-muted mb-2" style="font-size: var(--asvi-font-label);">Active items by on-hand quantity</p>

                @if(array_sum($histogramChart['data']) === 0)
                    <div class="flex-grow-1 d-flex align-items-center justify-content-center text-muted small py-5 border rounded bg-light bg-opacity-50">
                        No active items to chart yet.
                    </div>
                @else
                    <div class="flex-grow-1 position-relative" style="min-height: 220px;">
                        <canvas id="stockHistogramChart"></canvas>
                    </div>
                @endif
            </div>
        </div>
    </div>

    {{-- Operations Calendar: compact view + full-calendar modal --}}
    @include('dashboard.partials.operations-calendar')
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    // ----- Operations Calendar (full-calendar modal) -----
    const calRoot = document.getElementById('opsCalendarModal');
    const calDataEl = document.getElementById('opsCalData');
    if (calRoot && calDataEl) {
        const calData = JSON.parse(calDataEl.textContent);
        const sideList = calRoot.querySelector('[data-ocal-side="list"]');
        const sideDetail = calRoot.querySelector('[data-ocal-side="detail"]');
        const setText = (key, value) => { calRoot.querySelector(`[data-ocal-d="${key}"]`).textContent = value || '—'; };

        const showDetail = (id) => {
            const ev = calData.events[id];
            if (!ev) return;
            const badge = calRoot.querySelector('[data-ocal-d="badge"]');
            badge.className = `ocal-badge ocal-badge--${ev.k}`;
            badge.textContent = calData.labels[ev.k] || ev.type;
            setText('title', ev.title);
            setText('nameLabel', ev.k === 'delivery' ? 'Supplier' : 'Project');
            setText('name', ev.name);
            setText('type', ev.type);
            setText('status', ev.status);
            setText('dates', ev.dates);
            setText('meta', ev.meta);
            calRoot.querySelectorAll('.ocal-ev.is-selected, .ocal-up.is-selected, .ocal-list-row.is-selected').forEach((el) => el.classList.remove('is-selected'));
            calRoot.querySelectorAll(`[data-ocal-ev="${id}"]`).forEach((el) => el.classList.add('is-selected'));
            sideList.hidden = true;
            sideDetail.hidden = false;
            sideDetail.querySelector('[data-ocal-back]').focus({ preventScroll: true });
            if (window.matchMedia('(max-width: 991.98px)').matches) {
                sideDetail.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        };
        const showList = () => {
            sideDetail.hidden = true;
            sideList.hidden = false;
            calRoot.querySelectorAll('.is-selected').forEach((el) => el.classList.remove('is-selected'));
        };

        calRoot.addEventListener('click', (event) => {
            const evBtn = event.target.closest('[data-ocal-ev]');
            if (evBtn) { showDetail(evBtn.dataset.ocalEv); return; }
            if (event.target.closest('[data-ocal-back]')) { showList(); return; }

            const more = event.target.closest('[data-ocal-more]');
            if (more) { more.closest('.ocal-grid-cell').classList.add('is-expanded'); return; }

            const viewBtn = event.target.closest('[data-ocal-view]');
            if (viewBtn) {
                const view = viewBtn.dataset.ocalView;
                calRoot.querySelectorAll('[data-ocal-view]').forEach((b) => {
                    const on = b === viewBtn;
                    b.classList.toggle('is-active', on);
                    b.setAttribute('aria-selected', on ? 'true' : 'false');
                });
                calRoot.querySelectorAll('[data-ocal-pane]').forEach((pane) => { pane.hidden = pane.dataset.ocalPane !== view; });
                return;
            }

            const filter = event.target.closest('[data-ocal-filter]');
            if (filter) {
                const on = filter.getAttribute('aria-pressed') !== 'true';
                filter.setAttribute('aria-pressed', on ? 'true' : 'false');
                calRoot.classList.toggle(`ocal-hide-${filter.dataset.ocalFilter}`, !on);
            }
        });

        calRoot.addEventListener('hidden.bs.modal', showList);

        // Pollo announces the month when the calendar opens (the bubble also shows on hover).
        const polloWrap = calRoot.querySelector('.ocal-pollo-wrap');
        let polloTimer = null;
        if (polloWrap) {
            calRoot.addEventListener('shown.bs.modal', () => {
                clearTimeout(polloTimer);
                setTimeout(() => polloWrap.classList.add('is-talking'), 450);
                polloTimer = setTimeout(() => polloWrap.classList.remove('is-talking'), 4200);
            });
            calRoot.addEventListener('hidden.bs.modal', () => {
                clearTimeout(polloTimer);
                polloWrap.classList.remove('is-talking');
            });
        }

        // The compact calendar opens the modal with Enter/Space too.
        const mini = document.querySelector('.ocal-mini');
        if (mini) {
            mini.addEventListener('keydown', (event) => {
                if (event.key === 'Enter' || event.key === ' ') {
                    event.preventDefault();
                    window.bootstrap.Modal.getOrCreateInstance(calRoot).show();
                }
            });
        }

        // Prev / Today / Next inside the modal reload the page; open the modal again afterwards.
        if (new URLSearchParams(window.location.search).has('calendar') && window.bootstrap) {
            window.bootstrap.Modal.getOrCreateInstance(calRoot).show();
        }
    }

    if (typeof window.Chart === 'undefined') return;

    // ----- Charts -----
    // One series per chart, so one colour (brand navy) for every bar. Categories with no natural
    // order are shown as ranked horizontal bars (largest first); the stock-level bands keep their order.
    const CHART_INK = '#0B2D50';
    const CHART_TEXT = '#263445';
    const CHART_MUTED = '#5A6B7C';
    const CHART_GRID = '#EAE7DF';
    const fmt = (v) => Number(v || 0).toLocaleString();

    window.Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
    window.Chart.defaults.color = CHART_MUTED;

    // Value printed at the end of each bar (tip for horizontal bars, cap for columns).
    const barValueLabels = {
        id: 'asviBarValues',
        afterDatasetsDraw(chart) {
            const { ctx } = chart;
            const meta = chart.getDatasetMeta(0);
            const horizontal = chart.options.indexAxis === 'y';
            ctx.save();
            ctx.font = `600 11px ${window.Chart.defaults.font.family}`;
            ctx.fillStyle = CHART_TEXT;
            meta.data.forEach((bar, i) => {
                const text = fmt(chart.data.datasets[0].data[i]);
                if (horizontal) {
                    ctx.textAlign = 'left';
                    ctx.textBaseline = 'middle';
                    ctx.fillText(text, bar.x + 6, bar.y);
                } else {
                    ctx.textAlign = 'center';
                    ctx.textBaseline = 'bottom';
                    ctx.fillText(text, bar.x, bar.y - 4);
                }
            });
            ctx.restore();
        },
    };

    // Sort label/value pairs largest first.
    const ranked = (labels, data) => {
        const rows = labels.map((label, i) => ({ label, value: Number(data[i] || 0) }));
        rows.sort((a, b) => b.value - a.value || String(a.label).localeCompare(String(b.label)));
        return { labels: rows.map((r) => r.label), data: rows.map((r) => r.value) };
    };

    // Screen-reader summary of a chart (the canvas itself is a picture).
    const describe = (canvas, title, labels, data, unit) => {
        canvas.setAttribute('role', 'img');
        canvas.setAttribute('aria-label', `${title}: ` + labels.map((l, i) => `${l} ${fmt(data[i])} ${unit}`).join(', '));
    };

    // Give each horizontal bar a ~26px row so long category names never squeeze together.
    const fitRows = (canvas, count) => {
        const box = canvas.parentElement;
        box.style.height = Math.max(220, count * 26 + 16) + 'px';
    };

    const tooltip = (unit) => ({
        displayColors: false,
        backgroundColor: '#0B2A4E',
        titleFont: { weight: '700' },
        padding: 10,
        callbacks: { label: (item) => `${fmt(item.raw)} ${unit}` },
    });

    const rankedBarOptions = (unit) => ({
        indexAxis: 'y',
        responsive: true,
        maintainAspectRatio: false,
        layout: { padding: { right: 36 } }, // room for the value printed past the longest bar
        plugins: { legend: { display: false }, tooltip: tooltip(unit) },
        scales: {
            x: { beginAtZero: true, grid: { color: CHART_GRID }, border: { display: false }, ticks: { precision: 0, maxTicksLimit: 5 } },
            y: { grid: { display: false }, border: { color: CHART_GRID }, ticks: { color: CHART_TEXT, font: { weight: '600' }, autoSkip: false } },
        },
    });

    const rankedBarDataset = (label, data) => ({
        label,
        data,
        backgroundColor: CHART_INK,
        hoverBackgroundColor: '#123B63',
        borderRadius: 4,
        borderSkipped: 'start', // rounded at the data end, square at the baseline
        maxBarThickness: 16,
    });

    // Items by Category: pie of the 5 biggest categories + "Other" (the rest, folded together),
    // with a list underneath giving every slice's name, count and share.
    // Colours were checked for colour-blind separation between neighbouring slices.
    const PIE_COLORS = ['#1F5FA8', '#F2A600', '#00B894', '#F47230', '#6A4CE2'];
    const PIE_OTHER = '#A3ADB8';
    const PIE_TOP = 5;
    const pieData = @json($pieChart);
    const pieCanvas = document.getElementById('itemsPieChart');
    const pieLegend = document.getElementById('itemsPieLegend');
    const pieColorOf = new Map(); // a category keeps its colour across live refreshes
    let categoryChart = null;

    const pieSlices = (src) => {
        const sorted = ranked(src.labels, src.data);
        const r = sorted.labels.map((label, i) => ({ label, value: sorted.data[i] }));
        const top = r.slice(0, PIE_TOP).filter((s) => s.value > 0);
        const rest = r.slice(PIE_TOP).filter((s) => s.value > 0);

        // Keep colours for categories still in the top 5; give free colours to newcomers.
        const kept = new Map(top.filter((s) => pieColorOf.has(s.label)).map((s) => [s.label, pieColorOf.get(s.label)]));
        const free = PIE_COLORS.filter((c) => ![...kept.values()].includes(c));
        pieColorOf.clear();
        top.forEach((s) => { s.color = kept.get(s.label) || free.shift(); pieColorOf.set(s.label, s.color); });

        if (rest.length) {
            top.push({
                label: rest.length === 1 ? rest[0].label : `Other (${rest.length} categories)`,
                value: rest.reduce((sum, s) => sum + s.value, 0),
                color: PIE_OTHER,
                members: rest,
            });
        }
        return top;
    };

    const renderPieLegend = (slices, total) => {
        if (!pieLegend) return;
        pieLegend.innerHTML = '';
        slices.forEach((s) => {
            const li = document.createElement('li');
            li.className = 'asvi-pie-row';
            if (s.members && s.members.length > 1) li.title = s.members.map((m) => `${m.label}: ${fmt(m.value)}`).join('\n');
            const pct = total ? Math.round((s.value / total) * 1000) / 10 : 0;
            li.innerHTML = '<span class="asvi-pie-swatch"></span><span class="asvi-pie-name"></span><span class="asvi-pie-value"></span><span class="asvi-pie-pct"></span>';
            li.querySelector('.asvi-pie-swatch').style.background = s.color;
            li.querySelector('.asvi-pie-name').textContent = s.label;
            li.querySelector('.asvi-pie-value').textContent = fmt(s.value);
            li.querySelector('.asvi-pie-pct').textContent = `${pct}%`;
            pieLegend.appendChild(li);
        });
    };

    const drawCategories = (src) => {
        const slices = pieSlices(src);
        const total = slices.reduce((sum, s) => sum + s.value, 0);
        const all = ranked(src.labels, src.data);
        describe(pieCanvas, 'Active items by category', all.labels, all.data, 'items');
        renderPieLegend(slices, total);
        const data = {
            labels: slices.map((s) => s.label),
            datasets: [{
                data: slices.map((s) => s.value),
                backgroundColor: slices.map((s) => s.color),
                borderColor: '#FFFFFF', // 2px white gap between slices
                borderWidth: 2,
                hoverOffset: 6,
            }],
        };
        if (categoryChart) {
            categoryChart.data = data;
            categoryChart.update('none');
            return;
        }
        categoryChart = new window.Chart(pieCanvas, {
            type: 'pie',
            data,
            options: {
                responsive: true,
                maintainAspectRatio: false,
                layout: { padding: 6 },
                plugins: {
                    legend: { display: false }, // the list below the pie is the legend
                    tooltip: {
                        ...tooltip('items'),
                        callbacks: {
                            label: (item) => {
                                const sum = item.dataset.data.reduce((a, b) => a + b, 0);
                                return `${fmt(item.raw)} items (${sum ? Math.round((item.raw / sum) * 1000) / 10 : 0}%)`;
                            },
                        },
                    },
                },
            },
        });
    };
    if (pieCanvas && pieData.data.some((v) => v > 0)) {
        drawCategories(pieData);
    }

    // Stock Volume: ranked bars, by category or top items.
    const barData = @json($barChart);
    const barCanvas = document.getElementById('stockBarChart');
    const barSubtitle = document.getElementById('barChartSubtitle');
    let barChartInstance = null;
    const currentBarMode = () => (document.querySelector('[data-bar-mode].active') || {}).dataset?.barMode || 'by_category';

    const renderBar = (mode) => {
        if (!barCanvas) return;
        const series = barData[mode];
        if (!series) return;
        const r = ranked(series.labels, series.data);
        if (barSubtitle) {
            barSubtitle.textContent = mode === 'by_item'
                ? 'Top 8 items by on-hand stock'
                : 'Total on-hand units by category';
        }
        fitRows(barCanvas, r.labels.length);
        describe(barCanvas, mode === 'by_item' ? 'On-hand units, top items' : 'On-hand units by category', r.labels, r.data, 'units');
        if (barChartInstance) {
            // Update in place (mode switch or live refresh) so the chart doesn't flash.
            barChartInstance.data.labels = r.labels;
            barChartInstance.data.datasets[0].data = r.data;
            barChartInstance.update();
            return;
        }
        barChartInstance = new window.Chart(barCanvas, {
            type: 'bar',
            data: { labels: r.labels, datasets: [rankedBarDataset('On hand', r.data)] },
            options: rankedBarOptions('units'),
            plugins: [barValueLabels],
        });
    };

    if (barCanvas) {
        renderBar('by_category');
        document.querySelectorAll('[data-bar-mode]').forEach((btn) => {
            btn.addEventListener('click', () => {
                document.querySelectorAll('[data-bar-mode]').forEach((b) => {
                    b.classList.remove('active');
                    b.setAttribute('aria-pressed', 'false');
                });
                btn.classList.add('active');
                btn.setAttribute('aria-pressed', 'true');
                renderBar(btn.dataset.barMode);
            });
        });
    }

    // Stock Level Distribution: quantity bands keep their order (0, 1-10, ...), as columns.
    const histData = @json($histogramChart);
    const histCanvas = document.getElementById('stockHistogramChart');
    let histChart = null;
    if (histCanvas && histData.data.some((v) => v > 0)) {
        describe(histCanvas, 'Active items by on-hand quantity', histData.labels, histData.data, 'items');
        histChart = new window.Chart(histCanvas, {
            type: 'bar',
            data: {
                labels: histData.labels,
                datasets: [{
                    label: 'Items',
                    data: histData.data,
                    backgroundColor: CHART_INK,
                    hoverBackgroundColor: '#123B63',
                    borderRadius: 4,
                    borderSkipped: 'start',
                    maxBarThickness: 24,
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                layout: { padding: { top: 18 } },
                plugins: {
                    legend: { display: false },
                    tooltip: { ...tooltip('items'), callbacks: { title: (items) => `On hand: ${items[0].label}`, label: (item) => `${fmt(item.raw)} items` } },
                },
                scales: {
                    x: { grid: { display: false }, border: { color: CHART_GRID }, ticks: { color: CHART_TEXT, font: { weight: '600' } }, title: { display: true, text: 'Units on hand', color: CHART_MUTED, font: { size: 11 } } },
                    y: { beginAtZero: true, grid: { color: CHART_GRID }, border: { display: false }, ticks: { precision: 0, maxTicksLimit: 5 } },
                },
            },
            plugins: [barValueLabels],
        });
    }

    // Live refresh: put the new figures into the charts already on the page.
    document.addEventListener('asvi:live-refreshed', () => {
        const el = document.getElementById('dashChartData');
        if (!el) return;
        let fresh;
        try { fresh = JSON.parse(el.textContent); } catch (e) { return; }
        if (categoryChart) drawCategories(fresh.pie);
        if (histChart) {
            histChart.data.labels = fresh.hist.labels;
            histChart.data.datasets[0].data = fresh.hist.data;
            describe(histCanvas, 'Active items by on-hand quantity', fresh.hist.labels, fresh.hist.data, 'items');
            histChart.update('none');
        }
        if (barChartInstance) {
            Object.assign(barData, fresh.bar);
            renderBar(currentBarMode());
        }
    });
});
</script>
@endpush
