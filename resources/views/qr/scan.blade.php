@extends('layouts.app')

@section('title', 'Scan QR')
@section('page-title', 'Scan QR')
@section('page-subtitle', 'Find an item by scanning its QR label')

@push('styles')
<style>
    .qr-stage { position: relative; background: #0b1b2b; border-radius: var(--asvi-radius, 12px); overflow: hidden; aspect-ratio: 4 / 3; display: flex; align-items: center; justify-content: center; }
    .qr-stage video { width: 100%; height: 100%; object-fit: cover; }
    .qr-stage .qr-frame { position: absolute; width: 58%; aspect-ratio: 1; border: 3px solid rgba(246, 183, 25, .9); border-radius: 14px; box-shadow: 0 0 0 9999px rgba(0, 0, 0, .25); pointer-events: none; }
    .qr-stage .qr-idle { position: absolute; color: #c9d4df; text-align: center; padding: 16px; }
    .qr-result-code { font-family: var(--bs-font-monospace); font-weight: 700; letter-spacing: .04em; }
    @media (max-width: 575.98px) { input.form-control { font-size: 16px; } }
</style>
@endpush

@section('content')
    <div class="row g-3">
        <div class="col-12 col-lg-6">
            <div class="asvi-card p-3">
                <div class="qr-stage mb-3">
                    <video id="qrVideo" class="d-none" playsinline muted></video>
                    <div class="qr-frame d-none" id="qrFrame"></div>
                    <div class="qr-idle" id="qrIdle"><i class="bi bi-qr-code-scan d-block mb-2" style="font-size: 2.5rem;"></i>Press <strong>Start Scanner</strong> to use the camera.</div>
                </div>
                <div class="d-flex gap-2 mb-3">
                    <button type="button" class="btn btn-asvi-primary flex-fill" id="qrStart"><i class="bi bi-camera-video me-1"></i>Start Scanner</button>
                    <button type="button" class="btn btn-outline-secondary flex-fill" id="qrStop" disabled><i class="bi bi-stop-circle me-1"></i>Stop Scanner</button>
                </div>
                <label class="btn btn-outline-primary w-100 mb-2" for="qrPhoto" style="min-height: 44px;"><i class="bi bi-camera me-1"></i>Take a photo of the label</label>
                    <input type="file" id="qrPhoto" accept="image/*" capture="environment" class="d-none">
                <div class="d-flex justify-content-end mb-2"><span data-asvi-sound-toggle></span></div>
                <div id="qrStatus" class="small text-muted mb-3" role="status"></div>

                <label for="qrManual" class="form-label small fw-semibold mb-1">USB scanner or type the code</label>
                <div class="input-group">
                    <input type="text" id="qrManual" class="form-control font-monospace" placeholder="ASVI-QR-XXXXXXXX" autocomplete="off" autocapitalize="characters" spellcheck="false">
                    <button type="button" class="btn btn-outline-secondary" id="qrManualGo">Find</button>
                </div>
                <div class="form-text">A USB QR scanner works here: click the box, scan, and it presses Enter for you.</div>
            </div>
        </div>

        <div class="col-12 col-lg-6">
            <div class="asvi-card p-3 h-100">
                <h3 class="h6 fw-bold mb-3">Result</h3>
                <div id="qrEmpty" class="text-muted small">Nothing scanned yet.</div>

                <div id="qrError" class="alert alert-danger d-none mb-3" role="alert">
                    <div class="fw-semibold" id="qrErrorText"></div>
                    <div class="small mt-1">Scanned: <span class="qr-result-code" id="qrErrorCode"></span></div>
                </div>

                <div id="qrFound" class="d-none">
                    <div class="small text-muted">QR identifier</div>
                    <div class="qr-result-code mb-3" id="qrCode"></div>
                    <div class="d-flex justify-content-between align-items-start gap-2">
                        <div class="min-w-0">
                            <div class="font-monospace small text-muted" id="qrSku"></div>
                            <div class="h5 fw-bold mb-1" id="qrName"></div>
                            <div class="small text-muted" id="qrSpec"></div>
                        </div>
                        <span class="badge text-bg-secondary d-none" id="qrInactive">Inactive</span>
                    </div>
                    <div class="row g-2 small mt-2">
                        <div class="col-6"><span class="text-muted">Unit</span><div class="fw-semibold font-monospace" id="qrUnit"></div></div>
                        <div class="col-6"><span class="text-muted">On hand</span><div class="fw-semibold" id="qrStock"></div></div>
                        <div class="col-12"><span class="text-muted">Category</span><div class="fw-semibold" id="qrCategory"></div></div>
                    </div>
                    <div class="d-flex flex-wrap gap-2 mt-3">
                        <a href="#" class="btn btn-sm btn-asvi-primary" id="qrOpen"><i class="bi bi-box-seam me-1"></i>Open item</a>
                    </div>
                </div>

                <button type="button" class="btn btn-outline-secondary mt-3 d-none" id="qrAgain"><i class="bi bi-arrow-repeat me-1"></i>Scan another item</button>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script src="{{ asset('vendor/jsqr/jsQR.js') }}"></script>
<script src="{{ asset('js/asvi-qr-scanner.js') }}"></script>
<script>
(function () {
    window.AsviQrLookupUrl = @json(route('qr.lookup'));
    const $ = (id) => document.getElementById(id);
    const video = $('qrVideo'), status = $('qrStatus'), manual = $('qrManual');
    let busy = false;

    function setStatus(text, kind) {
        status.textContent = text || '';
        status.className = 'small mb-3 ' + (kind === 'error' ? 'text-danger' : 'text-muted');
    }

    const cam = AsviQr.camera({ video: video, onCode: handle, onStatus: setStatus });

    function showError(code, text) {
        $('qrEmpty').classList.add('d-none'); $('qrFound').classList.add('d-none');
        $('qrError').classList.remove('d-none');
        $('qrErrorText').textContent = text; $('qrErrorCode').textContent = code || '—';
        $('qrAgain').classList.remove('d-none');
    }

    function showItem(code, item) {
        $('qrEmpty').classList.add('d-none'); $('qrError').classList.add('d-none');
        $('qrFound').classList.remove('d-none');
        $('qrCode').textContent = code;
        $('qrSku').textContent = item.sku || '';
        $('qrName').textContent = item.name;
        $('qrSpec').textContent = item.spec || '';
        $('qrUnit').textContent = item.unit || '—';
        $('qrStock').textContent = item.stock_label;
        $('qrCategory').textContent = item.category || '—';
        $('qrInactive').classList.toggle('d-none', item.is_active);
        $('qrOpen').href = item.url;
        $('qrAgain').classList.remove('d-none');
    }

    async function handle(raw) {
        const code = String(raw || '').trim();
        if (!code || busy) return;
        busy = true;
        setStatus('Looking up ' + code + '…', 'info');
        const res = await AsviQr.lookup(code);
        busy = false;
        if (res.ok && res.data.item) {
            showItem(res.data.code, res.data.item);
            setStatus(cam.isRunning() ? 'Found. Scan another label any time.' : 'Found.', 'info');
            AsviQr.feedback('ok', 'Found: ' + (res.data.item.sku ? res.data.item.sku + ' ' : '') + res.data.item.name);
        } else {
            showError(res.data.code || code, res.data.message || 'Unknown QR code.');
            AsviQr.feedback('error', res.data.message || 'Unknown QR code.');
            setStatus(cam.isRunning() ? 'Scanner still on. Try another label.' : '', 'info');
        }
    }

    $('qrStart').addEventListener('click', async function () {
        const ok = await cam.start();
        if (ok) {
            video.classList.remove('d-none'); $('qrFrame').classList.remove('d-none'); $('qrIdle').classList.add('d-none');
            $('qrStart').disabled = true; $('qrStop').disabled = false;
        }
    });
    $('qrStop').addEventListener('click', function () {
        cam.stop();
        video.classList.add('d-none'); $('qrFrame').classList.add('d-none'); $('qrIdle').classList.remove('d-none');
        $('qrStart').disabled = false; $('qrStop').disabled = true;
        setStatus('Scanner off.', 'info');
    });
    $('qrManualGo').addEventListener('click', function () { handle(manual.value); manual.value = ''; manual.focus(); });
    manual.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); handle(manual.value); manual.value = ''; } });
    $('qrAgain').addEventListener('click', function () {
        cam.reset();
        $('qrFound').classList.add('d-none'); $('qrError').classList.add('d-none'); $('qrEmpty').classList.remove('d-none');
        $('qrAgain').classList.add('d-none');
        if (!cam.isRunning()) manual.focus();
    });
    AsviQr.photoInput($('qrPhoto'), { onCode: handle, onStatus: setStatus });
    if (!AsviQr.canUseLiveCamera()) {
        // A phone on http://: the live camera is blocked, so the photo button is the main action.
        document.querySelector('label[for="qrPhoto"]').classList.replace('btn-outline-primary', 'btn-asvi-primary');
        $('qrStart').classList.replace('btn-asvi-primary', 'btn-outline-secondary');
        $('qrIdle').innerHTML = '<i class="bi bi-camera d-block mb-2" style="font-size: 2.5rem;"></i>Press <strong>Take a photo of the label</strong>: your camera opens and the code is read from the photo.';
    }
    AsviQr.keyboardWedge(handle);
    window.addEventListener('pagehide', function () { cam.stop(); });
})();
</script>
@endpush
