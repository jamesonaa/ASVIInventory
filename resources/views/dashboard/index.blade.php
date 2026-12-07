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
    <div class="asvi-stat-strip mb-3">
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

    {{-- Month-View Calendar --}}
    <div class="asvi-card p-3">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
            <div>
                <h2 class="h6 fw-bold mb-0">Operations Calendar &mdash; {{ $currentMonth->format('F Y') }}</h2>
                <div class="text-muted" style="font-size: var(--asvi-font-label);">Supplier deliveries and project timelines by status</div>
            </div>

            <div class="d-flex flex-wrap align-items-center gap-1">
                <a href="{{ route('dashboard', ['month' => $prevMonth]) }}" class="btn btn-sm btn-outline-secondary py-1 px-2">
                    <i class="bi bi-chevron-left"></i> Prev
                </a>
                <a href="{{ route('dashboard', ['month' => now()->format('Y-m')]) }}" class="btn btn-sm btn-outline-secondary py-1 px-2">
                    Today
                </a>
                <a href="{{ route('dashboard', ['month' => $nextMonth]) }}" class="btn btn-sm btn-outline-secondary py-1 px-2">
                    Next <i class="bi bi-chevron-right"></i>
                </a>
            </div>
        </div>

        {{-- Color-coded Legend --}}
        <div class="d-flex flex-wrap gap-3 mb-2" style="font-size: var(--asvi-font-label);">
            <span class="d-inline-flex align-items-center gap-1">
                <span class="asvi-cal-event asvi-cal-delivery d-inline-block" style="width: 12px; height: 12px; padding: 0;"></span>
                Supplier Delivery
            </span>
            <span class="d-inline-flex align-items-center gap-1">
                <span class="asvi-cal-event asvi-cal-pending d-inline-block" style="width: 12px; height: 12px; padding: 0;"></span>
                Project: Pending
            </span>
            <span class="d-inline-flex align-items-center gap-1">
                <span class="asvi-cal-event asvi-cal-ongoing d-inline-block" style="width: 12px; height: 12px; padding: 0;"></span>
                Project: Ongoing
            </span>
            <span class="d-inline-flex align-items-center gap-1">
                <span class="asvi-cal-event asvi-cal-finished d-inline-block" style="width: 12px; height: 12px; padding: 0;"></span>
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
                        <div class="d-flex justify-content-between align-items-center">
                            <span style="font-size: 0.72rem;" class="{{ $isToday ? 'fw-bold text-dark' : '' }}">{{ $day->day }}</span>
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
                            <span class="text-muted" style="font-size: 0.68rem;">+{{ count($dayEvents) - 3 }} more</span>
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
