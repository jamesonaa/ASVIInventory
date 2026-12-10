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
                {{ $po->supplier->name ?? 'No supplier' }} &middot; PO date {{ $po->order_date->format('M j, Y') }}
                @if($po->expected_date) &middot; expected {{ $po->expected_date->format('M j, Y') }} @endif
                &middot; entered by {{ $po->creator->name ?? '—' }}
            </div>
        </div>
        <div class="d-flex gap-2 align-items-center">
            @include('purchase-orders._status', ['po' => $po])
            @if($po->isReceivable())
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

    @if($po->notes)
        <div class="asvi-card p-3 mb-3 small"><span class="fw-semibold">Notes:</span> {{ $po->notes }}</div>
    @endif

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
                        &middot; received {{ \App\Models\Item::formatQuantity($line->quantity_received, $line->item->unit) }}
                        @if($po->status !== 'cancelled')
                            &middot; <span class="fw-semibold">{{ \App\Models\Item::formatQuantity($line->remaining(), $line->item->unit) }} still incoming</span>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>
        <div class="table-responsive d-none d-md-block">
            <table class="table asvi-table align-middle">
                <thead><tr><th>Code</th><th>Item</th><th class="text-end">Ordered</th><th class="text-end">Received</th><th class="text-end">Still incoming</th></tr></thead>
                <tbody>
                    @foreach($po->items as $line)
                        <tr>
                            <td class="font-monospace">{{ $line->item->sku }}</td>
                            <td>{{ $line->item->name }}</td>
                            <td class="asvi-num">{{ \App\Models\Item::formatQuantity($line->quantity_ordered, $line->item->unit) }} {{ $line->item->unit }}</td>
                            <td class="asvi-num">{{ \App\Models\Item::formatQuantity($line->quantity_received, $line->item->unit) }}</td>
                            <td class="asvi-num">{{ $po->status === 'cancelled' ? '—' : \App\Models\Item::formatQuantity($line->remaining(), $line->item->unit) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <div class="asvi-card">
        <div class="px-3 py-2 border-bottom fw-bold small">Receipts</div>
        @forelse($po->receipts as $r)
            <div class="px-3 py-2 border-bottom small">
                <div class="fw-semibold">
                    {{ $r->received_date->format('M j, Y') }} &middot; {{ $r->receiver->name ?? '—' }}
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
