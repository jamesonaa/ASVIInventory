@if($item->qr_code && ! $item->trashed())
    <button type="button" class="btn btn-sm btn-outline-secondary" title="QR code: view, download, print"
            data-qr-image="{{ route('items.qr.image', $item) }}" data-qr-download="{{ route('items.qr.download', $item) }}"
            data-qr-label="{{ route('items.qr.label', $item) }}" data-qr-sku="{{ $item->sku }}"
            data-qr-name="{{ $item->name }}" data-qr-code="{{ $item->qr_code }}" aria-label="QR code for {{ $item->sku }}">
        <i class="bi bi-qr-code"></i>
    </button>
@endif
