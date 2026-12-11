{{--
    QR scanning for the Receive Delivery form. A scanned label only picks the item for the next empty line
    (the same as choosing it from the item search). Quantity, unit cost and everything else stay manual,
    and the existing form logic and checks are unchanged.
--}}
<div class="border rounded p-2 mt-2 bg-light d-none" id="drQrPanel">
    <div class="d-flex flex-wrap gap-2 align-items-center mb-2">
        <button type="button" class="btn btn-sm btn-asvi-primary" id="drQrStart"><i class="bi bi-camera-video me-1"></i>Start Scanner</button>
        <button type="button" class="btn btn-sm btn-outline-secondary" id="drQrStop" disabled><i class="bi bi-stop-circle me-1"></i>Stop Scanner</button>
        <label class="btn btn-sm btn-outline-primary mb-0" for="drQrPhoto"><i class="bi bi-camera me-1"></i>Take a photo of the label</label>
        <input type="file" id="drQrPhoto" accept="image/*" capture="environment" class="d-none">
        <div class="input-group input-group-sm flex-grow-1" style="min-width: 200px; max-width: 320px;">
            <input type="text" class="form-control font-monospace" id="drQrInput" placeholder="USB scanner or type ASVI-QR-…" autocomplete="off" spellcheck="false">
            <button type="button" class="btn btn-outline-secondary" id="drQrGo">Add</button>
        </div>
        <span data-asvi-sound-toggle></span>
    </div>
    <video id="drQrVideo" class="w-100 rounded d-none" style="max-height: 220px; object-fit: cover; background: #000;" playsinline muted></video>
    <div class="small mt-1" id="drQrMsg" role="status">Scan an item's QR label to put it on the next empty line. Then enter the quantity.</div>
</div>

@push('scripts')
<script src="{{ asset('vendor/jsqr/jsQR.js') }}"></script>
<script src="{{ asset('js/asvi-qr-scanner.js') }}"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    window.AsviQrLookupUrl = @json(route('qr.lookup'));
    const panel = document.getElementById('drQrPanel');
    const toggle = document.getElementById('drQrToggle');
    if (!panel || !toggle) return;
    const rows = document.getElementById('deliveryLineRows');
    const builder = rows.closest('.asvi-line-builder');
    const msg = document.getElementById('drQrMsg');
    const input = document.getElementById('drQrInput');
    const video = document.getElementById('drQrVideo');
    const decimalUnits = @json(\App\Models\Item::DECIMAL_UNITS);
    let busy = false;

    function say(text, kind) {
        msg.textContent = text;
        msg.className = 'small mt-1 ' + (kind === 'error' ? 'text-danger' : kind === 'ok' ? 'text-success fw-semibold' : 'text-muted');
    }

    const cam = AsviQr.camera({ video: video, onCode: handle, onStatus: say });

    function nextEmptyRow() {
        let row = Array.from(rows.querySelectorAll('.line-row')).find(function (r) { return !r.querySelector('.line-item-id').value; });
        if (!row) {
            builder.querySelector('.add-line-btn').click(); // the form's own "Add another item"
            const all = rows.querySelectorAll('.line-row');
            row = all[all.length - 1];
        }
        return row;
    }

    async function handle(raw) {
        const code = String(raw || '').trim();
        if (!code || busy) return;
        busy = true;
        say('Looking up ' + code + '…');
        const res = await AsviQr.lookup(code);
        busy = false;
        if (!res.ok || !res.data.item) {
            say((res.data.message || 'Unknown QR code.') + ' (' + (res.data.code || code) + ')', 'error');
            AsviQr.feedback('error', res.data.message || 'Unknown QR code.');
            return;
        }
        const item = res.data.item;
        if (!item.is_active) {
            say(item.sku + ' ' + item.name + ' is inactive and cannot be received.', 'error');
            AsviQr.feedback('error', item.sku + ' is inactive and cannot be received');
            return;
        }
        const already = Array.from(rows.querySelectorAll('.line-item-id')).find(function (h) { return h.value === String(item.id); });
        if (already) {
            const qty = already.closest('.line-row').querySelector('.line-qty');
            qty.focus();
            say(item.sku + ' is already on a line. Update its quantity.', 'ok');
            AsviQr.feedback('duplicate', 'Already scanned: ' + item.sku + ' ' + item.name);
            return;
        }
        const row = nextEmptyRow();
        row.querySelector('.line-item-id').value = item.id;
        row.querySelector('.line-item-search').value = '[' + item.sku + '] ' + item.name;
        row.querySelector('.line-unit').textContent = item.unit;
        const qty = row.querySelector('.line-qty');
        qty.step = decimalUnits.includes(item.unit) ? '0.01' : '1';
        if (!cam.isRunning()) qty.focus();
        say('Added ' + item.sku + ' ' + item.name + '. Enter the quantity, then scan the next item.', 'ok');
        AsviQr.feedback('ok', 'Added: ' + item.sku + ' ' + item.name);
    }

    function stopCam() {
        cam.stop();
        video.classList.add('d-none');
        document.getElementById('drQrStart').disabled = false;
        document.getElementById('drQrStop').disabled = true;
    }

    toggle.addEventListener('click', function () {
        const open = panel.classList.toggle('d-none') === false;
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) input.focus(); else stopCam();
    });
    document.getElementById('drQrStart').addEventListener('click', async function () {
        if (await cam.start()) {
            video.classList.remove('d-none');
            document.getElementById('drQrStart').disabled = true;
            document.getElementById('drQrStop').disabled = false;
        }
    });
    AsviQr.photoInput(document.getElementById('drQrPhoto'), { onCode: handle, onStatus: say });
    if (!AsviQr.canUseLiveCamera()) {
        document.querySelector('label[for="drQrPhoto"]').classList.replace('btn-outline-primary', 'btn-asvi-primary');
        document.getElementById('drQrStart').classList.replace('btn-asvi-primary', 'btn-outline-secondary');
    }
    document.getElementById('drQrStop').addEventListener('click', function () { stopCam(); say('Scanner off.'); });
    document.getElementById('drQrGo').addEventListener('click', function () { handle(input.value); input.value = ''; input.focus(); });
    input.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); handle(input.value); input.value = ''; } });
    const modal = panel.closest('.modal');
    if (modal) modal.addEventListener('hidden.bs.modal', stopCam);
    window.addEventListener('pagehide', stopCam);
});
</script>
@endpush
