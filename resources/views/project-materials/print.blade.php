<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $project->name }} — Project Materials — ASVI Inventory</title>
    <style>
        * { box-sizing: border-box; }
        body { font-family: "Segoe UI", Arial, sans-serif; color: #1f2933; margin: 24px; font-size: 12px; }
        header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #0B2D50; padding-bottom: 10px; margin-bottom: 14px; }
        h1 { font-size: 18px; margin: 0; color: #0B2D50; }
        h2 { font-size: 13px; margin: 18px 0 6px; color: #0B2D50; text-transform: uppercase; letter-spacing: .04em; }
        .muted { color: #5A6B7C; }
        .meta { text-align: right; line-height: 1.5; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #d5d9de; padding: 5px 7px; text-align: left; vertical-align: top; }
        th { background: #f1f3f5; font-size: 11px; text-transform: uppercase; letter-spacing: .03em; }
        td.num, th.num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
        tr { page-break-inside: avoid; }
        .code { font-family: Consolas, monospace; font-weight: 700; white-space: nowrap; }
        .toolbar { margin-bottom: 16px; }
        .toolbar button { font: inherit; padding: 6px 14px; border: 1px solid #0B2D50; background: #0B2D50; color: #fff; border-radius: 6px; cursor: pointer; }
        .signatures { display: flex; gap: 40px; margin-top: 36px; }
        .signatures div { flex: 1; border-top: 1px solid #1f2933; padding-top: 4px; text-align: center; }
        @media print { body { margin: 10mm; } .toolbar { display: none; } }
    </style>
</head>
<body>
    @php $qty = fn ($value, $unit) => \App\Models\Item::formatQuantity((float) $value, $unit ?? ''); @endphp

    <div class="toolbar"><button type="button" onclick="window.print()">Print</button></div>

    <header>
        <div>
            <div class="muted">Apollo Solar Ventures Inc. · ASVI Inventory</div>
            <h1>Project Materials: {{ $project->name }}</h1>
            <div class="muted">{{ $project->code }}{{ $project->location ? ' · '.$project->location : '' }}</div>
        </div>
        <div class="meta">
            <div><strong>Period:</strong>
                {{ $filters['from'] ? \Illuminate\Support\Carbon::parse($filters['from'])->format('M j, Y') : 'All dates' }}
                @if($filters['from'] || $filters['to']) to {{ $filters['to'] ? \Illuminate\Support\Carbon::parse($filters['to'])->format('M j, Y') : 'today' }} @endif
            </div>
            @if($filters['q'] !== '')<div><strong>Search:</strong> {{ $filters['q'] }}</div>@endif
            <div><strong>Printed:</strong> {{ now()->format('M j, Y g:i A') }}</div>
            <div>{{ $lines->count() }} lines · {{ $summary->count() }} items</div>
        </div>
    </header>

    <h2>Total per item</h2>
    @if($summary->isEmpty())
        <p class="muted">No materials issued for these filters.</p>
    @else
        <table>
            <thead><tr><th>Item Code</th><th>Item</th><th class="num">Deliveries</th><th class="num">Total issued</th><th>Unit</th></tr></thead>
            <tbody>
                @foreach($summary as $row)
                    <tr>
                        <td class="code">{{ $row->item?->sku }}</td>
                        <td>{{ $row->item?->name }}</td>
                        <td class="num">{{ $row->line_count }}</td>
                        <td class="num"><strong>{{ $qty($row->total_qty, $row->item?->unit) }}</strong></td>
                        <td>{{ $row->item?->unit }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <h2>Deliveries</h2>
        <table>
            <thead><tr><th>Date</th><th>Item Code</th><th>Item</th><th class="num">Qty</th><th>Unit</th><th>Reference</th><th>Issued To</th><th>Remarks</th></tr></thead>
            <tbody>
                @foreach($lines as $line)
                    <tr>
                        <td style="white-space: nowrap">{{ $line->transaction_date?->format('Y-m-d') }}</td>
                        <td class="code">{{ $line->item?->sku }}</td>
                        <td>{{ $line->item?->name }}</td>
                        <td class="num">{{ $qty($line->quantity, $line->item?->unit) }}</td>
                        <td>{{ $line->item?->unit }}</td>
                        <td class="code">{{ $line->reference }}</td>
                        <td>{{ $line->handled_by }}</td>
                        <td>{{ $line->notes }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="signatures">
        <div>Prepared by</div>
        <div>Checked by</div>
        <div>Received by (site)</div>
    </div>
</body>
</html>
