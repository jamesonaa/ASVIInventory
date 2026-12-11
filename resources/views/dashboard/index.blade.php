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
            @foreach($quickActions as $action)
                <a href="{{ $action['url'] }}"
                   class="btn btn-sm {{ $action['allowed'] ? ($loop->first ? 'btn-asvi-primary' : 'btn-outline-secondary') : 'btn-outline-secondary opacity-75' }}">
                    <i class="bi {{ $action['icon'] }} me-1"></i>{{ $action['label'] }}
                    @unless($action['allowed'])
                        <span class="asvi-badge-restricted px-1 ms-1">
                            <i class="bi bi-lock-fill me-1"></i>Restricted
                        </span>
                    @endunless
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
                    <div class="flex-grow-1 position-relative" style="min-height: 220px;">
                        <canvas id="itemsPieChart"></canvas>
                    </div>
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
                        <button type="button" class="btn btn-outline-secondary active" data-bar-mode="by_category">Category</button>
                        <button type="button" class="btn btn-outline-secondary" data-bar-mode="by_item">Top Items</button>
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

    const palette = ['#0B2D50', '#123B63', '#F5B820', '#2E6F9E', '#4F9D69', '#8A99AD'];

    const pieData = @json($pieChart);
    const pieCanvas = document.getElementById('itemsPieChart');
    if (pieCanvas && pieData.data.some((v) => v > 0)) {
        new window.Chart(pieCanvas, {
            type: 'pie',
            data: {
                labels: pieData.labels,
                datasets: [{
                    data: pieData.data,
                    backgroundColor: palette,
                    borderWidth: 1,
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom', labels: { boxWidth: 12 } },
                },
            },
        });
    }

    const barData = @json($barChart);
    const barCanvas = document.getElementById('stockBarChart');
    const barSubtitle = document.getElementById('barChartSubtitle');
    let barChartInstance = null;

    const renderBar = (mode) => {
        if (!barCanvas) return;
        const series = barData[mode];
        if (!series) return;
        if (barChartInstance) barChartInstance.destroy();
        if (barSubtitle) {
            barSubtitle.textContent = mode === 'by_item'
                ? 'Top 8 items by on-hand stock'
                : 'Total on-hand units by category';
        }
        barChartInstance = new window.Chart(barCanvas, {
            type: 'bar',
            data: {
                labels: series.labels,
                datasets: [{
                    label: 'On Hand',
                    data: series.data,
                    backgroundColor: '#0B2D50',
                    borderRadius: 4,
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: { y: { beginAtZero: true } },
            },
        });
    };

    // Live refresh: put the new figures into the charts already on the page.
    document.addEventListener('asvi:live-refreshed', () => {
        const el = document.getElementById('dashChartData');
        if (!el) return;
        let fresh;
        try { fresh = JSON.parse(el.textContent); } catch (e) { return; }
        const pie = pieCanvas && window.Chart.getChart(pieCanvas);
        if (pie) { pie.data.labels = fresh.pie.labels; pie.data.datasets[0].data = fresh.pie.data; pie.update('none'); }
        const hist = histCanvas && window.Chart.getChart(histCanvas);
        if (hist) { hist.data.labels = fresh.hist.labels; hist.data.datasets[0].data = fresh.hist.data; hist.update('none'); }
        if (barChartInstance) {
            Object.assign(barData, fresh.bar);
            const mode = (document.querySelector('[data-bar-mode].active') || {}).dataset?.barMode || 'by_category';
            const series = barData[mode];
            if (series) { barChartInstance.data.labels = series.labels; barChartInstance.data.datasets[0].data = series.data; barChartInstance.update('none'); }
        }
    });

    if (barCanvas) {
        renderBar('by_category');
        document.querySelectorAll('[data-bar-mode]').forEach((btn) => {
            btn.addEventListener('click', () => {
                document.querySelectorAll('[data-bar-mode]').forEach((b) => {
                    b.classList.remove('active');
                });
                btn.classList.add('active');
                renderBar(btn.dataset.barMode);
            });
        });
    }

    const histData = @json($histogramChart);
    const histCanvas = document.getElementById('stockHistogramChart');
    if (histCanvas && histData.data.some((v) => v > 0)) {
        new window.Chart(histCanvas, {
            type: 'bar',
            data: {
                labels: histData.labels,
                datasets: [{
                    label: 'Items',
                    data: histData.data,
                    backgroundColor: '#F5B820',
                    borderColor: '#0B2D50',
                    borderWidth: 1,
                    borderRadius: 4,
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: { y: { beginAtZero: true, ticks: { precision: 0 } } },
            },
        });
    }
});
</script>
@endpush
