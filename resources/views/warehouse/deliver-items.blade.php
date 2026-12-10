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

        <h2 class="h1 mb-1">Client details</h2>
        <p class="small text-muted mb-3">One form per client: enter how many of each item goes to that client.</p>

        @if($items->isEmpty())
            <div class="asvi-card p-4 text-center small text-muted mb-3">No items have stock right now.</div>
        @endif

        @foreach($clients as $client)
            <section class="wh-cform mb-3" data-client="{{ $client->id }}">
                <div class="wh-cform-head">
                    <div class="d-flex align-items-start justify-content-between gap-2">
                        <div class="min-w-0">
                            <div class="wh-cform-step">Client {{ $loop->iteration }} of {{ $clients->count() }}</div>
                            <div class="fw-bold text-truncate fs-6"><i class="bi bi-building me-1"></i>{{ $client->name }}</div>
                        </div>
                        <span class="wh-cform-count" data-count>No items yet</span>
                    </div>
                    <div class="small wh-cform-meta">{{ $client->address ?: 'No address on file' }}</div>
                    @if($client->contact_person || $client->contact_mobile)
                        <div class="small wh-cform-meta"><i class="bi bi-telephone me-1"></i>{{ trim($client->contact_person.' '.$client->contact_mobile) }}</div>
                    @endif
                </div>

                @if($items->isNotEmpty())
                    <div class="px-3 pt-3">
                        <input type="search" class="form-control form-control-sm" data-filter placeholder="Find item or code" aria-label="Find item for {{ $client->name }}">
                    </div>
                    <div class="wh-scroll">
                        @foreach($items as $item)
                            @php
                                $avail = $item->available_stock;
                                $min = (float) $item->min_stock_level;
                                $low = $min > 0 && $avail <= $min;
                                $unit = $item->unit;
                                $step = \App\Models\Item::allowsDecimals($unit) ? '0.01' : '1';
                            @endphp
                            <div class="wh-dl-item" data-item="{{ $item->id }}" data-text="{{ strtolower($item->sku.' '.$item->name) }}" data-available="{{ $avail }}">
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
                                <div class="input-group wh-dl-qty">
                                    <input type="number" class="form-control text-end wh-qty" name="qty[{{ $client->id }}][{{ $item->id }}]"
                                           value="{{ old('qty.'.$client->id.'.'.$item->id) }}" min="0" max="{{ $avail }}" step="{{ $step }}" inputmode="decimal"
                                           placeholder="0" aria-label="Quantity of {{ $item->name }} for {{ $client->name }}">
                                    <span class="input-group-text">{{ $unit }}</span>
                                </div>
                            </div>
                        @endforeach
                        <div class="p-4 text-center small text-muted d-none" data-nomatch>No item matches your search.</div>
                    </div>
                @endif
            </section>
        @endforeach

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
    const forms = Array.from(document.querySelectorAll('.wh-cform'));
    const rows = Array.from(document.querySelectorAll('.wh-dl-item'));
    const lineCount = document.getElementById('lineCount');
    const ok = document.getElementById('okBtn');

    function fmt(n) { return (Math.round(n * 100) / 100).toLocaleString(); }

    function refresh() {
        // Stock is shared: total each item over every client's form.
        const totals = {};
        rows.forEach(function (r) {
            const v = parseFloat(r.querySelector('.wh-qty').value) || 0;
            totals[r.dataset.item] = (totals[r.dataset.item] || 0) + v;
        });
        let lines = 0, over = 0;
        rows.forEach(function (r) {
            const avail = parseFloat(r.dataset.available) || 0;
            const mine = parseFloat(r.querySelector('.wh-qty').value) || 0;
            const total = totals[r.dataset.item] || 0;
            const alert = r.querySelector('[data-alert]');
            let msg = '';
            if (mine > 0 && total > avail) {
                msg = 'Not enough stock: ' + fmt(total) + ' entered for all clients, ' + fmt(avail) + ' available';
            } else if (mine > 0 && avail - total <= 0) {
                msg = 'This uses all remaining stock';
            }
            alert.classList.toggle('d-none', msg === '');
            alert.classList.toggle('wh-label-alert', total > avail);
            alert.classList.toggle('wh-label-warn', total <= avail);
            alert.querySelector('span').textContent = msg;
            r.classList.toggle('is-picked', mine > 0);
            r.classList.toggle('is-over', mine > 0 && total > avail);
            if (mine > 0) lines++;
            if (mine > 0 && total > avail) over++;
        });
        forms.forEach(function (f) {
            const n = f.querySelectorAll('.wh-dl-item.is-picked').length;
            const c = f.querySelector('[data-count]');
            c.textContent = n ? n + ' item' + (n === 1 ? '' : 's') : 'No items yet';
            c.classList.toggle('has-items', n > 0);
        });
        lineCount.textContent = lines ? '(' + lines + ' line' + (lines === 1 ? '' : 's') + ')' : '';
        ok.disabled = lines === 0 || over > 0;
    }

    rows.forEach(function (r) { r.querySelector('.wh-qty').addEventListener('input', refresh); });
    forms.forEach(function (f) {
        const filter = f.querySelector('[data-filter]');
        if (!filter) return;
        const mine = Array.from(f.querySelectorAll('.wh-dl-item'));
        const noMatch = f.querySelector('[data-nomatch]');
        filter.addEventListener('input', function () {
            const q = filter.value.trim().toLowerCase();
            let shown = 0;
            mine.forEach(function (r) {
                const hit = q === '' || r.dataset.text.indexOf(q) !== -1 || r.classList.contains('is-picked');
                r.classList.toggle('d-none', !hit);
                if (hit) shown++;
            });
            noMatch.classList.toggle('d-none', shown > 0);
        });
    });
    refresh();
})();
</script>
@endpush
