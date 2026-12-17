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

    <form method="POST" action="{{ route('warehouse.deliver.store') }}" id="deliverForm" data-unsaved-guard @if($errors->any()) data-unsaved-start-dirty @endif>
        @csrf
        <input type="hidden" name="batch_key" value="{{ old('batch_key', $batchKey) }}">
        @foreach($clients as $client)
            <input type="hidden" name="clients[]" value="{{ $client->id }}">
        @endforeach

        <h2 class="h1 mb-1">Client details</h2>
        <p class="small text-muted mb-3">One form per client. Enter the quantity of each item that goes to that client.</p>

        @foreach($clients as $client)
            @php $open = $loop->first || $errors->any(); @endphp
            <section class="asvi-card mb-3 wh-client-form" data-client="{{ $client->id }}">
                <button type="button" class="wh-client-head {{ $open ? '' : 'collapsed' }}" data-bs-toggle="collapse"
                        data-bs-target="#clientForm{{ $client->id }}" aria-expanded="{{ $open ? 'true' : 'false' }}" aria-controls="clientForm{{ $client->id }}">
                    <span class="wh-client-no">{{ $loop->iteration }}</span>
                    <span class="min-w-0 flex-grow-1 text-start">
                        <span class="d-block fw-bold text-truncate">{{ $client->name }}</span>
                        <span class="d-block small text-muted text-truncate">{{ $client->address ?: 'No address on file' }}</span>
                        @if($client->contact_person || $client->contact_mobile)
                            <span class="d-block small text-truncate"><i class="bi bi-telephone me-1 text-muted"></i>{{ trim($client->contact_person.' '.$client->contact_mobile) }}</span>
                        @endif
                    </span>
                    <span class="wh-client-count" data-count>No items yet</span>
                    <i class="bi bi-chevron-down wh-client-chev"></i>
                </button>

                <div class="collapse {{ $open ? 'show' : '' }}" id="clientForm{{ $client->id }}">
                    <div class="px-3 py-2 border-top border-bottom d-flex flex-wrap gap-2 justify-content-between align-items-center bg-light-subtle">
                        <span class="fw-bold small">Items with stock <span class="text-muted fw-normal">({{ $items->count() }})</span></span>
                        <input type="search" class="form-control form-control-sm wh-item-filter" data-unsaved-ignore placeholder="Find item or code" aria-label="Find item for {{ $client->name }}">
                    </div>
                    @forelse($items as $item)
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
                            <div class="wh-dl-qtys">
                                <div class="input-group">
                                    <input type="number" class="form-control text-end wh-qty" name="qty[{{ $client->id }}][{{ $item->id }}]"
                                           value="{{ old('qty.'.$client->id.'.'.$item->id) }}" min="0" max="{{ $avail }}" step="{{ $step }}" inputmode="decimal"
                                           placeholder="0" aria-label="Quantity of {{ $item->name }} for {{ $client->name }}">
                                    <span class="input-group-text">{{ $unit }}</span>
                                </div>
                            </div>
                        </div>
                    @empty
                        <div class="p-4 text-center small text-muted">No items have stock right now.</div>
                    @endforelse
                    <div class="p-4 text-center small text-muted d-none" data-nomatch>No item matches your search.</div>
                </div>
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
    const forms = Array.from(document.querySelectorAll('.wh-client-form'));
    const rows = Array.from(document.querySelectorAll('.wh-dl-item'));
    const lineCount = document.getElementById('lineCount');
    const ok = document.getElementById('okBtn');
    function fmt(n) { return (Math.round(n * 100) / 100).toLocaleString(); }

    function refresh() {
        // Stock is shared: add up what every client form asks for, per item.
        const totals = {};
        rows.forEach(function (r) {
            const v = parseFloat(r.querySelector('.wh-qty').value) || 0;
            totals[r.dataset.item] = (totals[r.dataset.item] || 0) + v;
        });
        let picked = 0, over = 0;
        rows.forEach(function (r) {
            const mine = parseFloat(r.querySelector('.wh-qty').value) || 0;
            const avail = parseFloat(r.dataset.available) || 0;
            const total = totals[r.dataset.item] || 0;
            const alert = r.querySelector('[data-alert]');
            let msg = '';
            if (total > avail) {
                msg = 'Not enough stock: ' + fmt(total) + ' entered for all clients, ' + fmt(avail) + ' available';
            } else if (mine > 0 && total >= avail) {
                msg = 'This uses all remaining stock';
            } else if (mine === 0 && total > 0) {
                msg = fmt(avail - total) + ' left after the other clients';
            }
            alert.classList.toggle('d-none', msg === '');
            alert.classList.toggle('wh-label-alert', total > avail);
            alert.classList.toggle('wh-label-warn', total <= avail);
            alert.querySelector('span').textContent = msg;
            r.classList.toggle('is-picked', mine > 0);
            r.classList.toggle('is-over', mine > 0 && total > avail);
            if (mine > 0) picked++;
            if (mine > 0 && total > avail) over++;
        });
        forms.forEach(function (f) {
            const n = f.querySelectorAll('.wh-dl-item.is-picked').length;
            const bad = f.querySelectorAll('.wh-dl-item.is-over').length;
            const c = f.querySelector('[data-count]');
            c.textContent = n ? n + ' item' + (n === 1 ? '' : 's') : 'No items yet';
            c.classList.toggle('has-items', n > 0 && !bad);
            c.classList.toggle('has-error', bad > 0);
        });
        lineCount.textContent = picked ? '(' + picked + ' line' + (picked === 1 ? '' : 's') + ')' : '';
        ok.disabled = picked === 0 || over > 0;
    }

    rows.forEach(function (r) { r.querySelector('.wh-qty').addEventListener('input', refresh); });
    forms.forEach(function (f) {
        const filter = f.querySelector('.wh-item-filter');
        const mine = Array.from(f.querySelectorAll('.wh-dl-item'));
        const none = f.querySelector('[data-nomatch]');
        filter.addEventListener('input', function () {
            const q = filter.value.trim().toLowerCase();
            let shown = 0;
            mine.forEach(function (r) {
                const hit = q === '' || r.dataset.text.indexOf(q) !== -1 || r.classList.contains('is-picked');
                r.classList.toggle('d-none', !hit);
                if (hit) shown++;
            });
            none.classList.toggle('d-none', shown > 0 || mine.length === 0);
        });
    });
    refresh();
})();
</script>
@endpush
