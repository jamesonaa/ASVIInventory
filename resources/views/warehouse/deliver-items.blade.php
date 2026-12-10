@extends('layouts.app')

@section('title', 'Deliver: items')
@section('page-title', 'Deliver')
@section('page-subtitle', 'Enter what goes to each client')

@include('warehouse._styles')

@section('content')
    <div class="asvi-page-context mb-2">
        <a href="{{ route('warehouse.dashboard') }}">Dashboard</a> &rsaquo;
        <a href="{{ route('warehouse.deliver.index', ['clients' => $clients->pluck('id')->all()]) }}">Deliver</a> &rsaquo; Client details
    </div>

    <form method="POST" action="{{ route('warehouse.deliver.store') }}" id="deliverForm">
        @csrf
        <input type="hidden" name="batch_key" value="{{ old('batch_key', $batchKey) }}">
        @foreach($clients as $client)
            <input type="hidden" name="clients[]" value="{{ $client->id }}">
        @endforeach

        <h2 class="h1 mb-2">Client details</h2>
        <div class="wh-client-cards mb-3">
            @foreach($clients as $client)
                <div class="wh-client-card">
                    <div class="fw-bold text-truncate"><i class="bi bi-building me-1 text-muted"></i>{{ $client->name }}</div>
                    <div class="small text-muted">{{ $client->address ?: 'No address on file' }}</div>
                    @if($client->contact_person || $client->contact_mobile)
                        <div class="small"><i class="bi bi-telephone me-1 text-muted"></i>{{ trim($client->contact_person.' '.$client->contact_mobile) }}</div>
                    @endif
                </div>
            @endforeach
        </div>

        <div class="asvi-card mb-3">
            <div class="px-3 py-2 border-bottom d-flex flex-wrap gap-2 justify-content-between align-items-center">
                <span class="fw-bold small">Items with stock <span class="text-muted fw-normal">({{ $items->count() }})</span></span>
                <input type="search" id="itemFilter" class="form-control form-control-sm wh-item-filter" placeholder="Find item or code" aria-label="Find item">
            </div>

            <div class="wh-scroll" id="itemList">
                @forelse($items as $item)
                    @php
                        $avail = $item->available_stock;
                        $min = (float) $item->min_stock_level;
                        $low = $min > 0 && $avail <= $min;
                        $unit = $item->unit;
                        $step = \App\Models\Item::allowsDecimals($unit) ? '0.01' : '1';
                    @endphp
                    <div class="wh-dl-item" data-text="{{ strtolower($item->sku.' '.$item->name) }}" data-available="{{ $avail }}" data-unit="{{ $unit }}">
                        <div class="min-w-0">
                            <span class="font-monospace small text-muted">{{ $item->sku }}</span>
                            <span class="d-block fw-semibold">{{ $item->name }}</span>
                            <div class="d-flex flex-wrap gap-1 mt-1">
                                <span class="wh-label wh-label-info"><i class="bi bi-box-seam me-1"></i>{{ \App\Models\Item::formatQuantity($avail, $unit) }} {{ $unit }} available</span>
                                @if($low)
                                    <span class="wh-label wh-label-warn"><i class="bi bi-bell me-1"></i>Reminder: low stock, reorder soon</span>
                                @endif
                                <span class="wh-label wh-label-alert d-none" data-alert><i class="bi bi-exclamation-triangle me-1"></i><span></span></span>
                            </div>
                        </div>
                        <div class="wh-dl-qtys">
                            @foreach($clients as $client)
                                <div class="input-group input-group-sm">
                                    @if($clients->count() > 1)
                                        <span class="input-group-text wh-dl-client" title="{{ $client->name }}">{{ \Illuminate\Support\Str::limit($client->name, 14) }}</span>
                                    @endif
                                    <input type="number" class="form-control text-end wh-qty" name="qty[{{ $client->id }}][{{ $item->id }}]"
                                           value="{{ old('qty.'.$client->id.'.'.$item->id) }}" min="0" max="{{ $avail }}" step="{{ $step }}" inputmode="decimal"
                                           placeholder="0" aria-label="Quantity of {{ $item->name }} for {{ $client->name }}">
                                    <span class="input-group-text">{{ $unit }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @empty
                    <div class="p-4 text-center small text-muted">No items have stock right now.</div>
                @endforelse
                <div class="p-4 text-center small text-muted d-none" id="noMatch">No item matches your search.</div>
            </div>
        </div>

        <div class="d-flex gap-2 wh-receive-actions">
            <a href="{{ route('warehouse.deliver.index', ['clients' => $clients->pluck('id')->all()]) }}" class="btn btn-outline-secondary flex-fill py-2">
                <i class="bi bi-arrow-left me-1"></i>Back
            </a>
            <button type="submit" class="btn btn-asvi-primary flex-fill py-2" id="okBtn">
                <i class="bi bi-check2-circle me-1"></i>OK <span id="lineCount" class="small opacity-75"></span>
            </button>
        </div>
        <p class="small text-muted mt-2 mb-0">OK sets these items aside for the clients. They come out of stock (sheet Issued tab) when the delivery is dispatched.</p>
    </form>
@endsection

@push('scripts')
<script>
(function () {
    const rows = Array.from(document.querySelectorAll('.wh-dl-item'));
    const filter = document.getElementById('itemFilter');
    const noMatch = document.getElementById('noMatch');
    const lineCount = document.getElementById('lineCount');
    const ok = document.getElementById('okBtn');

    function fmt(n) { return (Math.round(n * 100) / 100).toLocaleString(); }

    function check(row) {
        const avail = parseFloat(row.dataset.available) || 0;
        let total = 0;
        row.querySelectorAll('.wh-qty').forEach(function (i) { total += parseFloat(i.value) || 0; });
        const alert = row.querySelector('[data-alert]');
        let msg = '';
        if (total > avail) {
            msg = 'Not enough stock: ' + fmt(total) + ' entered, ' + fmt(avail) + ' available';
        } else if (total > 0 && avail - total <= 0) {
            msg = 'This uses all remaining stock';
        }
        alert.classList.toggle('d-none', msg === '');
        alert.classList.toggle('wh-label-alert', total > avail);
        alert.classList.toggle('wh-label-warn', total <= avail);
        alert.querySelector('span').textContent = msg;
        row.classList.toggle('is-picked', total > 0);
        row.classList.toggle('is-over', total > avail);
        return { picked: total > 0, over: total > avail };
    }

    function refresh() {
        let picked = 0, over = 0;
        rows.forEach(function (r) { const s = check(r); if (s.picked) picked++; if (s.over) over++; });
        lineCount.textContent = picked ? '(' + picked + ' item' + (picked === 1 ? '' : 's') + ')' : '';
        ok.disabled = picked === 0 || over > 0;
    }

    rows.forEach(function (r) { r.querySelectorAll('.wh-qty').forEach(function (i) { i.addEventListener('input', refresh); }); });
    filter.addEventListener('input', function () {
        const q = filter.value.trim().toLowerCase();
        let shown = 0;
        rows.forEach(function (r) {
            const hit = q === '' || r.dataset.text.indexOf(q) !== -1 || r.classList.contains('is-picked');
            r.classList.toggle('d-none', !hit);
            if (hit) shown++;
        });
        noMatch.classList.toggle('d-none', shown > 0 || rows.length === 0);
    });
    refresh();
})();
</script>
@endpush
