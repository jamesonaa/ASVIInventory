<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>QR label{{ $single ? ' — '.$items->first()->sku : 's' }} — ASVI Inventory</title>
    <style>
        @page { size: A4; margin: 10mm; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: "IBM Plex Sans", "Segoe UI", Arial, sans-serif; color: #0b2d50; background: #f5f2ea; }
        .toolbar { display: flex; gap: 8px; align-items: center; justify-content: space-between; padding: 12px 16px; background: #082b51; color: #fff; }
        .toolbar button, .toolbar a { font: inherit; font-weight: 600; border-radius: 8px; padding: 8px 14px; border: 0; cursor: pointer; text-decoration: none; }
        .toolbar .print { background: #f6b719; color: #082b51; }
        .toolbar .back { background: transparent; color: #fff; border: 1px solid rgba(255,255,255,.4); }
        .sheet { display: flex; flex-wrap: wrap; gap: 6mm; padding: 10mm; justify-content: {{ $single ? 'center' : 'flex-start' }}; }
        .label { width: 62mm; border: 1px solid #c9ced6; border-radius: 3mm; background: #fff; padding: 4mm; text-align: center; break-inside: avoid; page-break-inside: avoid; }
        .label .brand { font-size: 7pt; letter-spacing: .08em; text-transform: uppercase; color: #5b6b7d; margin-bottom: 1.5mm; }
        .label .qr { width: 40mm; height: 40mm; margin: 0 auto; }
        .label .qr svg { width: 100%; height: 100%; display: block; }
        .label .sku { font-family: Consolas, "Courier New", monospace; font-weight: 700; font-size: 13pt; margin-top: 2mm; }
        .label .name { font-size: 10.5pt; font-weight: 700; line-height: 1.25; margin-top: 1mm; max-height: 2.5em; overflow: hidden; display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; }
        .label .id { font-family: Consolas, "Courier New", monospace; font-size: 6.5pt; color: #5b6b7d; margin-top: 1.5mm; }
        @media print {
            body { background: #fff; }
            .toolbar { display: none !important; }
            .sheet { padding: 0; }
            .label { border-color: #999; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <span>{{ $items->count() }} QR label{{ $items->count() === 1 ? '' : 's' }}</span>
        <span style="display:flex; gap:8px;">
            <a class="back" href="{{ $single ? route('items.show', $items->first()) : route('items.index') }}">Back</a>
            <button type="button" class="print" onclick="window.print()">Print</button>
        </span>
    </div>
    <div class="sheet">
        @foreach($items as $item)
            <div class="label">
                <div class="brand">Apollo Solar Ventures Inc.</div>
                <div class="qr">{!! \App\Http\Controllers\QrCodeController::svg($item->qr_code, 300) !!}</div>
                @if($item->sku)<div class="sku">{{ $item->sku }}</div>@endif
                <div class="name">{{ $item->name }}</div>
                <div class="id">{{ $item->qr_code }}</div>
            </div>
        @endforeach
    </div>
    @if(request()->boolean('print'))
        <script>window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 300); });</script>
    @endif
</body>
</html>
