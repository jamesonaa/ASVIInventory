@extends('layouts.app')

@section('title', 'BOM Check · '.($import->subtitle ?: $import->title))
@section('page-title', 'BOM Check')
@section('page-subtitle', $import->subtitle ?: $import->title)

@use('App\Services\Bom\BomComparison')
@php
    $fmt = fn ($v) => BomComparison::formatQuantity($v === null ? null : (float) $v);
    $summary = $result['summary'];
    $statuses = BomComparison::STATUSES;
@endphp

@section('content')
    @include('bom._styles')

    <div class="asvi-card p-3 p-md-4 mb-3">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
            <div>
                <div class="small text-muted">{{ $import->title }}</div>
                <h2 class="h5 fw-bold mb-1">{{ $import->subtitle ?: $import->title }}</h2>
                <div class="small text-muted">
                    {{ $import->original_name }} · sheet "{{ $import->sheet_name }}"
                    @if($import->project) · Project: <strong>{{ $import->project->name }}</strong>@endif
                    · checked {{ $import->created_at?->format('M j, Y g:i A') }}{{ $import->creator ? ' by '.$import->creator->name : '' }}
                </div>
                <div class="small text-muted">Stock shown is live: available now = on hand minus reserved.</div>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <a href="{{ route('bom.export', [$import, 'xlsx']) }}" class="btn btn-success btn-sm"><i class="bi bi-file-earmark-excel me-1"></i> Download Excel</a>
                <a href="{{ route('bom.export', [$import, 'csv']) }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-filetype-csv me-1"></i> CSV</a>
                <a href="{{ route('bom.print', $import) }}" target="_blank" rel="noopener" class="btn btn-outline-secondary btn-sm"><i class="bi bi-printer me-1"></i> Print</a>
                @if($import->stored_path)
                    <a href="{{ route('bom.original', $import) }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-file-earmark-arrow-down me-1"></i> Original file</a>
                @endif
                <a href="{{ route('bom.index') }}" class="btn btn-outline-primary btn-sm"><i class="bi bi-upload me-1"></i> Check another BOQ</a>
            </div>
        </div>

        <div class="bom-summary mt-3" role="group" aria-label="Summary">
            @foreach([BomComparison::IN_STOCK, BomComparison::PARTIAL, BomComparison::OUT, BomComparison::UNMATCHED] as $key)
                <button type="button" class="bom-stat bom-{{ $key }} text-start" data-bom-filter="{{ $key }}" aria-pressed="false">
                    <div class="bom-stat-value">{{ $summary[$key] + ($key === BomComparison::UNMATCHED ? $summary[BomComparison::NO_QTY] : 0) }}</div>
                    <div class="bom-stat-label">{{ $statuses[$key]['label'] }}</div>
                </button>
            @endforeach
        </div>
        <div class="small text-muted mt-2">
            {{ $summary['items'] }} lines. Click a box to show only those lines; click it again to show all.
            Amber <span class="bom-badge bom-badge-check">check</span> means the match is a best guess: open "Change" to fix it,
            and the fix is remembered for the next BOQ.
        </div>
    </div>

    <div class="asvi-card p-0 mb-3">
        <div class="table-responsive">
            <table class="table bom-table mb-0">
                <thead>
                    <tr>
                        <th>No.</th>
                        <th>BOQ description</th>
                        <th class="bom-num">Qty</th>
                        <th>Unit</th>
                        <th>Our item</th>
                        <th class="bom-num">Available</th>
                        <th class="bom-num">Short by</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($result['rows'] as $row)
                        @php $line = $row['line']; @endphp
                        @if($row['kind'] === 'section')
                            <tr class="bom-section"><td colspan="8">{{ $line->description }}</td></tr>
                            @continue
                        @endif
                        @php
                            $status = $row['status'];
                            $filterKey = $status === BomComparison::NO_QTY ? BomComparison::UNMATCHED : $status;
                        @endphp
                        <tr class="bom-row bom-{{ $status }}" data-bom-status="{{ $filterKey }}" id="line-{{ $line->id }}">
                            <td class="text-nowrap">{{ $line->item_no }}</td>
                            <td>
                                <div class="fw-semibold">{{ $line->description }}</div>
                                @if($line->brand || $line->supplier)
                                    <div class="small text-muted">{{ collect([$line->brand, $line->supplier])->filter()->implode(' · ') }}</div>
                                @endif
                            </td>
                            <td class="bom-num">{{ $fmt($row['required']) }}</td>
                            <td>{{ $line->unit }}</td>
                            <td>
                                @if($row['item'])
                                    <a href="{{ route('items.show', $row['item']) }}" class="bom-match-code">{{ $row['item']->sku }}</a>
                                    <span class="bom-badge bom-badge-{{ $row['confidence'] }}">{{ ['sure' => 'match', 'check' => 'check', 'confirmed' => 'confirmed'][$row['confidence']] ?? '' }}</span>
                                    <div class="small">{{ $row['item']->name }}</div>
                                    @if($row['unit_mismatch'])
                                        <div class="small text-danger fw-semibold"><i class="bi bi-exclamation-triangle"></i> Unit differs: BOQ in {{ $line->unit }}, our stock in {{ $row['item']->unit }}</div>
                                    @endif
                                @else
                                    <span class="text-muted small">{{ $line->match_source === 'none' ? 'Marked not in our catalog' : 'No matching item found' }}</span>
                                @endif

                                <details class="bom-fix mt-1">
                                    <summary><i class="bi bi-pencil-square"></i> Change</summary>
                                    <form method="POST" action="{{ route('bom.lines.update', [$import, $line]) }}" class="d-flex flex-wrap gap-2 align-items-center">
                                        @csrf
                                        @method('PATCH')
                                        <input type="text" name="item" list="bomCatalog" class="form-control form-control-sm"
                                               placeholder="Type an ASVI code or item name" aria-label="Item for {{ $line->description }}">
                                        <button type="submit" name="action" value="match" class="btn btn-sm btn-primary">Use this item</button>
                                        <button type="submit" name="action" value="none" class="btn btn-sm btn-outline-secondary">Not in our catalog</button>
                                        @if(in_array($line->match_source, ['manual', 'alias', 'none'], true))
                                            <button type="submit" name="action" value="auto" class="btn btn-sm btn-link">Match automatically</button>
                                        @endif
                                    </form>
                                </details>
                            </td>
                            <td class="bom-num">{{ $row['available'] === null ? '—' : $fmt($row['available']) }}</td>
                            <td class="bom-num fw-semibold">{{ $row['short'] > 0 ? $fmt($row['short']) : '' }}</td>
                            <td><span class="bom-chip bom-{{ $status }}">{{ $row['status_label'] }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="asvi-card p-3 p-md-4">
        <h2 class="h6 fw-bold mb-2">To buy ({{ count($result['to_buy']) }})</h2>
        @if($result['to_buy'] === [])
            <p class="small text-muted mb-0">Nothing to buy: every line is in stock.</p>
        @else
            <div class="table-responsive">
                <table class="table table-sm bom-table mb-0">
                    <thead>
                        <tr><th>Description</th><th class="bom-num">Short by</th><th>Unit</th><th>Status</th><th>Brand (BOQ)</th><th>Supplier (BOQ)</th></tr>
                    </thead>
                    <tbody>
                        @foreach($result['to_buy'] as $row)
                            <tr>
                                <td>{{ $row['line']->description }}@if($row['item'])<div class="small text-muted">{{ $row['item']->sku }} · {{ $row['item']->name }}</div>@endif</td>
                                <td class="bom-num fw-semibold">{{ $fmt($row['short']) }}</td>
                                <td>{{ $row['line']->unit }}</td>
                                <td><span class="bom-chip bom-{{ $row['status'] }}">{{ $row['status_label'] }}</span></td>
                                <td class="small">{{ $row['line']->brand }}</td>
                                <td class="small">{{ $row['line']->supplier }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <datalist id="bomCatalog">
        @foreach($catalog as $item)
            <option value="{{ $item->sku }} — {{ $item->name }}"></option>
        @endforeach
    </datalist>
@endsection

@push('scripts')
<script>
(function () {
    var buttons = document.querySelectorAll('[data-bom-filter]');
    var rows = document.querySelectorAll('tr[data-bom-status]');
    var active = null;
    buttons.forEach(function (button) {
        button.addEventListener('click', function () {
            active = active === button.dataset.bomFilter ? null : button.dataset.bomFilter;
            buttons.forEach(function (b) { b.setAttribute('aria-pressed', String(b.dataset.bomFilter === active)); b.style.outline = b.dataset.bomFilter === active ? '3px solid #0B2D50' : ''; });
            rows.forEach(function (row) { row.hidden = active !== null && row.dataset.bomStatus !== active; });
        });
    });
})();
</script>
@endpush
