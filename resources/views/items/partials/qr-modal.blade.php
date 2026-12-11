{{-- QR code viewer shared by the Inventory List and the item page: View, Download (PNG or SVG), Print label. --}}
<div class="modal fade" id="itemQrModal" tabindex="-1" aria-labelledby="itemQrTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-sm">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h5 class="modal-title fs-6 fw-bold" id="itemQrTitle">QR Code</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body text-center">
                <img id="itemQrImg" src="" alt="QR code" width="220" height="220" class="d-block mx-auto border rounded p-1 bg-white">
                <div class="font-monospace fw-bold mt-2" id="itemQrSku"></div>
                <div class="fw-semibold small" id="itemQrName"></div>
                <div class="font-monospace text-muted" style="font-size: 11px;" id="itemQrCode"></div>
            </div>
            <div class="modal-footer py-2 d-flex gap-2">
                <button type="button" class="btn btn-sm btn-outline-secondary flex-fill" id="itemQrPng"><i class="bi bi-download me-1"></i>Download</button>
                <a href="#" class="btn btn-sm btn-outline-secondary" id="itemQrSvg" title="Download as SVG (for sign makers)">SVG</a>
                <a href="#" target="_blank" rel="noopener" class="btn btn-sm btn-asvi-primary flex-fill" id="itemQrPrint"><i class="bi bi-printer me-1"></i>Print</a>
            </div>
        </div>
    </div>
</div>

@once
@push('scripts')
<script>
(function () {
    const modal = document.getElementById('itemQrModal');
    if (!modal) return;
    let current = null;

    // Opens from any button with data-qr-image, data-qr-download, data-qr-label, data-qr-sku, data-qr-name, data-qr-code.
    document.addEventListener('click', function (e) {
        const btn = e.target.closest('[data-qr-image]');
        if (!btn) return;
        e.preventDefault();
        current = btn.dataset;
        document.getElementById('itemQrImg').src = current.qrImage;
        document.getElementById('itemQrSku').textContent = current.qrSku || '';
        document.getElementById('itemQrName').textContent = current.qrName || '';
        document.getElementById('itemQrCode').textContent = current.qrCode || '';
        document.getElementById('itemQrSvg').href = current.qrDownload;
        document.getElementById('itemQrPrint').href = current.qrLabel + '?print=1';
        bootstrap.Modal.getOrCreateInstance(modal).show();
    });

    // PNG is drawn in the browser from the label SVG (QR, item code and name), so the server needs no Imagick.
    window.asviDownloadQrPng = function (svgUrl, fileName) {
        const labelUrl = svgUrl.replace(/qr\.svg$/, 'qr-label.svg');
        const img = new Image();
        img.onload = function () {
            const w = 1000, h = Math.round(w * (img.naturalHeight || 760) / (img.naturalWidth || 600));
            const c = document.createElement('canvas');
            c.width = w; c.height = h;
            const ctx = c.getContext('2d');
            ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, w, h);
            ctx.drawImage(img, 0, 0, w, h);
            c.toBlob(function (blob) {
                const a = document.createElement('a');
                a.href = URL.createObjectURL(blob);
                a.download = fileName;
                document.body.appendChild(a); a.click(); a.remove();
                setTimeout(function () { URL.revokeObjectURL(a.href); }, 2000);
            }, 'image/png');
        };
        img.onerror = function () { window.location.href = svgUrl.replace(/qr\.svg$/, 'qr/download'); };
        img.src = labelUrl;
    };
    document.getElementById('itemQrPng').addEventListener('click', function () {
        if (current) window.asviDownloadQrPng(current.qrImage, (current.qrSku || 'item').toLowerCase().replace(/[^a-z0-9]+/g, '-') + '-qr.png');
    });
})();
</script>
@endpush
@endonce
