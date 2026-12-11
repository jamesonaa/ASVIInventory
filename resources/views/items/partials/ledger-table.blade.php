{{-- Same columns as the "Stock On Hand" tab of the ASVI Inventory Ledger Google Sheet. --}}
{{-- Display names only; the status values from the sheet stay OK / Reorder. --}}
@php $ledgerStatusText = ['OK' => 'Approved', 'Reorder' => 'Pending']; @endphp
{{-- Phone: one compact row per item (code, name, on hand, status). --}}
<div class="d-md-none">
    @foreach($items as $item)
        @php $ledgerStatus = \App\Services\Ledger\StockStatus::label($item->current_stock, $item->min_stock_level); @endphp
        <a href="{{ route('items.show', $item) }}" class="d-flex justify-content-between align-items-center gap-2 px-1 py-2 border-bottom text-decoration-none text-dark {{ $item->is_active ? '' : 'opacity-75' }}">
            <span style="min-width: 0;">
                <span class="d-block asvi-code small text-muted">{{ $item->sku }}</span>
                <span class="d-block fw-semibold">{{ $item->name }}</span>
                @if($item->spec)<span class="d-block small text-muted">{{ $item->spec }}</span>@endif
            </span>
            <span class="text-end flex-shrink-0">
                <span class="d-block fw-bold fs-5">{{ \App\Models\Item::formatQuantity((float) $item->current_stock, $item->unit) }} <small class="fw-normal text-muted fs-6">{{ $item->unit }}</small></span>
                <span class="badge {{ \App\Services\Ledger\StockStatus::badgeClass($ledgerStatus) }}">{{ $ledgerStatusText[$ledgerStatus] ?? $ledgerStatus }}</span>
            </span>
        </a>
    @endforeach
</div>
<div class="table-responsive d-none d-md-block">
    <table class="table asvi-table table-hover table-sm mb-0">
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
                <th class="asvi-num">On Hand</th>
                <th class="asvi-num">Reorder Level</th>
                <th>Status</th>
                <th class="text-center">QR</th>
            </tr>
        </thead>
        <tbody>
            @foreach($items as $item)
                @php
                    $fmt = fn ($v) => \App\Models\Item::formatQuantity((float) $v, $item->unit);
                    $ledgerStatus = \App\Services\Ledger\StockStatus::label($item->current_stock, $item->min_stock_level);
                @endphp
                <tr class="{{ $item->is_active ? '' : 'opacity-75' }}">
                    <td class="asvi-code fw-semibold text-nowrap">{{ $item->sku }}</td>
                    <td>
                        <a href="{{ route('items.show', $item) }}" class="fw-semibold text-decoration-none text-dark">{{ $item->name }}</a>
                    </td>
                    <td class="small text-muted">{{ $item->spec }}</td>
                    <td class="font-monospace">{{ $item->unit }}</td>
                    <td class="small text-nowrap">{{ $item->category->boq_part ?? '' }}</td>
                    <td class="small">{{ $item->category->name ?? '' }}</td>
                    <td class="asvi-num">{{ $fmt($item->ledger_beginning ?? 0) }}</td>
                    <td class="asvi-num">{{ $fmt($item->ledger_delivered ?? 0) }}</td>
                    <td class="asvi-num">{{ $fmt($item->ledger_issued ?? 0) }}</td>
                    <td class="asvi-num">{{ $fmt($item->ledger_adjustments ?? 0) }}</td>
                    <td class="asvi-num fw-bold">{{ $fmt($item->current_stock) }}</td>
                    <td class="asvi-num text-muted">{{ $fmt($item->min_stock_level) }}</td>
                    <td class="text-nowrap">
                        <span class="badge {{ \App\Services\Ledger\StockStatus::badgeClass($ledgerStatus) }}">{{ $ledgerStatusText[$ledgerStatus] ?? $ledgerStatus }}</span>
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
