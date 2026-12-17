@extends('layouts.app')

@section('title', 'Receive PO '.$po->po_number)
@section('page-title', 'Receive')
@section('page-subtitle', 'Tick each item that arrived')

@include('warehouse._styles')

@section('content')
    <div class="asvi-page-context mb-2">
        <a href="{{ route('warehouse.dashboard') }}">Dashboard</a> &rsaquo;
        <a href="{{ route('warehouse.receive.index') }}">Receive</a> &rsaquo; PO # {{ $po->po_number }}
    </div>

    <form method="POST" action="{{ route('warehouse.receive.store', $po) }}" id="receiveForm" data-unsaved-guard @if($errors->any()) data-unsaved-start-dirty @endif>
        @csrf
        <input type="hidden" name="form_key" value="{{ old('form_key', $formKey) }}">
        <input type="hidden" name="scan_confirmed" id="scanConfirmed" value="{{ old('scan_confirmed', 0) }}">

        <div class="asvi-card mb-3">
            <div class="wh-po-head">
                <div class="min-w-0">
                    <div class="wh-po-no" style="font-size: 1.25rem;">PO # {{ $po->po_number }}</div>
                    <div class="small text-muted">
                        {{ $po->supplier->name ?? 'No supplier' }} &middot; ordered {{ $po->order_date->format('M j, Y') }}
                        @if($po->expected_date) &middot; delivery due {{ $po->expected_date->format('M j, Y') }} @endif
                    </div>
                    @if($po->job_order_no || $po->deliver_to)
                        <div class="small text-muted">
                            @if($po->job_order_no) Job Order {{ $po->job_order_no }} @endif
                            @if($po->deliver_to) &middot; deliver to {{ $po->deliver_to }} @endif
                        </div>
                    @endif
                    <div id="scanBadge" class="small fw-semibold text-success mt-1 {{ old('scan_confirmed') ? '' : 'd-none' }}">
                        <i class="bi bi-patch-check-fill me-1"></i>PO confirmed by scan
                    </div>
                </div>
                <button type="button" class="btn btn-outline-secondary wh-scan-btn" data-bs-toggle="modal" data-bs-target="#scanModal"
                        title="Scan the PO or an item's QR code" aria-label="Scan QR code">
                    <i class="bi bi-qr-code-scan"></i>
                </button>
            </div>

            <div class="px-3 py-3 border-bottom">
                <label for="supplier_dr_no" class="form-label small fw-semibold mb-1">Supplier DR No. <span class="text-danger">*</span></label>
                <input type="text" name="supplier_dr_no" id="supplier_dr_no" value="{{ old('supplier_dr_no') }}" maxlength="60" required
                       class="form-control @error('supplier_dr_no') is-invalid @enderror" placeholder="e.g. DR-12345" autocomplete="off">
                @error('supplier_dr_no')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>

            <div class="px-3 py-2 border-bottom small text-muted d-flex justify-content-between">
                <span>List of items</span>
                <span class="d-flex gap-3">
                    <button type="button" class="btn btn-link btn-sm p-0" id="undoScan" disabled><i class="bi bi-arrow-counterclockwise me-1"></i>Undo last scan</button>
                    <button type="button" class="btn btn-link btn-sm p-0" id="tickAll">Tick all</button>
                </span>
            </div>

            @foreach($po->items as $line)
                @php
                    $remaining = $line->remaining();
                    $done = $remaining <= 0;
                    $unit = $line->item->unit;
                    $checked = in_array((string) $line->id, array_map('strval', old('received', [])), true);
                @endphp
                <div class="wh-check {{ $checked ? 'is-checked' : '' }}" data-sku="{{ strtoupper($line->item->sku) }}">
                    <input class="form-check-input wh-tick" type="checkbox" name="received[]" value="{{ $line->id }}"
                           id="line{{ $line->id }}" @checked($checked) @disabled($done) aria-label="Received {{ $line->item->name }}">
                    <label class="flex-grow-1 min-w-0" for="line{{ $line->id }}" style="cursor: pointer;">
                        <span class="font-monospace small text-muted">{{ $line->item->sku }}</span>
                        <span class="d-block fw-semibold">{{ $line->item->name }} <span class="wh-scanned-tag d-none" data-scanned-tag><i class="bi bi-qr-code"></i>Scanned</span></span>
                        <span class="small text-muted">
                            Ordered {{ \App\Models\Item::formatQuantity($line->quantity_ordered, $unit) }} {{ $unit }}
                            @if((float) $line->quantity_received > 0)
                                &middot; already received {{ \App\Models\Item::formatQuantity($line->quantity_received, $unit) }}
                            @endif
                            @if($done) &middot; <span class="text-success fw-semibold">complete</span> @endif
                        </span>
                    </label>
                    @unless($done)
                        <div class="wh-check-qty">
                            <div class="input-group input-group-sm">
                                <input type="number" class="form-control text-end wh-qty" name="qty[{{ $line->id }}]"
                                       value="{{ old('qty.'.$line->id, \App\Models\Item::formatQuantity($remaining, $unit)) }}"
                                       min="0" max="{{ $remaining }}" step="{{ \App\Models\Item::allowsDecimals($unit) ? '0.01' : '1' }}"
                                       aria-label="Quantity received of {{ $line->item->name }}">
                                <span class="input-group-text">{{ $unit }}</span>
                            </div>
                        </div>
                    @endunless
                </div>
            @endforeach
        </div>

        <div class="collapse {{ old('comment') ? 'show' : '' }} mb-3" id="commentBox">
            <label for="comment" class="form-label small fw-semibold">Condition / remarks</label>
            <textarea name="comment" id="comment" rows="3" maxlength="500" class="form-control"
                      placeholder="e.g. 2 boxes damaged, short by 1, delivered by driver Juan">{{ old('comment') }}</textarea>
        </div>

        <div class="d-flex gap-2 wh-receive-actions">
            <button type="button" class="btn btn-outline-secondary flex-fill py-2" data-bs-toggle="collapse" data-bs-target="#commentBox">
                <i class="bi bi-chat-left-text me-1"></i>Comment
            </button>
            <button type="submit" class="btn btn-asvi-primary flex-fill py-2" id="saveBtn">
                <i class="bi bi-check2-circle me-1"></i>Save
            </button>
        </div>
        <p class="small text-muted mt-2 mb-0">Saving adds the ticked quantities to the inventory sheet (Deliveries tab) and to the current stock.</p>
    </form>

    {{-- Scan modal: camera where the browser supports it, otherwise a handheld scanner or typing --}}
    <div class="modal fade" id="scanModal" tabindex="-1" aria-labelledby="scanModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title fs-6 fw-bold" id="scanModalLabel">Scan QR code</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <video id="scanVideo" class="wh-video d-none" playsinline muted></video>
                    <div id="scanCameraNote" class="small text-muted mb-2"></div>
                    <label class="btn btn-outline-primary w-100 mb-2" for="scanPhoto" style="min-height: 44px;"><i class="bi bi-camera me-1"></i>Take a photo of the label</label>
                    <input type="file" id="scanPhoto" accept="image/*" capture="environment" class="d-none">
                    <label for="scanInput" class="form-label small fw-semibold">Scan with a handheld scanner, or type the code</label>
                    <div class="input-group">
                        <input type="text" id="scanInput" class="form-control" placeholder="PO number, item code or item QR" autocomplete="off">
                        <button class="btn btn-outline-secondary" type="button" id="scanGo">OK</button>
                    </div>
                    <div id="scanResult" class="small mt-2" role="status"></div>
                    <div class="mt-2 d-flex flex-wrap gap-2 align-items-center">
                        <span data-asvi-sound-toggle></span>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="undoScanModal" disabled><i class="bi bi-arrow-counterclockwise me-1"></i>Undo last scan</button>
                    </div>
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
    const form = document.getElementById('receiveForm');
    const poNumber = @json(strtoupper($po->po_number));
    const rows = Array.from(document.querySelectorAll('.wh-check'));

    function sync(row) {
        const box = row.querySelector('.wh-tick');
        row.classList.toggle('is-checked', box.checked);
    }
    rows.forEach(function (row) {
        const box = row.querySelector('.wh-tick');
        box.addEventListener('change', function () { sync(row); });
        const qty = row.querySelector('.wh-qty');
        if (qty) qty.addEventListener('input', function () { if (parseFloat(qty.value) > 0 && !box.checked) { box.checked = true; sync(row); } });
    });

    document.getElementById('tickAll').addEventListener('click', function () {
        rows.forEach(function (row) { const b = row.querySelector('.wh-tick'); if (!b.disabled) { b.checked = true; sync(row); } });
    });

    form.addEventListener('submit', function (e) {
        const ticked = rows.filter(function (r) { return r.querySelector('.wh-tick').checked; });
        if (!ticked.length) {
            e.preventDefault();
            showFormError('Tick at least one item that arrived.');
            return;
        }
        const btn = document.getElementById('saveBtn');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span>Saving…';
    });

    function showFormError(text) {
        let el = document.getElementById('receiveFormError');
        if (!el) {
            el = document.createElement('div');
            el.id = 'receiveFormError';
            el.className = 'alert alert-danger py-2 small';
            form.prepend(el);
        }
        el.textContent = text;
        el.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }

    // ---- Edit after a scan: every scan can be undone, last one first ----
    const undo = [];
    const undoBtns = [document.getElementById('undoScan'), document.getElementById('undoScanModal')];
    function paintUndo() { undoBtns.forEach(function (b) { b.disabled = undo.length === 0; }); }
    function flash(row) {
        row.classList.remove('wh-flash'); void row.offsetWidth; row.classList.add('wh-flash');
        row.scrollIntoView({ behavior: 'smooth', block: 'center' });
        const qty = row.querySelector('.wh-qty');
        if (qty && !document.getElementById('scanModal').classList.contains('show')) qty.focus();
    }
    undoBtns.forEach(function (b) {
        b.addEventListener('click', function () {
            const row = undo.pop();
            paintUndo();
            if (!row) return;
            row.querySelector('.wh-tick').checked = false; sync(row);
            row.classList.remove('is-scanned');
            row.querySelector('[data-scanned-tag]').classList.add('d-none');
            flash(row);
            result.className = 'small mt-2 text-muted';
            result.textContent = 'Undid the scan of ' + row.dataset.sku + '.';
            if (window.AsviQr) AsviQr.feedback('duplicate', 'Undone: ' + row.dataset.sku);
        });
    });
    // Unticking a scanned row by hand also takes it off the undo list.
    rows.forEach(function (row) {
        row.querySelector('.wh-tick').addEventListener('change', function () {
            if (this.checked) return;
            const i = undo.lastIndexOf(row);
            if (i !== -1) { undo.splice(i, 1); paintUndo(); }
            row.classList.remove('is-scanned');
            row.querySelector('[data-scanned-tag]').classList.add('d-none');
        });
    });

    // ---- Scanning ----
    const modal = document.getElementById('scanModal');
    const input = document.getElementById('scanInput');
    const result = document.getElementById('scanResult');
    const video = document.getElementById('scanVideo');
    const note = document.getElementById('scanCameraNote');
    let stream = null, detector = null, timer = null, jsCam = null;
    window.AsviQrLookupUrl = @json(route('qr.lookup'));

    function normalize(code) {
        return String(code || '').trim().toUpperCase().replace(/^P\.?O\.?\s*#?\s*/, '').replace(/^#\s*/, '');
    }

    async function handle(code) {
        let raw = String(code || '').trim().toUpperCase();
        if (!raw) return;
        // An item QR label holds the item's QR identifier: ask the server which item code (ASVI-###) it is.
        if (raw.indexOf('ASVI-QR-') === 0 && window.AsviQr) {
            result.className = 'small mt-2 text-muted';
            result.textContent = 'Looking up ' + raw + '…';
            const res = await AsviQr.lookup(raw);
            if (!res.ok || !res.data.item) {
                result.className = 'small mt-2 text-danger';
                result.textContent = (res.data.message || 'Unknown QR code.') + ' (' + raw + ')';
                AsviQr.feedback('error', res.data.message || 'Unknown QR code.');
                return;
            }
            raw = String(res.data.item.sku || '').toUpperCase();
        }
        if (normalize(raw) === poNumber) {
            document.getElementById('scanConfirmed').value = '1';
            document.getElementById('scanBadge').classList.remove('d-none');
            result.className = 'small mt-2 text-success fw-semibold';
            result.textContent = 'PO ' + poNumber + ' confirmed.';
            if (window.AsviQr) AsviQr.feedback('ok', 'PO ' + poNumber + ' confirmed');
            return;
        }
        const row = rows.find(function (r) { return r.dataset.sku === raw; });
        if (row) {
            const box = row.querySelector('.wh-tick');
            if (box.disabled) {
                result.className = 'small mt-2 text-muted';
                result.textContent = raw + ' is already fully received.';
                if (window.AsviQr) AsviQr.feedback('duplicate', raw + ' is already fully received');
                return;
            }
            if (box.checked) {
                // Scanned again: go to its row so the quantity can be checked or changed.
                flash(row);
                result.className = 'small mt-2 text-muted';
                result.textContent = raw + ' is already ticked. Its row is highlighted: check the quantity.';
                if (window.AsviQr) AsviQr.feedback('duplicate', 'Already scanned: ' + raw);
                return;
            }
            box.checked = true; sync(row);
            row.classList.add('is-scanned');
            row.querySelector('[data-scanned-tag]').classList.remove('d-none');
            undo.push(row);
            paintUndo();
            flash(row);
            if (window.AsviUnsaved) AsviUnsaved.markDirty(form);
            if (window.AsviQr) AsviQr.feedback('ok', 'Ticked: ' + raw);
            result.className = 'small mt-2 text-success fw-semibold';
            result.textContent = raw + ' ticked. Check the quantity, or press Undo last scan.';
            return;
        }
        result.className = 'small mt-2 text-danger';
        result.textContent = raw + ' is not on PO ' + poNumber + '.';
        if (window.AsviQr) AsviQr.feedback('error', raw + ' is not on PO ' + poNumber);
    }

    if (window.AsviQr) {
        AsviQr.photoInput(document.getElementById('scanPhoto'), {
            onCode: handle,
            onStatus: function (t, kind) { result.className = 'small mt-2 ' + (kind === 'error' ? 'text-danger' : 'text-muted'); result.textContent = t; },
        });
        if (!AsviQr.canUseLiveCamera()) document.querySelector('label[for="scanPhoto"]').classList.replace('btn-outline-primary', 'btn-asvi-primary');
    }

    document.getElementById('scanGo').addEventListener('click', function () { handle(input.value); input.value = ''; input.focus(); });
    input.addEventListener('keydown', function (e) {
        if (e.key === 'Enter') { e.preventDefault(); handle(input.value); input.value = ''; }
    });

    function stopCamera() {
        if (jsCam) jsCam.stop();
        if (timer) { clearInterval(timer); timer = null; }
        if (stream) { stream.getTracks().forEach(function (t) { t.stop(); }); stream = null; }
        video.classList.add('d-none');
    }

    modal.addEventListener('shown.bs.modal', async function () {
        result.textContent = '';
        input.focus();
        if (window.AsviQr && !AsviQr.canUseLiveCamera()) {
            note.textContent = 'The live camera only works on https:// or on this computer. Press "Take a photo of the label": your camera opens and the code is read from the photo.';
            return;
        }
        if (!('BarcodeDetector' in window) || !navigator.mediaDevices) {
            // Browsers without the built-in detector (e.g. Chrome or Edge on Windows): read QR codes with jsQR.
            if (window.AsviQr) {
                jsCam = jsCam || AsviQr.camera({ video: video, onCode: handle, onStatus: function (t) { note.textContent = t; } });
                if (await jsCam.start()) { video.classList.remove('d-none'); note.textContent = 'Point the camera at the QR code.'; }
                return;
            }
            note.textContent = 'The camera scanner is not available in this browser. Use a handheld scanner or type the code.';
            return;
        }
        try {
            detector = new window.BarcodeDetector({ formats: ['qr_code', 'code_128', 'code_39', 'ean_13'] });
            stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
            video.srcObject = stream;
            video.classList.remove('d-none');
            await video.play();
            note.textContent = 'Point the camera at the QR code.';
            let last = '';
            timer = setInterval(async function () {
                try {
                    const codes = await detector.detect(video);
                    if (codes.length && codes[0].rawValue !== last) { last = codes[0].rawValue; handle(last); }
                } catch (err) { /* keep trying */ }
            }, 400);
        } catch (err) {
            stopCamera();
            note.textContent = 'Could not open the camera (allow camera access, or use a handheld scanner / type the code).';
        }
    });
    modal.addEventListener('hidden.bs.modal', stopCamera);
})();
</script>
@endpush
