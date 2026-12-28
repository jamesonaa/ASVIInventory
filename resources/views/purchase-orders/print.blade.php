@php
    use App\Models\Item;
    use App\Models\PurchaseOrder;

    $peso = fn ($v) => $v === null ? '' : number_format((float) $v, 2);
    $receipts = $po->receipts->values();
    $deliveryCols = max(3, $receipts->count());
    // qty received per PO line per delivery
    $perDelivery = [];
    foreach ($receipts as $d => $r) {
        foreach ($r->lines as $l) {
            $perDelivery[$l->purchase_order_item_id][$d] = ($perDelivery[$l->purchase_order_item_id][$d] ?? 0) + (float) $l->quantity;
        }
    }
    $rows = max(19, $po->items->count());
    $recordRows = max(3, $receipts->count());
    $total = $seesPrices ? $po->totalAmount() : null;
    $orderCols = $seesPrices ? 6 : 4;
    $date = fn ($d) => $d?->format('M j, Y') ?? '';
    $join = fn (...$parts) => implode(' / ', array_filter($parts, fn ($p) => $p !== null && $p !== ''));
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>PO {{ $po->po_number }} — ASVI-PO-01</title>
    <link rel="icon" type="image/png" href="{{ asset('images/brand/asvi-logo.webp') }}">
    <style>
        @page { size: A4 portrait; margin: 10mm; }
        * { box-sizing: border-box; }
        body { font-family: Arial, Helvetica, sans-serif; color: #111; margin: 0; background: #e9ecef; font-size: 8.5pt; }
        .sheet { width: 210mm; min-height: 297mm; margin: 12px auto; background: #fff; padding: 10mm; box-shadow: 0 2px 10px rgba(0,0,0,.15); }
        .toolbar { text-align: center; padding: 10px; }
        .toolbar button, .toolbar a { font: inherit; font-size: 10pt; padding: 6px 14px; margin: 0 4px; border-radius: 4px; border: 1px solid #082B51; background: #082B51; color: #fff; cursor: pointer; text-decoration: none; display: inline-block; }
        .toolbar a { background: #fff; color: #082B51; }
        .head { display: flex; align-items: flex-start; gap: 12px; margin-bottom: 8px; }
        .head img { width: 64px; height: 64px; object-fit: contain; }
        .co { flex: 1; font-size: 7.5pt; line-height: 1.35; }
        .co b { display: block; font-size: 11pt; margin-bottom: 3px; }
        .title { text-align: right; font-size: 7.5pt; }
        .title b { display: block; font-size: 15pt; margin-bottom: 4px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 8px; table-layout: fixed; }
        td, th { border: 1px solid #333; padding: 2px 4px; vertical-align: top; }
        .sec th.bar { background: #d9d9d9; text-align: left; font-size: 8pt; text-transform: uppercase; }
        .lbl { display: block; font-size: 6.5pt; text-transform: uppercase; color: #333; }
        .val { display: block; min-height: 12px; font-size: 8.5pt; font-weight: bold; word-wrap: break-word; }
        .items th { background: #f0f0f0; font-size: 7pt; text-align: center; vertical-align: middle; }
        .items td { height: 15px; font-size: 7.5pt; vertical-align: middle; }
        .num { text-align: right; font-variant-numeric: tabular-nums; }
        .ctr { text-align: center; }
        .desc { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
        .sig td { height: 70px; vertical-align: bottom; text-align: center; font-size: 7pt; }
        .sig .line { border-top: 1px solid #333; margin: 0 10px 2px; padding-top: 2px; }
        .sig .name { font-size: 8.5pt; font-weight: bold; min-height: 12px; }
        .sig .date { text-align: left; margin-top: 4px; }
        .foot { display: flex; justify-content: space-between; font-size: 6.5pt; color: #333; margin-top: 4px; }
        @media print {
            body { background: #fff; }
            .toolbar { display: none; }
            .sheet { margin: 0; box-shadow: none; width: auto; min-height: 0; padding: 0; }
        }
        @media screen and (max-width: 820px) {
            .sheet { width: auto; min-height: 0; margin: 0; padding: 4mm; overflow-x: auto; }
            .sheet > * { min-width: 680px; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <button type="button" onclick="window.print()">Print / Save as PDF</button>
        <a href="{{ route('purchase-orders.show', $po) }}">Back to PO</a>
    </div>

    <div class="sheet">
        <div class="head">
            <img src="{{ asset('images/brand/asvi-logo.webp') }}" alt="ASVI logo">
            <div class="co">
                <b>APOLLO SOLAR VENTURES INC.</b>
                1864 District 4A, Brgy. Marauoy, Lipa City, Batangas 4217<br>
                0969 049 4415 &nbsp;|&nbsp; (043) 223 1359<br>
                info@apollosolarventures.com
            </div>
            <div class="title">
                <b>PURCHASE ORDER</b>
                Form code: ASVI-PO-01<br>Rev. 0 - Nov 2026
            </div>
        </div>

        {{-- Tracking details --}}
        <table class="sec">
            <colgroup><col style="width:25%"><col style="width:25%"><col style="width:25%"><col style="width:25%"></colgroup>
            <tr><th class="bar" colspan="4">Tracking details</th></tr>
            <tr>
                <td><span class="lbl">PO No.</span><span class="val">{{ $po->po_number }}</span></td>
                <td><span class="lbl">Job Order No.</span><span class="val">{{ $po->job_order_no }}</span></td>
                <td><span class="lbl">PR No.</span><span class="val">{{ $po->pr_no }}</span></td>
                <td><span class="lbl">Date issued</span><span class="val">{{ $date($po->order_date) }}</span></td>
            </tr>
            <tr>
                <td colspan="2"><span class="lbl">Supplier name</span><span class="val">{{ $po->supplier->name ?? '' }}</span></td>
                <td colspan="2"><span class="lbl">Contact person / mobile no.</span><span class="val">{{ $join($po->supplier_contact_person, $po->supplier_contact_mobile) }}</span></td>
            </tr>
            <tr>
                <td colspan="3"><span class="lbl">Supplier address</span><span class="val">{{ $po->supplier_address }}</span></td>
                <td><span class="lbl">Supplier quotation no. / date</span><span class="val">{{ $join($po->quotation_no, $date($po->quotation_date)) }}</span></td>
            </tr>
            <tr>
                <td colspan="3"><span class="lbl">Deliver to (final delivery site)</span><span class="val">{{ $po->deliver_to }}</span></td>
                <td><span class="lbl">Agreed delivery date</span><span class="val">{{ $date($po->expected_date) }}</span></td>
            </tr>
            <tr>
                <td colspan="2"><span class="lbl">Payment terms</span><span class="val">{{ $po->payment_terms }}</span></td>
                <td><span class="lbl">Cheque no. / date</span><span class="val">{{ $join($po->cheque_no, $date($po->cheque_date)) }}</span></td>
                <td><span class="lbl">Site contact (technical team)</span><span class="val">{{ $po->site_contact }}</span></td>
            </tr>
        </table>

        {{-- Items --}}
        <table class="sec items">
            <colgroup>
                <col style="width:5%"><col><col style="width:6%"><col style="width:7%">@if($seesPrices)<col style="width:10%"><col style="width:11%">@endif
                @for($d = 0; $d < $deliveryCols; $d++)<col style="width:{{ $deliveryCols > 3 ? 5 : 6.5 }}%">@endfor
                <col style="width:8%">
            </colgroup>
            <tr><th class="bar" colspan="{{ $orderCols + 1 + $deliveryCols }}" style="text-align:left">Items ordered and quantities received</th></tr>
            <tr><th colspan="{{ $orderCols }}">ORDER</th><th colspan="{{ $deliveryCols + 1 }}">QTY RECEIVED PER DELIVERY (file copy)</th></tr>
            <tr>
                <th>No.</th><th>Item description</th><th>Unit</th><th>Qty ordered</th>@if($seesPrices)<th>Unit price (PHP)</th><th>Amount (PHP)</th>@endif
                @for($d = 0; $d < $deliveryCols; $d++)<th>{{ PurchaseOrder::ordinal($d + 1) }}</th>@endfor
                <th>Balance</th>
            </tr>
            @for($i = 0; $i < $rows; $i++)
                @php $line = $po->items[$i] ?? null; @endphp
                <tr>
                    <td class="ctr">{{ $i + 1 }}</td>
                    @if($line)
                        @php $unit = $line->item->unit; @endphp
                        <td class="desc" title="{{ $line->item->sku }} {{ $line->item->name }}">{{ $line->item->sku }} – {{ $line->item->name }}</td>
                        <td class="ctr">{{ $unit }}</td>
                        <td class="num">{{ Item::formatQuantity($line->quantity_ordered, $unit) }}</td>
                        @if($seesPrices)
                        <td class="num">{{ $peso($line->unit_price) }}</td>
                        <td class="num">{{ $peso($line->amount()) }}</td>
                        @endif
                        @for($d = 0; $d < $deliveryCols; $d++)
                            @php $q = $perDelivery[$line->id][$d] ?? null; @endphp
                            <td class="num">{{ $q !== null ? Item::formatQuantity($q, $unit) : '' }}</td>
                        @endfor
                        <td class="num">{{ $receipts->isNotEmpty() ? Item::formatQuantity($line->remaining(), $unit) : '' }}</td>
                    @else
                        @for($c = 1; $c < $orderCols; $c++)<td></td>@endfor
                        @for($d = 0; $d <= $deliveryCols; $d++)<td></td>@endfor
                    @endif
                </tr>
            @endfor
            @if($seesPrices)
            <tr>
                <td colspan="5" class="num" style="border:0; font-weight:bold; padding-top:4px">TOTAL PO AMOUNT (PHP)</td>
                <td class="num" style="font-weight:bold">{{ $peso($total) }}</td>
                <td colspan="{{ $deliveryCols + 1 }}" style="border:0"></td>
            </tr>
            @endif
        </table>

        {{-- Receiving record --}}
        <table class="sec items">
            <colgroup><col style="width:9%"><col style="width:14%"><col style="width:16%"><col style="width:30%"><col></colgroup>
            <tr><th class="bar" colspan="5" style="text-align:left">Receiving record (file copy only; fill in when items arrive)</th></tr>
            <tr><th>Delivery</th><th>Date received</th><th>Supplier DR No.</th><th>Received by (signature over printed name)</th><th>Condition / remarks</th></tr>
            @for($d = 0; $d < $recordRows; $d++)
                @php $r = $receipts[$d] ?? null; @endphp
                <tr>
                    <td>{{ PurchaseOrder::ordinal($d + 1) }}</td>
                    <td>{{ $r ? $date($r->received_date) : '' }}</td>
                    <td>{{ $r->supplier_dr_no ?? '' }}</td>
                    <td>{{ $r?->receiver?->name ?? '' }}</td>
                    <td>{{ $r->comment ?? '' }}</td>
                </tr>
            @endfor
        </table>

        {{-- Signatures --}}
        <table class="sec sig">
            <tr><th class="bar">Prepared by</th><th class="bar">Approved by</th><th class="bar">Conforme</th></tr>
            <tr>
                <td><div class="name">{{ $po->creator->name ?? '' }}</div><div class="line">Signature over printed name<br><b>Secretariat</b></div><div class="date">Date: ____________________</div></td>
                <td><div class="name">{{ $po->approved_by_name }}</div><div class="line">Signature over printed name<br><b>President</b></div><div class="date">Date: ____________________</div></td>
                <td><div class="name">{{ $po->supplier_contact_person }}</div><div class="line">Signature over printed name<br><b>Supplier's authorized representative</b></div><div class="date">Date: ____________________</div></td>
            </tr>
        </table>

        <div class="foot">
            <span>ASVI-PO-01 &nbsp;|&nbsp; Rev. 0 - Nov 2026 &nbsp;|&nbsp; Write the Job No. on every form of the same project.</span>
            <span>Original: supplier &nbsp;|&nbsp; File copy with receiving record: client folder</span>
        </div>
    </div>
</body>
</html>
