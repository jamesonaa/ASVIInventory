@php
    use App\Models\Item;
    $c = config('company');
    $s = $rfq->supplier;
    $logo = 'data:image/png;base64,'.base64_encode((string) file_get_contents(public_path('images/brand/favicon-192.png')));
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title>{{ $rfq->rfq_no }}</title>
    <style>
        @page { margin: 12mm 12mm 14mm; }
        body { font-family: "DejaVu Sans", sans-serif; font-size: 8.5pt; color: #111; margin: 0; }
        table { width: 100%; border-collapse: collapse; }
        td, th { vertical-align: top; }
        .co b { font-size: 13pt; color: #082B51; }
        .co { font-size: 8pt; line-height: 1.4; }
        .title { text-align: right; font-size: 15pt; font-weight: bold; color: #082B51; }
        .rule { border-top: 2px solid #F6B719; margin: 6px 0 10px; }
        .meta td { padding: 2px 0; }
        .lbl { color: #555; width: 78px; }
        .items { margin-top: 10px; }
        .items th { background: #082B51; color: #fff; font-size: 7.5pt; padding: 5px 4px; border: 1px solid #082B51; }
        .items td { border: 1px solid #888; padding: 5px 4px; }
        .items tr { page-break-inside: avoid; }
        .items thead { display: table-header-group; }
        .r { text-align: right; } .ctr { text-align: center; } .spec { color: #555; font-size: 7.5pt; }
        .fill { margin-top: 12px; page-break-inside: avoid; } .fill td { padding: 9px 8px 0 0; }
        .line { border-bottom: 1px solid #333; }
        .note { margin-top: 10px; font-size: 8pt; }
    </style>
</head>
<body>
    <table><tr>
        <td style="width: 58px"><img src="{{ $logo }}" width="50" height="50" alt=""></td>
        <td class="co"><b>{{ $c['name'] }}</b><br>{{ $c['address'] }}<br>{{ $c['phones'] }} | {{ $c['email'] }}</td>
        <td class="title">REQUEST FOR QUOTATION</td>
    </tr></table>
    <div class="rule"></div>
    <table><tr>
        <td style="width: 60%"><table class="meta">
            <tr><td class="lbl">Supplier</td><td><strong>{{ $s->name }}</strong></td></tr>
            <tr><td class="lbl">Attention</td><td>{{ $s->contact_person ?: '-' }}</td></tr>
            <tr><td class="lbl">Address</td><td>{{ $s->address ?: '-' }}</td></tr>
            <tr><td class="lbl">Contact</td><td>{{ implode(' | ', array_filter([$s->phone, $s->email])) ?: '-' }}</td></tr>
        </table></td>
        <td><table class="meta">
            <tr><td class="lbl">RFQ No.</td><td><strong>{{ $rfq->rfq_no }}</strong></td></tr>
            <tr><td class="lbl">Date</td><td>{{ ($rfq->sent_at ?? now())->timezone('Asia/Manila')->format('F j, Y') }}</td></tr>
            <tr><td class="lbl">Reply by</td><td>{{ $rfq->reply_by?->format('F j, Y') ?? '-' }}</td></tr>
        </table></td>
    </tr></table>
    <p>Please quote your best price for the items below. Kindly fill in the blank columns and return this form to {{ $c['rfq_from'] }}.</p>
    <table class="items">
        <thead><tr><th style="width: 4%">No.</th><th style="width: 33%">Item and specifications</th><th style="width: 7%">Qty</th><th style="width: 6%">Unit</th><th style="width: 12%">Unit price (PHP)</th><th style="width: 12%">VAT-ex price (PHP)</th><th style="width: 12%">VAT-inc price (PHP)</th><th style="width: 14%">Warranty</th></tr></thead>
        <tbody>
            @foreach($rfq->lines as $l)
                <tr><td class="ctr">{{ $loop->iteration }}</td><td>{{ $l->description }}@if($l->spec)<br><span class="spec">{{ $l->spec }}</span>@endif</td><td class="r">{{ Item::formatQuantity($l->quantity, $l->unit) }}</td><td class="ctr">{{ $l->unit }}</td><td></td><td></td><td></td><td></td></tr>
            @endforeach
            <tr><td colspan="5" class="r"><strong>TOTAL</strong></td><td></td><td></td><td></td></tr>
        </tbody>
    </table>
    @if($rfq->notes)<div class="note"><strong>Note:</strong> {{ $rfq->notes }}</div>@endif
    <table class="fill">
        <tr><td style="width: 17%">Quotation no. / date</td><td class="line" style="width: 31%"></td><td style="width: 4%"></td><td style="width: 17%">Payment terms</td><td class="line"></td></tr>
        <tr><td>Delivery lead time</td><td class="line"></td><td></td><td>Price valid until</td><td class="line"></td></tr>
        <tr><td>Quoted by (name, signature)</td><td class="line"></td><td></td><td>Date</td><td class="line"></td></tr>
    </table>
    <div class="note">This is a request for quotation only. It is not a purchase order.</div>
</body>
</html>
