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

        {{-- Scan an item's QR label into the client form that is open --}}
        <div class="asvi-card mb-3">
            <div class="wh-scanbar">
                <button type="button" class="btn btn-asvi-primary" data-bs-toggle="modal" data-bs-target="#dlQrModal"><i class="bi bi-qr-code-scan me-1"></i>Scan QR</button>
                <span class="wh-scan-target me-auto">Scanning for: <b data-scan-target>{{ $clients->first()->name ?? '' }}</b><br><span class="small">Open another client's form to scan for them. Scanned items move to the top, ready to edit.</span></span>
                <button type="button" class="btn btn-outline-secondary" id="dlUndoScan" disabled><i class="bi bi-arrow-counterclockwise me-1"></i>Undo last scan</button>
                <span data-asvi-sound-toggle></span>
            </div>
        </div>
        <datalist id="dlItemOptions">
            @foreach($items as $item)
                <option value="{{ $item->sku }} | {{ $item->name }}" data-sku="{{ strtoupper($item->sku) }}"></option>
            @endforeach
        </datalist>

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
                    <div data-scanned-list></div>
                    @forelse($items as $item)
                        @php
                            $avail = $item->available_stock;
                            $min = (float) $item->min_stock_level;
                            $low = $min > 0 && $avail <= $min;
                            $unit = $item->unit;
                            $step = \App\Models\Item::allowsDecimals($unit) ? '0.01' : '1';
                        @endphp
                        <div class="wh-dl-item" data-item="{{ $item->id }}" data-sku="{{ strtoupper($item->sku) }}" data-text="{{ strtolower($item->sku.' '.$item->name) }}" data-available="{{ $avail }}">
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

    {{-- Scan an item's QR label (camera, photo, USB scanner or typing) --}}
    <div class="modal fade" id="dlQrModal" tabindex="-1" aria-labelledby="dlQrModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-fullscreen-sm-down">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title fs-6 fw-bold" id="dlQrModalLabel">Scan for <span data-scan-target>{{ $clients->first()->name ?? '' }}</span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <video id="dlQrVideo" class="wh-video d-none mb-2" playsinline muted></video>
                    <div id="dlQrNote" class="small text-muted mb-2"></div>
                    <label class="btn btn-outline-primary w-100 mb-3" for="dlQrPhoto" style="min-height: 44px;"><i class="bi bi-camera me-1"></i>Take a photo of the label</label>
                    <input type="file" id="dlQrPhoto" accept="image/*" capture="environment" class="d-none">
                    <label for="dlQrInput" class="form-label small fw-semibold">Or scan with a handheld scanner / type the item code</label>
                    <div class="input-group">
                        <input type="text" id="dlQrInput" class="form-control" placeholder="ASVI-QR-… or item code" autocomplete="off">
                        <button class="btn btn-outline-secondary" type="button" id="dlQrGo">Add</button>
                    </div>
                    <div id="dlQrResult" class="small mt-2" role="status" aria-live="polite"></div>
                </div>
                <div class="modal-footer">
                    <span class="me-auto" data-asvi-sound-toggle></span>
                    <button type="button" class="btn btn-outline-secondary" id="dlUndoScanModal" disabled><i class="bi bi-arrow-counterclockwise me-1"></i>Undo last scan</button>
                    <button type="button" class="btn btn-asvi-primary" data-bs-dismiss="modal">Done</button>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script src="{{ asset('vendor/jsqr/jsQR.js') }}"></script>
<script src="{{ asset('js/asvi-qr-scanner.js') }}"></script>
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
                const hit = q === '' || r.dataset.text.indexOf(q) !== -1 || r.classList.contains('is-picked') || r.classList.contains('is-scanned');
                r.classList.toggle('d-none', !hit);
                if (hit) shown++;
            });
            none.classList.toggle('d-none', shown > 0 || mine.length === 0);
        });
    });
    refresh();

    // ---- Scan an item into the open client's form; every scanned row stays editable ----
    const form = document.getElementById('deliverForm');
    const qrModal = document.getElementById('dlQrModal');
    const qrInput = document.getElementById('dlQrInput');
    const qrResult = document.getElementById('dlQrResult');
    const qrVideo = document.getElementById('dlQrVideo');
    const qrNote = document.getElementById('dlQrNote');
    const options = {};
    document.querySelectorAll('#dlItemOptions option').forEach(function (o) { options[o.value] = o.dataset.sku; });
    window.AsviQrLookupUrl = @json(route('qr.lookup'));
    let active = forms[0] || null, cam = null;
    const undo = [];
    const undoBtns = [document.getElementById('dlUndoScan'), document.getElementById('dlUndoScanModal')];

    function clientName(f) { return f.querySelector('.wh-client-head .fw-bold').textContent.trim(); }
    function setActive(f) {
        if (!f || f === active) return;
        active = f;
        document.querySelectorAll('[data-scan-target]').forEach(function (el) { el.textContent = clientName(f); });
    }
    forms.forEach(function (f) {
        f.addEventListener('focusin', function () { setActive(f); });
        f.addEventListener('click', function () { setActive(f); });
        f.querySelector('.collapse').addEventListener('shown.bs.collapse', function () { setActive(f); });
    });

    function say(kind, text) {
        qrResult.className = 'small mt-2 ' + (kind === 'error' ? 'text-danger' : kind === 'ok' ? 'text-success fw-semibold' : 'text-muted');
        qrResult.textContent = text;
    }
    function paintUndo() { undoBtns.forEach(function (b) { b.disabled = undo.length === 0; }); }
    function forget(row) {
        for (let i = undo.length - 1; i >= 0; i--) { if (undo[i].row === row) undo.splice(i, 1); }
        paintUndo();
    }
    function flash(row) {
        row.classList.remove('wh-flash'); void row.offsetWidth; row.classList.add('wh-flash');
        row.scrollIntoView({ behavior: 'smooth', block: 'center' });
        if (!qrModal.classList.contains('show')) row.querySelector('.wh-qty').focus();
    }

    function pin(row) {
        const section = row.closest('.wh-client-form');
        const collapse = section.querySelector('.collapse');
        if (!collapse.classList.contains('show') && window.bootstrap) bootstrap.Collapse.getOrCreateInstance(collapse, { toggle: false }).show();
        const filter = section.querySelector('.wh-item-filter');
        if (filter.value) { filter.value = ''; filter.dispatchEvent(new Event('input')); }
        const holder = document.createElement('span');
        holder.hidden = true;
        row.parentNode.insertBefore(holder, row);
        row._holder = holder;
        section.querySelector('[data-scanned-list]').prepend(row);
        row.classList.add('is-scanned');
        row.classList.remove('d-none');
        const tools = document.createElement('div');
        tools.className = 'wh-row-tools';
        tools.setAttribute('data-tools', '');
        tools.innerHTML = '<span class="wh-scanned-tag"><i class="bi bi-qr-code"></i>Scanned</span>'
            + '<button type="button" class="btn btn-sm btn-outline-secondary" data-swap-open><i class="bi bi-arrow-left-right me-1"></i>Swap item</button>'
            + '<button type="button" class="btn btn-sm btn-outline-danger" data-remove><i class="bi bi-x-lg me-1"></i>Remove</button>'
            + '<input type="text" list="dlItemOptions" class="form-control form-control-sm d-none" data-swap data-unsaved-ignore placeholder="Find the right item" aria-label="Swap for another item" autocomplete="off">';
        row.firstElementChild.appendChild(tools);
    }
    function unpin(row) {
        const tools = row.querySelector('[data-tools]');
        if (tools) tools.remove();
        row.classList.remove('is-scanned');
        if (row._holder) { row._holder.replaceWith(row); row._holder = null; }
    }

    function addRow(section, sku, label) {
        const row = section.querySelector('.wh-dl-item[data-sku="' + sku.replace(/"/g, '') + '"]');
        const name = clientName(section);
        if (!row) {
            say('error', (label || sku) + ' has no stock right now, so it cannot go to ' + name + '.');
            if (window.AsviQr) AsviQr.feedback('error', 'No stock: ' + (label || sku));
            return null;
        }
        if (row.classList.contains('is-scanned')) {
            flash(row);
            say('info', sku + ' is already on ' + name + '\'s list. Its row is highlighted: check the quantity.');
            if (window.AsviQr) AsviQr.feedback('duplicate', 'Already scanned: ' + sku);
            return row;
        }
        const qty = row.querySelector('.wh-qty');
        pin(row);
        undo.push({ row: row, prevQty: qty.value });
        paintUndo();
        flash(row);
        if (window.AsviUnsaved) AsviUnsaved.markDirty(form);
        say('ok', 'Added ' + sku + ' for ' + name + '. Enter the quantity, or press Undo last scan.');
        if (window.AsviQr) AsviQr.feedback('ok', 'Added for ' + name + ': ' + sku);
        return row;
    }

    // Scans are handled one after another, so a fast USB scanner never loses one.
    let queue = Promise.resolve();
    function handle(code) { queue = queue.then(function () { return handleOne(code); }).catch(function () {}); return queue; }
    async function handleOne(code) {
        const raw = String(code || '').trim().toUpperCase();
        if (!raw || !active) return;
        let sku = raw, label = '';
        if (raw.indexOf('ASVI-QR-') === 0 && window.AsviQr) {
            say('info', 'Looking up ' + raw + '…');
            const res = await AsviQr.lookup(raw);
            if (!res.ok || !res.data.item) {
                say('error', (res.data && res.data.message) || 'That code could not be read.');
                AsviQr.feedback('error', qrResult.textContent);
                return;
            }
            sku = String(res.data.item.sku || '').toUpperCase();
            label = sku + ' ' + res.data.item.name;
        }
        addRow(active, sku, label);
    }

    undoBtns.forEach(function (b) {
        b.addEventListener('click', function () {
            const last = undo.pop();
            paintUndo();
            if (!last) return;
            unpin(last.row);
            last.row.querySelector('.wh-qty').value = last.prevQty;
            refresh();
            say('info', 'Undid the scan of ' + last.row.dataset.sku + '.');
            if (window.AsviQr) AsviQr.feedback('duplicate', 'Undone: ' + last.row.dataset.sku);
        });
    });

    form.addEventListener('click', function (e) {
        const row = e.target.closest('.wh-dl-item.is-scanned');
        if (!row) return;
        if (e.target.closest('[data-remove]')) {
            row.querySelector('.wh-qty').value = '';
            forget(row);
            unpin(row);
            refresh();
            if (window.AsviUnsaved) AsviUnsaved.markDirty(form);
        } else if (e.target.closest('[data-swap-open]')) {
            const box = row.querySelector('[data-swap]');
            box.classList.toggle('d-none');
            if (!box.classList.contains('d-none')) box.focus();
        }
    });
    form.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' && e.target.closest('[data-swap]')) { e.preventDefault(); e.target.blur(); }   // blur fires the change below
    });
    // Swap: the quantity moves to the item picked from the list; the wrong item goes back to the list.
    form.addEventListener('change', function (e) {
        const box = e.target.closest('[data-swap]');
        if (!box || box.dataset.busy) return;
        const row = box.closest('.wh-dl-item');
        const section = row.closest('.wh-client-form');
        const sku = options[box.value];
        if (!sku) { box.classList.add('is-invalid'); return; }
        box.classList.remove('is-invalid');
        if (sku === row.dataset.sku) { box.value = ''; box.classList.add('d-none'); return; }
        const target = section.querySelector('.wh-dl-item[data-sku="' + sku + '"]');
        if (!target) return;
        box.dataset.busy = '1';   // removing the box below blurs it, which would fire change again
        const moved = row.querySelector('.wh-qty').value;
        row.querySelector('.wh-qty').value = '';
        forget(row);
        unpin(row);
        const tq = target.querySelector('.wh-qty');
        const prev = tq.value;
        if (!target.classList.contains('is-scanned')) { pin(target); undo.push({ row: target, prevQty: prev }); paintUndo(); }
        if (moved !== '') tq.value = prev !== '' ? String((parseFloat(prev) || 0) + (parseFloat(moved) || 0)) : moved;
        refresh();
        flash(target);
        if (window.AsviUnsaved) AsviUnsaved.markDirty(form);
        say('ok', 'Swapped to ' + sku + '.');
    });

    if (window.AsviQr) {
        AsviQr.photoInput(document.getElementById('dlQrPhoto'), {
            onCode: handle,
            onStatus: function (t, kind) { say(kind === 'error' ? 'error' : 'info', t); },
        });
        if (!AsviQr.canUseLiveCamera()) document.querySelector('label[for="dlQrPhoto"]').classList.replace('btn-outline-primary', 'btn-asvi-primary');
        // A USB scanner typing on the page (when no box has focus) adds the item straight away.
        AsviQr.keyboardWedge(function (code) { if (!qrModal.classList.contains('show')) handle(code); });
    }
    document.getElementById('dlQrGo').addEventListener('click', function () { handle(qrInput.value); qrInput.value = ''; qrInput.focus(); });
    qrInput.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); document.getElementById('dlQrGo').click(); } });

    qrModal.addEventListener('shown.bs.modal', async function () {
        qrResult.textContent = '';
        qrInput.focus();
        if (!window.AsviQr) { qrNote.textContent = 'The camera scanner is not available. Use a handheld scanner or type the code.'; return; }
        if (!AsviQr.canUseLiveCamera()) { qrNote.textContent = 'The live camera only works on https:// or on this computer. Press "Take a photo of the label": your camera opens and the code is read from the photo.'; return; }
        cam = cam || AsviQr.camera({ video: qrVideo, onCode: handle, onStatus: function (t, kind) {
            qrNote.textContent = kind === 'error' ? 'The live camera is not available here. Press "Take a photo of the label" instead, or use a USB scanner / type the code.' : t;
        } });
        const ok = await cam.start();
        qrVideo.classList.toggle('d-none', !ok);
    });
    qrModal.addEventListener('hidden.bs.modal', function () {
        if (cam) cam.stop();
        qrVideo.classList.add('d-none');
        const last = undo[undo.length - 1];
        if (last) setTimeout(function () { last.row.querySelector('.wh-qty').focus(); }, 0);
    });
})();
</script>
@endpush
