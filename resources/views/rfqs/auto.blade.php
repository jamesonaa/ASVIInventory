@extends('layouts.app')

@section('title', 'Auto-generate RFQs')
@section('page-title', 'Auto-generate RFQs')
@section('page-subtitle', $jo->job_order_no)

@php
    use App\Models\Item;
    $peso = fn ($v) => number_format((float) $v, 2);
@endphp

@section('content')
    <div class="asvi-page-header">
        <div>
            <div class="asvi-page-context"><a href="{{ route('job-orders.show', $jo) }}">{{ $jo->job_order_no }} {{ $jo->client_name }}</a> &rsaquo; Auto-generate RFQs</div>
            <h2 class="h1 mb-0">Cheapest supplier per item</h2>
            <div class="small text-muted">From the General Pricelist{{ $readAt ? ', read '.$readAt->timezone('Asia/Manila')->format('M j, Y g:i A') : '' }}. Change any supplier{{ $seesPrices ? ' or price' : '' }}, then make the RFQs. Nothing is sent yet.</div>
        </div>
        <a href="{{ route('rfqs.auto', [$jo, 'refresh' => 1]) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-arrow-clockwise me-1"></i>Read the pricelist again</a>
    </div>

    @if($problem)
        <div class="alert alert-warning small">Could not read the pricelist: {{ $problem }} {{ $readAt ? 'The suppliers below are from the last time it was read.' : 'You can still choose the suppliers yourself.' }}</div>
    @endif
    @if($errors->any())<div class="alert alert-danger small">{{ $errors->first() }}</div>@endif

    @if($rows->isEmpty())
        <div class="asvi-card p-4 text-center small text-muted">Nothing to buy: everything is in stock or already on order.</div>
    @else
    <form method="POST" action="{{ route('rfqs.auto.store', $jo) }}" class="asvi-card" id="autoForm">
        @csrf
        <div class="p-3">
        @foreach($rows->groupBy(fn ($row) => $row->material->section, preserveKeys: true) as $section => $group)
        <x-boq-section :title="$section" class="auto-section">
        <table class="table asvi-table align-middle mb-0" style="min-width: 58rem; table-layout: fixed">
            <thead><tr><th style="width:2.5rem"></th><th>Item</th><th class="text-end" style="width:6rem">To buy</th><th style="width:26rem">Supplier</th>@if($seesPrices)<th class="text-end" style="width:9rem">Unit price</th><th class="text-end" style="width:8rem">Total</th>@endif</tr></thead>
            <tbody>
            @foreach($group as $i => $row)
                @php
                    $m = $row->material;
                    $best = $row->offers->first();
                    $usual = $m->item?->defaultSupplier?->is_active ? 'supplier:'.$m->item->default_supplier_id : '';
                    $from = old("lines.$i.from", $row->pick ? 'list:'.$row->pick['key'] : $usual);
                    $include = old('lines') !== null ? (bool) old("lines.$i.include") : $from !== '' && ! $row->asked;
                @endphp
                <tr class="auto-line" data-qty="{{ (float) $m->to_order }}">
                    <td><input type="hidden" name="lines[{{ $i }}][key]" value="{{ $m->key }}"><input type="checkbox" class="form-check-input" name="lines[{{ $i }}][include]" value="1" @checked($include) aria-label="Include {{ $m->description }}"></td>
                    <td>{{ $m->description }}
                        @if($row->asked)<div class="small text-muted">Already asked: {{ $row->asked }}</div>@endif
                        @if($row->pick && ! $m->item)<div class="small text-warning-emphasis"><i class="bi bi-exclamation-triangle"></i> Matched by name. Check that this is the right product.</div>@endif
                    </td>
                    <td class="asvi-num">{{ Item::formatQuantity($m->to_order, $m->unit) }} {{ $m->unit }}</td>
                    <td>
                        <select name="lines[{{ $i }}][from]" class="form-select form-select-sm auto-from @error("lines.$i.from") is-invalid @enderror" aria-label="Supplier of {{ $m->description }}">
                            <option value="">Choose the supplier</option>
                            @if($best)<optgroup label="{{ $row->pick ? 'In the pricelist, cheapest first' : 'Similar products in the pricelist' }}">
                                @foreach($row->offers as $o)
                                    <option value="list:{{ $o['key'] }}" @if($seesPrices) data-price="{{ $o['price'] }}" @endif data-product="{{ $o['product'] }}" @selected($from === 'list:'.$o['key'])>{{ $o['supplier'] }}{{ $seesPrices ? ': '.$peso($o['price']).($o['unit'] ? ' per '.$o['unit'] : '').', '.$o['vat'] : '' }}{{ $o['availability'] ? ', '.mb_strtolower($o['availability']) : '' }}{{ $m->item ? '' : ' ('.$o['product'].')' }}</option>
                                @endforeach
                            </optgroup>@endif
                            <optgroup label="Choose yourself">
                                @foreach($suppliers as $s)<option value="supplier:{{ $s->id }}" @selected($from === 'supplier:'.$s->id)>{{ $s->name }}</option>@endforeach
                            </optgroup>
                        </select>
                        @if(! $m->item)<div class="small auto-product"></div>@endif
                        @if(! $best)<div class="small text-muted">Not in the pricelist.{{ $seesPrices ? ' Type the price if you know it.' : ' Choose who to ask.' }}</div>
                        @elseif(! $row->pick)<div class="small text-warning-emphasis">No exact match. Similar products are in the list: choose one if it is right.</div>
                        @elseif(! $best['in_stock'])<div class="small text-danger">{{ $best['supplier'] }} lists this as {{ mb_strtolower($best['availability']) }}.</div>
                        @elseif($row->offers->pluck('supplier')->unique()->count() === 1)<div class="small text-muted">Only this supplier has it in the pricelist.</div>@endif
                        @if($row->pick && $row->maybe)<div class="small text-warning-emphasis">{{ $row->maybe['supplier'] }} may be cheaper{{ $seesPrices ? ': '.$peso($row->maybe['price']) : '' }}, but its list does not say if VAT is included.</div>@endif
                    </td>
                    @if($seesPrices)
                    <td><input type="number" name="lines[{{ $i }}][price]" value="{{ old("lines.$i.price", $row->pick['price'] ?? '') }}" min="0.01" step="0.01" class="form-control form-control-sm text-end auto-price @error("lines.$i.price") is-invalid @enderror" aria-label="Unit price of {{ $m->description }}"></td>
                    <td class="asvi-num" data-total>—</td>
                    @endif
                </tr>
            @endforeach
            </tbody>
        </table>
        </x-boq-section>
        @endforeach
        </div>
        @if($seesPrices)<div class="px-3 pb-3 text-end fw-bold">Expected total (PHP), prices as listed: <span class="fs-5" id="autoTotal">—</span></div>@endif
        <div class="p-3 d-flex flex-wrap justify-content-between align-items-center gap-2 border-top">
            <span class="small text-muted">Makes one RFQ per supplier. Ticked items leave any other RFQ not sent yet.{{ $seesPrices ? ' Prices stay in the app and are not shown to suppliers.' : '' }}</span>
            <button class="btn btn-asvi-primary">Make RFQs</button>
        </div>
    </form>
    @endif
@endsection

@push('scripts')
<script>
(function () {
    const form = document.getElementById('autoForm');
    if (!form) return;
    const totalBox = document.getElementById('autoTotal'); // only for accounts that see prices
    const peso = new Intl.NumberFormat('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    function calc() {
        let total = 0;
        form.querySelectorAll('.auto-line').forEach(function (row) {
            const chosen = row.querySelector('.auto-from').selectedOptions[0];
            const product = row.querySelector('.auto-product');
            if (product) product.textContent = chosen.dataset.product || '';
            const on = row.querySelector('input[type=checkbox]').checked;
            if (!totalBox) return;
            const price = parseFloat(row.querySelector('.auto-price').value);
            const sum = Math.round(price * parseFloat(row.dataset.qty) * 100) / 100;
            row.querySelector('[data-total]').textContent = on && price > 0 ? peso.format(sum) : '—';
            if (on && price > 0) total += sum;
        });
        form.querySelectorAll('.auto-section').forEach(function (section) {
            const lines = section.querySelectorAll('.auto-line');
            const ticked = section.querySelectorAll('.auto-line input[type=checkbox]:checked').length;
            section.querySelector('.boq-head').lastElementChild.textContent = ticked + ' of ' + lines.length + ' ticked';
        });
        if (totalBox) totalBox.textContent = total > 0 ? peso.format(total) : '—';
    }
    form.addEventListener('change', function (e) {
        // Another supplier, another price: take the listed one, or leave it to be typed.
        if (e.target.classList.contains('auto-from')) {
            const row = e.target.closest('tr');
            if (totalBox) row.querySelector('.auto-price').value = e.target.selectedOptions[0].dataset.price || '';
            row.querySelector('input[type=checkbox]').checked = e.target.value !== '';
        }
        calc();
    });
    form.addEventListener('input', calc);
    calc();
    const wrong = form.querySelector('.is-invalid');
    if (wrong) wrong.scrollIntoView({ block: 'center' });
})();
</script>
@endpush
