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

    {{-- Summary Cards --}}
    <div class="row row-cols-2 row-cols-xl-4 g-3 mb-4">
        <div class="col">
            <div class="asvi-stat-card">
                <span class="asvi-stat-icon"><i class="bi bi-box-seam"></i></span>
                <div class="min-w-0">
                    <div class="asvi-stat-label">Total Items</div>
                    <div class="asvi-stat-value">{{ $summary['total_items'] }}</div>
                    <div class="asvi-stat-meta d-flex flex-wrap column-gap-3">
                        <span class="text-nowrap"><span class="asvi-dot asvi-dot-success me-1"></span>Active: {{ $summary['active_items'] }}</span>
                        <span class="text-nowrap"><span class="asvi-dot asvi-dot-muted me-1"></span>Inactive: {{ $summary['inactive_items'] }}</span>
                    </div>
                </div>
            </div>
        </div>

        <div class="col">
            <div class="asvi-stat-card">
                <span class="asvi-stat-icon is-gold"><i class="bi bi-tags"></i></span>
                <div class="min-w-0">
                    <div class="asvi-stat-label">Categories</div>
                    <div class="asvi-stat-value">{{ $summary['total_categories'] }}</div>
                    <div class="asvi-stat-meta">Catalog classifications</div>
                </div>
            </div>
        </div>

        <div class="col">
            <div class="asvi-stat-card">
                <span class="asvi-stat-icon is-warning"><i class="bi bi-exclamation-triangle"></i></span>
                <div class="min-w-0">
                    <div class="asvi-stat-label">Low Stock (Below Minimum)</div>
                    <div class="asvi-stat-value text-warning-emphasis">{{ $summary['low_stock'] }}</div>
                    <div class="asvi-stat-meta">Active items needing reorder</div>
                </div>
            </div>
        </div>

        <div class="col">
            <div class="asvi-stat-card">
                <span class="asvi-stat-icon is-danger"><i class="bi bi-x-octagon"></i></span>
                <div class="min-w-0">
                    <div class="asvi-stat-label">Out of Stock</div>
                    <div class="asvi-stat-value text-danger">{{ $summary['out_of_stock'] }}</div>
                    <div class="asvi-stat-meta">Zero available units</div>
                </div>
            </div>
        </div>
    </div>

    {{-- Charts Row --}}
    <div class="row g-3 mb-4">
        <div class="col-12 col-md-6 col-xl-4">
            <div class="asvi-card p-3 p-md-4 h-100 d-flex flex-column">
                <div class="mb-3">
                    <h2 class="asvi-card-title">Items by Category</h2>
                    <p class="asvi-card-subtitle">Active catalog items</p>
                </div>

                @if(array_sum($pieChart['data']) === 0)
                    <div class="asvi-empty-state">
                        <i class="bi bi-pie-chart"></i>
                        No active items to chart yet.
                    </div>
                @else
                    <div class="asvi-chart-box">
                        <canvas id="itemsPieChart"></canvas>
                    </div>
                @endif
            </div>
        </div>

        <div class="col-12 col-md-6 col-xl-4">
            <div class="asvi-card p-3 p-md-4 h-100 d-flex flex-column">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
                    <div>
                        <h2 class="asvi-card-title">Stock Volume</h2>
                        <p class="asvi-card-subtitle" id="barChartSubtitle">Total on-hand units by category</p>
                    </div>
                    <div class="btn-group btn-group-sm" role="group" aria-label="Bar chart mode">
                        <button type="button" class="btn btn-outline-secondary active" data-bar-mode="by_category">Category</button>
                        <button type="button" class="btn btn-outline-secondary" data-bar-mode="by_item">Top Items</button>
                    </div>
                </div>

                @if(array_sum($barChart['by_category']['data']) <= 0 && array_sum($barChart['by_item']['data']) <= 0)
                    <div class="asvi-empty-state">
                        <i class="bi bi-bar-chart"></i>
                        No stock balances to chart yet.
                    </div>
                @else
                    <div class="asvi-chart-box">
                        <canvas id="stockBarChart"></canvas>
                    </div>
                @endif
            </div>
        </div>

        <div class="col-12 col-xl-4">
            <div class="asvi-card p-3 p-md-4 h-100 d-flex flex-column">
                <div class="mb-3">
                    <h2 class="asvi-card-title">Stock Level Distribution</h2>
                    <p class="asvi-card-subtitle">Active items by on-hand quantity</p>
                </div>

                @if(array_sum($histogramChart['data']) === 0)
                    <div class="asvi-empty-state">
                        <i class="bi bi-bar-chart-steps"></i>
                        No active items to chart yet.
                    </div>
                @else
                    <div class="asvi-chart-box">
                        <canvas id="stockHistogramChart"></canvas>
                    </div>
                @endif
            </div>
        </div>
    </div>

    {{-- Month-View Calendar --}}
    <div class="asvi-card p-3 p-md-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
            <div>
                <h2 class="asvi-card-title">Operations Calendar &mdash; {{ $currentMonth->format('F Y') }}</h2>
                <p class="asvi-card-subtitle">Supplier deliveries and project timelines by status</p>
            </div>

            <div class="btn-group btn-group-sm" role="group" aria-label="Calendar month navigation">
                <a href="{{ route('dashboard', ['month' => $prevMonth]) }}" class="btn btn-outline-secondary" aria-label="Previous month">
                    <i class="bi bi-chevron-left"></i><span class="d-none d-sm-inline ms-1">Prev</span>
                </a>
                <a href="{{ route('dashboard', ['month' => now()->format('Y-m')]) }}" class="btn btn-outline-secondary">
                    Today
                </a>
                <a href="{{ route('dashboard', ['month' => $nextMonth]) }}" class="btn btn-outline-secondary" aria-label="Next month">
                    <span class="d-none d-sm-inline me-1">Next</span><i class="bi bi-chevron-right"></i>
                </a>
            </div>
        </div>

        {{-- Color-coded Legend --}}
        <div class="asvi-cal-legend mb-3">
            <span class="d-inline-flex align-items-center gap-2">
                <span class="asvi-cal-swatch asvi-cal-delivery"></span>
                Supplier Delivery
            </span>
            <span class="d-inline-flex align-items-center gap-2">
                <span class="asvi-cal-swatch asvi-cal-pending"></span>
                Project: Pending
            </span>
            <span class="d-inline-flex align-items-center gap-2">
                <span class="asvi-cal-swatch asvi-cal-ongoing"></span>
                Project: Ongoing
            </span>
            <span class="d-inline-flex align-items-center gap-2">
                <span class="asvi-cal-swatch asvi-cal-finished"></span>
                Project: Finished
            </span>
        </div>

        @php
            $gridStart = $currentMonth->copy()->startOfMonth()->startOfWeek(\Carbon\CarbonInterface::SUNDAY);
            $gridEnd = $currentMonth->copy()->endOfMonth()->endOfWeek(\Carbon\CarbonInterface::SATURDAY);
            $todayStr = now()->toDateString();
        @endphp

        <div class="asvi-cal-scroll">
            <div class="asvi-cal-grid">
                @foreach(['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $dayHeader)
                    <div class="asvi-cal-head">{{ $dayHeader }}</div>
                @endforeach

                @for($day = $gridStart->copy(); $day->lte($gridEnd); $day->addDay())
                    @php
                        $dayKey = $day->toDateString();
                        $isOutside = $day->month !== $currentMonth->month;
                        $isToday = $dayKey === $todayStr;
                        $dayEvents = $eventsByDay[$dayKey] ?? [];
                    @endphp
                    <div class="asvi-cal-cell {{ $isOutside ? 'is-outside' : '' }} {{ $isToday ? 'is-today' : '' }}">
                        <div>
                            <span class="asvi-cal-day">{{ $day->day }}</span>
                        </div>

                        @foreach(array_slice($dayEvents, 0, 3) as $ev)
                            <button type="button"
                                    class="asvi-cal-event {{ $ev['badge_class'] }}"
                                    data-bs-toggle="modal"
                                    data-bs-target="#calEventModal"
                                    data-ev-type="{{ $ev['detail_type'] }}"
                                    data-ev-name="{{ $ev['detail_name'] }}"
                                    data-ev-status="{{ $ev['detail_status'] }}"
                                    data-ev-dates="{{ $ev['detail_dates'] }}"
                                    data-ev-meta="{{ $ev['detail_meta'] }}"
                                    title="{{ $ev['title'] }}">
                                {{ $ev['title'] }}
                            </button>
                        @endforeach

                        @if(count($dayEvents) > 3)
                            <span class="asvi-cal-more">+{{ count($dayEvents) - 3 }} more</span>
                        @endif
                    </div>
                @endfor
            </div>
        </div>
    </div>

    {{-- Calendar Event Detail Modal --}}
    <div class="modal fade" id="calEventModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title fw-bold" id="calEvType">Event Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body small">
                    <div class="mb-2"><span class="text-muted">Name:</span> <strong id="calEvName">—</strong></div>
                    <div class="mb-2"><span class="text-muted">Status:</span> <strong id="calEvStatus">—</strong></div>
                    <div class="mb-2"><span class="text-muted">Date(s):</span> <strong id="calEvDates">—</strong></div>
                    <div><span class="text-muted">Details:</span> <span id="calEvMeta">—</span></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const calModal = document.getElementById('calEventModal');
    if (calModal) {
        calModal.addEventListener('show.bs.modal', (event) => {
            const btn = event.relatedTarget;
            if (!btn) return;
            document.getElementById('calEvType').textContent = btn.dataset.evType || 'Event Details';
            document.getElementById('calEvName').textContent = btn.dataset.evName || '—';
            document.getElementById('calEvStatus').textContent = btn.dataset.evStatus || '—';
            document.getElementById('calEvDates').textContent = btn.dataset.evDates || '—';
            document.getElementById('calEvMeta').textContent = btn.dataset.evMeta || '—';
        });
    }

    if (typeof window.Chart === 'undefined') return;

    // Match chart typography and gridlines to the app design tokens.
    window.Chart.defaults.font.family = getComputedStyle(document.body).fontFamily;
    window.Chart.defaults.font.size = 12;
    window.Chart.defaults.color = '#64748B';
    window.Chart.defaults.borderColor = '#EEF2F6';
    window.Chart.defaults.plugins.tooltip.backgroundColor = '#0B2D50';
    window.Chart.defaults.plugins.tooltip.padding = 10;
    window.Chart.defaults.plugins.tooltip.cornerRadius = 6;

    const palette = ['#0B2D50', '#F5B820', '#2E6F9E', '#4F9D69', '#8A99AD', '#123B63'];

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
                    borderColor: '#FFFFFF',
                    borderWidth: 2,
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { position: 'bottom', labels: { boxWidth: 10, boxHeight: 10, usePointStyle: true, pointStyle: 'rectRounded', padding: 14 } },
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
                    hoverBackgroundColor: '#123B63',
                    borderRadius: 4,
                    maxBarThickness: 36,
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    x: { grid: { display: false } },
                    y: { beginAtZero: true, border: { display: false } },
                },
            },
        });
    };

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
                    maxBarThickness: 36,
                }],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    x: { grid: { display: false } },
                    y: { beginAtZero: true, border: { display: false }, ticks: { precision: 0 } },
                },
            },
        });
    }
});
</script>
@endpush
