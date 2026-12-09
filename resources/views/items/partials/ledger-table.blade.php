{{-- Same columns as the "Stock On Hand" tab of the ASVI Inventory Ledger Google Sheet. --}}
<div class="table-responsive">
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
                        <span class="badge {{ \App\Services\Ledger\StockStatus::badgeClass($ledgerStatus) }}">{{ $ledgerStatus }}</span>
                        @unless($item->is_active)
                            <span class="badge text-bg-secondary ms-1">Inactive</span>
                        @endunless
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
