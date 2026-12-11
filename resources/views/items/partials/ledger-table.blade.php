{{-- Same columns as the "Stock On Hand" tab of the ASVI Inventory Ledger Google Sheet. --}}
@php
    $statusKey = fn (string $label): string => match ($label) {
        \App\Services\Ledger\StockStatus::OK => 'ok',
        \App\Services\Ledger\StockStatus::REORDER => 'reorder',
        \App\Services\Ledger\StockStatus::NEGATIVE => 'negative',
        default => 'out',
    };
@endphp

@php $ledgerStatusText = ['OK' => 'Approved', 'Reorder' => 'Pending']; @endphp

{{-- Phone: one card per item (code, name, on hand, status). --}}
<div class="d-md-none catalog-cards">
    @foreach($items as $item)
        @php $ledgerStatus = \App\Services\Ledger\StockStatus::label($item->current_stock, $item->min_stock_level); @endphp
        <div class="catalog-card {{ $item->is_active ? '' : 'is-inactive' }}">
            <a href="{{ route('items.show', $item) }}" class="catalog-card-main text-decoration-none text-reset">
                <span class="catalog-code">{{ $item->sku }}</span>
                <span class="d-block fw-semibold mt-1">{{ $item->name }}</span>
                @if($item->spec)<span class="d-block small text-muted text-truncate">{{ $item->spec }}</span>@endif
                <span class="d-block small text-muted mt-1">{{ $item->category->name ?? '' }}</span>
            </a>
            <div class="catalog-card-side">
                <span class="catalog-card-qty">{{ \App\Models\Item::formatQuantity((float) $item->current_stock, $item->unit) }} <small>{{ $item->unit }}</small></span>
                <span class="catalog-status catalog-status-{{ $statusKey($ledgerStatus) }}">
                    <span class="catalog-dot catalog-dot-{{ $statusKey($ledgerStatus) }}"></span>{{ $ledgerStatusText[$ledgerStatus] ?? $ledgerStatus }}
                </span>
                @include('items.partials.qr-button', ['item' => $item])
            </div>
        </div>
    @endforeach
</div>

<div class="table-responsive catalog-table-wrap d-none d-md-block">
    <table class="table asvi-table catalog-table table-hover mb-0">
        <thead>
            <tr>
                <th>Item Code</th>
                <th>Particular</th>
                <th>Specs</th>
                <th>Unit</th>
                <th>BOQ Part</th>
                <th>Category</th>
                <th class="asvi-num">Beginning</th>
                <th class="asvi-num">Delivered</th>
                <th class="asvi-num">Issued</th>
                <th class="asvi-num">Adjustments</th>
                <th class="asvi-num catalog-col-onhand">On Hand</th>
                <th class="asvi-num">Reorder Level</th>
                <th>Status</th>
                <th class="text-center">QR</th>
            </tr>
        </thead>
        <tbody>
            @foreach($items as $item)
                @php
                    $fmt = fn ($v) => \App\Models\Item::formatQuantity((float) $v, $item->unit);
                    $zero = fn ($v) => round((float) $v, 2) == 0 ? ' catalog-zero' : '';
                    $ledgerStatus = \App\Services\Ledger\StockStatus::label($item->current_stock, $item->min_stock_level);
                @endphp
                <tr class="{{ $item->is_active ? '' : 'is-inactive' }}">
                    <td class="text-nowrap"><span class="catalog-code">{{ $item->sku }}</span></td>
                    <td class="catalog-col-name">
                        <a href="{{ route('items.show', $item) }}" class="catalog-item-link">{{ $item->name }}</a>
                    </td>
                    <td class="catalog-col-spec">{{ $item->spec }}</td>
                    <td><span class="catalog-unit">{{ $item->unit }}</span></td>
                    <td class="catalog-col-meta text-nowrap">{{ $item->category->boq_part ?? '' }}</td>
                    <td class="catalog-col-meta">{{ $item->category->name ?? '' }}</td>
                    <td class="asvi-num{{ $zero($item->ledger_beginning ?? 0) }}">{{ $fmt($item->ledger_beginning ?? 0) }}</td>
                    <td class="asvi-num{{ $zero($item->ledger_delivered ?? 0) }}">{{ $fmt($item->ledger_delivered ?? 0) }}</td>
                    <td class="asvi-num{{ $zero($item->ledger_issued ?? 0) }}">{{ $fmt($item->ledger_issued ?? 0) }}</td>
                    <td class="asvi-num{{ $zero($item->ledger_adjustments ?? 0) }}">{{ $fmt($item->ledger_adjustments ?? 0) }}</td>
                    <td class="asvi-num catalog-col-onhand">{{ $fmt($item->current_stock) }}</td>
                    <td class="asvi-num{{ $zero($item->min_stock_level) }}">{{ $fmt($item->min_stock_level) }}</td>
                    <td class="text-nowrap">
                        <span class="catalog-status catalog-status-{{ $statusKey($ledgerStatus) }}">
                            <span class="catalog-dot catalog-dot-{{ $statusKey($ledgerStatus) }}"></span>{{ $ledgerStatusText[$ledgerStatus] ?? $ledgerStatus }}
                        </span>
                        @unless($item->is_active)
                            <span class="badge text-bg-secondary ms-1">Inactive</span>
                        @endunless
                    </td>
                    <td class="text-center">@include('items.partials.qr-button', ['item' => $item])</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
