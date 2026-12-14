@use('App\Services\Bom\BomComparison')
@php
    $fmt = fn ($v) => BomComparison::formatQuantity($v === null ? null : (float) $v);
    $summary = $result['summary'];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>BOM Check — {{ $import->subtitle ?: $import->title }} — ASVI Inventory</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: "Segoe UI", Arial, sans-serif; color: #1f2933; margin: 24px; font-size: 12px; }
        header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #0B2D50; padding-bottom: 10px; margin-bottom: 12px; }
        h1 { font-size: 18px; margin: 0; color: #0B2D50; }
        .muted { color: #5A6B7C; }
        .meta { text-align: right; line-height: 1.5; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #d5d9de; padding: 4px 6px; text-align: left; vertical-align: top; }
        th { background: #0B2D50; color: #fff; font-size: 10.5px; text-transform: uppercase; letter-spacing: .03em; }
        td.num, th.num { text-align: right; white-space: nowrap; font-variant-numeric: tabular-nums; }
        tr { page-break-inside: avoid; }
        tr.section td { background: #D9E1F2; font-weight: 800; color: #0B2D50; }
        tr.in_stock td { background: #C6EFCE; }
        tr.partial td { background: #FFEB9C; }
        tr.out td { background: #FFC7CE; }
        tr.unmatched td, tr.no_qty td { background: #E7E6E6; }
        * { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        .code { font-family: Consolas, monospace; font-weight: 700; white-space: nowrap; }
        .legend { display: flex; gap: 14px; margin: 8px 0 12px; flex-wrap: wrap; }
        .legend span { padding: 2px 8px; border-radius: 4px; }
        .toolbar { margin-bottom: 16px; }
        .toolbar button { font: inherit; padding: 6px 14px; border: 1px solid #0B2D50; background: #0B2D50; color: #fff; border-radius: 6px; cursor: pointer; }
        @media print { body { margin: 8mm; } .toolbar { display: none; } @page { size: landscape; } }
    </style>
</head>
<body>
    <div class="toolbar"><button type="button" onclick="window.print()">Print</button></div>

    <header>
        <div>
            <div class="muted">Apollo Solar Ventures Inc. · BOM Check</div>
            <h1>{{ $import->title }}</h1>
            @if($import->subtitle)<div><strong>{{ $import->subtitle }}</strong></div>@endif
            @if($import->project)<div class="muted">Project: {{ $import->project->name }}</div>@endif
        </div>
        <div class="meta">
            <div><strong>Stock as of:</strong> {{ now()->format('M j, Y g:i A') }}</div>
            <div>{{ $summary['items'] }} lines · {{ $summary['in_stock'] }} in stock · {{ $summary['partial'] }} partly · {{ $summary['out'] }} out · {{ $summary['unmatched'] + $summary['no_qty'] }} not in catalog</div>
        </div>
    </header>

    <div class="legend">
        <span style="background:#C6EFCE">In stock</span>
        <span style="background:#FFEB9C">Partly in stock</span>
        <span style="background:#FFC7CE">Out of stock</span>
        <span style="background:#E7E6E6">Not in catalog</span>
        <span class="muted">Available = on hand minus reserved</span>
    </div>

    <table>
        <thead>
            <tr>
                <th>No.</th><th>Description</th><th class="num">Qty</th><th>Unit</th><th>Brand</th>
                <th>ASVI code</th><th>Our item</th><th class="num">Available</th><th class="num">Short by</th><th>Status</th>
            </tr>
        </thead>
        <tbody>
            @foreach($result['rows'] as $row)
                @php $line = $row['line']; @endphp
                @if($row['kind'] === 'section')
                    <tr class="section"><td colspan="10">{{ $line->description }}</td></tr>
                    @continue
                @endif
                <tr class="{{ $row['status'] }}">
                    <td>{{ $line->item_no }}</td>
                    <td>{{ $line->description }}</td>
                    <td class="num">{{ $fmt($row['required']) }}</td>
                    <td>{{ $line->unit }}</td>
                    <td>{{ $line->brand }}</td>
                    <td class="code">{{ $row['item']?->sku }}</td>
                    <td>{{ $row['item']?->name }}@if($row['unit_mismatch']) <em>(unit differs: {{ $row['item']->unit }})</em>@endif</td>
                    <td class="num">{{ $row['available'] === null ? '' : $fmt($row['available']) }}</td>
                    <td class="num"><strong>{{ $row['short'] > 0 ? $fmt($row['short']) : '' }}</strong></td>
                    <td>{{ $row['status_label'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
