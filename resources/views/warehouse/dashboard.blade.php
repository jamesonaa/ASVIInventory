@extends('layouts.app')

@section('title', 'Warehouse Dashboard')
@section('page-title', 'Warehouse Dashboard')
@section('page-subtitle', 'Incoming, current and outgoing stock')

@include('warehouse._styles')

@section('content')
    <div class="wh-tiles">
        <div class="wh-tile incoming">
            <div class="wh-tile-top"><span class="wh-tile-label">Incoming</span><i class="bi bi-box-seam wh-tile-icon"></i></div>
            <div class="wh-tile-value">{{ number_format($incoming['pos']) }}</div>
            <div class="wh-tile-note">
                PO{{ $incoming['pos'] === 1 ? '' : 's' }} waiting &middot;
                {{ \App\Models\Item::formatQuantity($incoming['units']) }} units not yet received
            </div>
        </div>
        <div class="wh-tile current">
            <div class="wh-tile-top"><span class="wh-tile-label">Count</span><i class="bi bi-clipboard-check wh-tile-icon"></i></div>
            <div class="wh-tile-value">{{ number_format($current['items']) }}</div>
            <div class="wh-tile-note">items in stock now &middot; {{ \App\Models\Item::formatQuantity($current['units']) }} units on hand</div>
        </div>
        <div class="wh-tile outgoing">
            <div class="wh-tile-top"><span class="wh-tile-label">Outgoing</span><i class="bi bi-send wh-tile-icon"></i></div>
            <div class="wh-tile-value">{{ number_format($outgoing['count']) }}</div>
            <div class="wh-tile-note">for delivery &middot; coming soon</div>
        </div>
    </div>

    <div class="wh-actions">
        <a href="{{ route('warehouse.receive.index') }}" class="wh-action primary">
            <span class="wh-action-icon"><i class="bi bi-box-arrow-in-down"></i></span>
            <span class="wh-action-text"><span class="wh-action-title">Receive</span><span class="wh-action-sub">Check in items from a PO</span></span>
            <i class="bi bi-chevron-right wh-action-go"></i>
        </a>
        <span class="wh-action disabled" aria-disabled="true">
            <span class="wh-action-icon"><i class="bi bi-truck"></i></span>
            <span class="wh-action-text"><span class="wh-action-title">Deliver</span><span class="wh-action-sub">Send items out to a site</span></span>
            <span class="wh-soon">Soon</span>
        </span>
        <span class="wh-action disabled" aria-disabled="true">
            <span class="wh-action-icon"><i class="bi bi-calendar-week"></i></span>
            <span class="wh-action-text"><span class="wh-action-title">Schedules</span><span class="wh-action-sub">Upcoming deliveries and pickups</span></span>
            <span class="wh-soon">Soon</span>
        </span>
    </div>

    <div class="asvi-card">
        <div class="px-3 py-2 border-bottom d-flex justify-content-between align-items-center">
            <span class="fw-bold small">Last received</span>
            <a href="{{ route('items.index') }}" class="small">Current inventory &rsaquo;</a>
        </div>
        @if($recent->isEmpty())
            <div class="p-4 text-center small text-muted">Nothing received yet. Tap Receive to start.</div>
        @else
            <div class="table-responsive">
                <table class="table asvi-table align-middle">
                    <thead>
                        <tr><th>Date</th><th>PO #</th><th class="text-end">Items</th><th>Received by</th><th>Comment</th></tr>
                    </thead>
                    <tbody>
                        @foreach($recent as $r)
                            <tr>
                                <td class="text-nowrap">{{ $r->received_date->format('M j, Y') }}</td>
                                <td class="font-monospace fw-semibold">{{ $r->purchaseOrder->po_number }}</td>
                                <td class="asvi-num">{{ $r->lines_count }}</td>
                                <td>{{ $r->receiver->name ?? '—' }}</td>
                                <td class="text-muted small">{{ $r->comment ?? '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
@endsection
