@extends('layouts.app')

@section('title', $project->name . ' — Project Materials')
@section('page-title', 'Project Materials')
@section('page-subtitle', $project->name)

@section('content')
    @php
        $query = array_filter(['q' => $filters['q'] !== '' ? $filters['q'] : null, 'from' => $filters['from'], 'to' => $filters['to']]);
        $hasFilters = $query !== [];
        $qty = fn ($value, $unit) => \App\Models\Item::formatQuantity((float) $value, $unit ?? '');
    @endphp

    <a href="{{ route('project-materials.index') }}" class="small text-decoration-none d-inline-block mb-2">
        <i class="bi bi-arrow-left"></i> All projects
    </a>

    <div class="asvi-card p-3 p-md-4">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
            <div>
                <span class="catalog-code">{{ $project->code }}</span>
                <h2 class="h5 fw-bold mb-0 mt-1">{{ $project->name }}</h2>
                <div class="small text-muted">
                    {{ $project->location ?: 'No location set' }} · {{ ucfirst($project->status) }}
                </div>
            </div>
            <div class="d-flex flex-wrap gap-2" data-live-region="actions">
                <a href="{{ route('project-materials.print', ['project' => $project] + $query) }}" target="_blank" rel="noopener" class="btn btn-outline-secondary">
                    <i class="bi bi-printer me-1"></i>Print
                </a>
                <a href="{{ route('project-materials.export', ['project' => $project] + $query) }}" class="btn btn-asvi-primary">
                    <i class="bi bi-download me-1"></i>Export CSV
                </a>
            </div>
        </div>

        <form method="GET" action="{{ route('project-materials.show', $project) }}" class="catalog-filters mb-3" role="search" data-live-filter>
            <div class="row g-2 align-items-end">
                <div class="col-12 col-lg-6">
                    <label for="q" class="form-label catalog-filter-label">Search items</label>
                    <div class="catalog-search">
                        <i class="bi bi-search catalog-search-icon" aria-hidden="true"></i>
                        <input type="search" id="q" name="q" value="{{ $filters['q'] }}" class="form-control" autocomplete="off"
                               placeholder="Item code, name, or DR / DLV number...">
                        <span class="spinner-border spinner-border-sm catalog-search-spinner" role="status" aria-hidden="true"></span>
                    </div>
                </div>
                <div class="col-6 col-lg-3">
                    <label for="from" class="form-label catalog-filter-label">From</label>
                    <input type="date" id="from" name="from" value="{{ $filters['from'] }}" class="form-control">
                </div>
                <div class="col-6 col-lg-3">
                    <label for="to" class="form-label catalog-filter-label">To</label>
                    <input type="date" id="to" name="to" value="{{ $filters['to'] }}" class="form-control">
                </div>
            </div>
            <button type="submit" class="visually-hidden">Filter</button>
            <noscript><button type="submit" class="btn btn-outline-secondary btn-sm mt-2">Apply filters</button></noscript>
        </form>

        <div data-live-region="results" class="catalog-results" aria-live="polite">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <div class="small text-muted">
                    {{ $lines->total() }} {{ \Illuminate\Support\Str::plural('line', $lines->total()) }}
                    · {{ $summary->count() }} different {{ \Illuminate\Support\Str::plural('item', $summary->count()) }}
                    @if($filters['from'] || $filters['to'])
                        · {{ $filters['from'] ? \Illuminate\Support\Carbon::parse($filters['from'])->format('M j, Y') : 'start' }}
                        to {{ $filters['to'] ? \Illuminate\Support\Carbon::parse($filters['to'])->format('M j, Y') : 'today' }}
                    @endif
                </div>
                @if($hasFilters)
                    <a href="{{ route('project-materials.show', $project) }}" class="catalog-clear" data-live-clear>
                        <i class="bi bi-x-circle me-1"></i>Clear filters
                    </a>
                @endif
            </div>

            @if($lines->total() === 0)
                <div class="text-center py-5 border rounded bg-light bg-opacity-50">
                    <i class="bi bi-truck fs-1 text-muted d-block mb-2"></i>
                    <h3 class="h6 fw-bold mb-1">{{ $hasFilters ? 'Nothing matches these filters' : 'No materials issued yet' }}</h3>
                    <p class="small text-muted mb-0">
                        Rows appear here when this project is used in the ledger's Issued tab (the app syncs at 1 AM and 1 PM, and right after a dispatch).
                    </p>
                </div>
            @else
                {{-- Per-item totals --}}
                <h3 class="h6 fw-bold mt-1 mb-2">Total per item</h3>
                <div class="d-md-none catalog-cards mb-3">
                    @foreach($summary as $row)
                        <div class="catalog-card">
                            <span class="catalog-card-main">
                                <span class="catalog-code">{{ $row->item?->sku }}</span>
                                <span class="d-block fw-semibold mt-1">{{ $row->item?->name }}</span>
                                <span class="d-block small text-muted">{{ $row->line_count }} {{ \Illuminate\Support\Str::plural('delivery', $row->line_count) }} · last {{ $row->last_date?->format('M j, Y') }}</span>
                            </span>
                            <span class="catalog-card-side">
                                <span class="catalog-card-qty">{{ $qty($row->total_qty, $row->item?->unit) }} <small>{{ $row->item?->unit }}</small></span>
                            </span>
                        </div>
                    @endforeach
                </div>
                <div class="table-responsive catalog-table-wrap d-none d-md-block mb-4" style="max-height: 40vh;">
                    <table class="table asvi-table catalog-table mb-0">
                        <thead>
                            <tr>
                                <th>Item Code</th>
                                <th>Item</th>
                                <th class="asvi-num">Deliveries</th>
                                <th>Last delivery</th>
                                <th class="asvi-num catalog-col-onhand">Total issued</th>
                                <th>Unit</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($summary as $row)
                                <tr>
                                    <td class="text-nowrap"><span class="catalog-code">{{ $row->item?->sku }}</span></td>
                                    <td class="catalog-col-name">
                                        @if($row->item)
                                            <a href="{{ route('items.show', $row->item) }}" class="catalog-item-link">{{ $row->item->name }}</a>
                                        @endif
                                    </td>
                                    <td class="asvi-num">{{ $row->line_count }}</td>
                                    <td class="text-nowrap small">{{ $row->last_date?->format('M j, Y') }}</td>
                                    <td class="asvi-num catalog-col-onhand">{{ $qty($row->total_qty, $row->item?->unit) }}</td>
                                    <td><span class="catalog-unit">{{ $row->item?->unit }}</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Every issue line --}}
                <h3 class="h6 fw-bold mb-2">Deliveries</h3>
                <div class="d-md-none catalog-cards">
                    @foreach($lines as $line)
                        <div class="catalog-card">
                            <span class="catalog-card-main">
                                <span class="small text-muted">{{ $line->transaction_date?->format('M j, Y') }}</span>
                                <span class="d-block fw-semibold">{{ $line->item?->sku }} · {{ $line->item?->name }}</span>
                                <span class="d-block small text-muted">
                                    @include('project-materials.partials.reference', ['line' => $line])
                                    @if($line->handled_by) · {{ $line->handled_by }} @endif
                                </span>
                                @if($line->notes)<span class="d-block small text-muted text-truncate">{{ $line->notes }}</span>@endif
                            </span>
                            <span class="catalog-card-side">
                                <span class="catalog-card-qty">{{ $qty($line->quantity, $line->item?->unit) }} <small>{{ $line->item?->unit }}</small></span>
                            </span>
                        </div>
                    @endforeach
                </div>
                <div class="table-responsive catalog-table-wrap d-none d-md-block">
                    <table class="table asvi-table catalog-table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Item Code</th>
                                <th>Item</th>
                                <th class="asvi-num catalog-col-onhand">Quantity</th>
                                <th>Unit</th>
                                <th>Reference</th>
                                <th>Issued To</th>
                                <th>Remarks</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($lines as $line)
                                <tr>
                                    <td class="text-nowrap small">{{ $line->transaction_date?->format('M j, Y') }}</td>
                                    <td class="text-nowrap"><span class="catalog-code">{{ $line->item?->sku }}</span></td>
                                    <td class="catalog-col-name">
                                        @if($line->item)
                                            <a href="{{ route('items.show', $line->item) }}" class="catalog-item-link">{{ $line->item->name }}</a>
                                        @endif
                                    </td>
                                    <td class="asvi-num catalog-col-onhand">{{ $qty($line->quantity, $line->item?->unit) }}</td>
                                    <td><span class="catalog-unit">{{ $line->item?->unit }}</span></td>
                                    <td class="text-nowrap">@include('project-materials.partials.reference', ['line' => $line])</td>
                                    <td class="catalog-col-meta">{{ $line->handled_by }}</td>
                                    <td class="catalog-col-spec">{{ $line->notes }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if($lines->hasPages())
                    <div class="mt-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <div class="small text-muted">Showing {{ $lines->firstItem() }}–{{ $lines->lastItem() }} of {{ $lines->total() }} lines</div>
                        <div>{{ $lines->links() }}</div>
                    </div>
                @endif
            @endif
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('js/asvi-live-filter.js') }}" defer></script>
@endpush
