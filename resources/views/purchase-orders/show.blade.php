@extends('layouts.app')

@section('title', 'PO '.$po->po_number)
@section('page-title', 'Purchase Order')
@section('page-subtitle', 'PO # '.$po->po_number)

@include('warehouse._styles')

@section('content')
    <div class="asvi-page-header">
        <div>
            <div class="asvi-page-context"><a href="{{ route('purchase-orders.index') }}">Purchase Orders</a> &rsaquo; {{ $po->po_number }}</div>
            <h2 class="h1 mb-0 font-monospace text-break">PO # {{ $po->po_number }}</h2>
            <div class="small text-muted">
                {{ $po->supplier->name ?? 'No supplier' }} &middot; issued {{ $po->order_date->format('M j, Y') }}
                @if($po->expected_date) &middot; delivery due {{ $po->expected_date->format('M j, Y') }} @endif
                &middot; entered by {{ $po->creator->name ?? '—' }}
            </div>
        </div>
        <div class="d-flex gap-2 align-items-center">
            @include('purchase-orders._status', ['po' => $po])
            <a href="{{ route('purchase-orders.print', $po) }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary"><i class="bi bi-printer me-1"></i>Print</a>
            @if($po->isReceivable() && auth()->user()->canUse('warehouse'))
                <a href="{{ route('warehouse.receive.show', $po) }}" class="btn btn-sm btn-asvi-primary">Receive</a>
            @endif
            @if($po->isReceivable() && auth()->user()->isAdmin())
                <form method="POST" action="{{ route('purchase-orders.cancel', $po) }}">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-outline-danger">Cancel PO</button>
                </form>
            @endif
        </div>
    </div>

    @php
        $peso = fn ($v) => $v === null ? '—' : number_format((float) $v, 2);
        $details = [
            'Job Order No.' => $po->job_order_no,
            'PR No.' => $po->pr_no,
            'Date issued' => $po->order_date?->format('M j, Y'),
            'Supplier' => $po->supplier->name ?? null,
            'Contact person / mobile' => trim(($po->supplier_contact_person ?? '').($po->supplier_contact_mobile ? ' · '.$po->supplier_contact_mobile : '')),
            'Supplier address' => $po->supplier_address,
            'Quotation no. / date' => trim(($po->quotation_no ?? '').($po->quotation_date ? ' · '.$po->quotation_date->format('M j, Y') : '')),
            'Deliver to' => $po->deliver_to,
            'Agreed delivery date' => $po->expected_date?->format('M j, Y'),
            'Payment terms' => $po->payment_terms,
            'Cheque no. / date' => trim(($po->cheque_no ?? '').($po->cheque_date ? ' · '.$po->cheque_date->format('M j, Y') : '')),
            'Site contact' => $po->site_contact,
            'Prepared by' => $po->creator->name ?? null,
            'Approved by' => $po->approved_by_name,
            'Notes' => $po->notes,
        ];
        $total = $seesPrices ? $po->totalAmount() : null;
        $unpriced = $seesPrices ? $po->items->whereNull('unit_price') : collect();
    @endphp

    <div class="asvi-card mb-3">
        <div class="px-3 py-2 border-bottom fw-bold small">Tracking details</div>
        <dl class="row g-0 mb-0 px-3 py-2 small">
            @foreach($details as $label => $value)
                <dt class="col-5 col-md-2 fw-semibold text-muted py-1">{{ $label }}</dt>
                <dd class="col-7 col-md-4 mb-0 py-1 text-break">{{ $value !== null && $value !== '' ? $value : '—' }}</dd>
            @endforeach
        </dl>
    </div>

    <div class="asvi-card mb-3">
        <div class="px-3 py-2 border-bottom fw-bold small">Items</div>
        {{-- Phone: one row per item --}}
        <div class="d-md-none">
            @foreach($po->items as $line)
                <div class="wh-mlist-row">
                    <div class="font-monospace small text-muted">{{ $line->item->sku }}</div>
                    <div class="fw-semibold">{{ $line->item->name }}</div>
                    <div class="small text-muted">
                        Ordered {{ \App\Models\Item::formatQuantity($line->quantity_ordered, $line->item->unit) }} {{ $line->item->unit }}
                        @if($seesPrices && $line->unit_price !== null) &times; ₱{{ $peso($line->unit_price) }} = ₱{{ $peso($line->amount()) }} @endif
                        &middot; received {{ \App\Models\Item::formatQuantity($line->quantity_received, $line->item->unit) }}
                        @if($po->status !== 'cancelled')
                            &middot; <span class="fw-semibold">{{ \App\Models\Item::formatQuantity($line->remaining(), $line->item->unit) }} still incoming</span>
                        @endif
                    </div>
                </div>
            @endforeach
            @if($total !== null)<div class="wh-mlist-row text-end fw-bold">Total PO amount ₱{{ $peso($total) }}</div>@endif
        </div>
        <div class="table-responsive d-none d-md-block">
            <table class="table asvi-table align-middle">
                <thead><tr><th>Code</th><th>Item</th><th class="text-end">Ordered</th>@if($seesPrices)<th class="text-end">Unit price (PHP)</th><th class="text-end">Amount (PHP)</th>@endif<th class="text-end">Received</th><th class="text-end">Still incoming</th></tr></thead>
                <tbody>
                    @foreach($po->items as $line)
                        <tr>
                            <td class="font-monospace">{{ $line->item->sku }}</td>
                            <td>{{ $line->item->name }}</td>
                            <td class="asvi-num">{{ \App\Models\Item::formatQuantity($line->quantity_ordered, $line->item->unit) }} {{ $line->item->unit }}</td>
                            @if($seesPrices)
                            <td class="asvi-num">{{ $peso($line->unit_price) }}</td>
                            <td class="asvi-num">{{ $peso($line->amount()) }}</td>
                            @endif
                            <td class="asvi-num">{{ \App\Models\Item::formatQuantity($line->quantity_received, $line->item->unit) }}</td>
                            <td class="asvi-num">{{ $po->status === 'cancelled' ? '—' : \App\Models\Item::formatQuantity($line->remaining(), $line->item->unit) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                @if($total !== null)
                    <tfoot><tr><th colspan="4" class="text-end">Total PO amount (PHP)</th><th class="asvi-num">{{ $peso($total) }}</th><th colspan="2"></th></tr></tfoot>
                @endif
            </table>
        </div>
    </div>

    @if($unpriced->isNotEmpty() && $po->status !== 'cancelled')
        <form method="POST" action="{{ route('purchase-orders.prices', $po) }}" class="asvi-card mb-3">
            @csrf @method('PUT')
            <div class="px-3 py-2 border-bottom fw-bold small">Prices to add <span class="fw-normal text-muted">Entered by an account that does not see prices.</span></div>
            <div class="p-3">
                @foreach($unpriced as $line)
                    <div class="row g-2 align-items-center mb-2"><label class="col-12 col-md small" for="price{{ $line->id }}">{{ $line->item->name }}</label>
                        <div class="col-12 col-md-3"><input type="number" id="price{{ $line->id }}" name="prices[{{ $line->id }}]" value="{{ old('prices.'.$line->id) }}" min="0.01" step="0.01" class="form-control form-control-sm text-end" placeholder="Unit price (PHP)"></div></div>
                @endforeach
                <div class="text-end"><button class="btn btn-sm btn-asvi-primary">Save prices</button></div>
            </div>
        </form>
    @endif

    <div class="asvi-card">
        <div class="px-3 py-2 border-bottom fw-bold small">Receiving record</div>
        @forelse($po->receipts as $r)
            <div class="px-3 py-2 border-bottom small">
                <div class="fw-semibold">
                    {{ \App\Models\PurchaseOrder::ordinal($loop->iteration) }} delivery &middot;
                    {{ $r->received_date->format('M j, Y') }} &middot; DR {{ $r->supplier_dr_no ?? '—' }} &middot; {{ $r->receiver->name ?? '—' }}
                    @if($r->scan_confirmed)<span class="text-success ms-1"><i class="bi bi-patch-check-fill"></i> scanned</span>@endif
                    <span class="text-muted fw-normal ms-1">({{ $r->sheet_range }})</span>
                </div>
                <div>
                    @foreach($r->lines as $l)
                        {{ $l->item->sku }} &times; {{ \App\Models\Item::formatQuantity($l->quantity, $l->item->unit) }}@if(! $loop->last), @endif
                    @endforeach
                </div>
                @if($r->comment)<div class="text-muted">“{{ $r->comment }}”</div>@endif
            </div>
        @empty
            <div class="p-3 small text-muted">Nothing received yet.</div>
        @endforelse
    </div>
@endsection
