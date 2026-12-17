@extends('layouts.app')

@section('title', 'Warehouse Dashboard')
@section('page-title', 'Warehouse Dashboard')
@section('page-subtitle', 'Incoming, current and outgoing stock')

@include('warehouse._styles')

@section('content')
    @php
        $whBadges = app(\App\Services\NotificationFeed::class)->moduleBadges(auth()->user());
        $hour = (int) now()->format('G');
        $greet = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
        $fmt = fn ($q) => \App\Models\Item::formatQuantity($q);
    @endphp
    <div class="wh-hello">
        <div class="wh-hello-name">{{ $greet }}, {{ \Illuminate\Support\Str::of(auth()->user()->name)->before(' ') }}</div>
        <div class="wh-hello-date">{{ now()->format('l, F j, Y') }}</div>
    </div>

    <div class="d-flex justify-content-end small text-muted mb-1" aria-live="off"><span data-live-stamp><i class="bi bi-arrow-repeat me-1"></i>Updates by itself</span></div>
    <div class="wh-tiles" data-live-refresh="wh-tiles">
        <a href="{{ route('warehouse.receive.index') }}" class="wh-tile wh-tile-link incoming">
            <div class="wh-tile-top"><span class="wh-tile-label">Incoming</span><span class="wh-tile-icon"><i class="bi bi-box-arrow-in-down"></i></span></div>
            <div class="wh-tile-value">{{ number_format($incoming['pos']) }}</div>
            <div class="wh-tile-note">PO{{ $incoming['pos'] === 1 ? '' : 's' }} waiting &middot; {{ $fmt($incoming['units']) }} units not yet received</div>
            <span class="wh-tile-view">View <i class="bi bi-chevron-right"></i></span>
        </a>
        <a href="{{ route('items.index', ['status' => 'in_stock']) }}" class="wh-tile wh-tile-link current">
            <div class="wh-tile-top"><span class="wh-tile-label">Current</span><span class="wh-tile-icon"><i class="bi bi-boxes"></i></span></div>
            <div class="wh-tile-value">{{ number_format($current['items']) }}</div>
            <div class="wh-tile-note">items in stock now &middot; {{ $fmt($current['units']) }} units on hand</div>
            <span class="wh-tile-view">View <i class="bi bi-chevron-right"></i></span>
        </a>
        <a href="{{ route('warehouse.schedules.index') }}" class="wh-tile wh-tile-link outgoing">
            <div class="wh-tile-top"><span class="wh-tile-label">Outgoing</span><span class="wh-tile-icon"><i class="bi bi-box-arrow-up"></i></span></div>
            <div class="wh-tile-value">{{ number_format($outgoing['count']) }}</div>
            <div class="wh-tile-note">deliver{{ $outgoing['count'] === 1 ? 'y' : 'ies' }} to go out &middot; {{ $fmt($outgoing['units']) }} units set aside</div>
            <span class="wh-tile-view">View <i class="bi bi-chevron-right"></i></span>
        </a>
    </div>

    <div class="wh-actions">
        <a href="{{ route('warehouse.receive.index') }}" class="wh-action primary">
            <span class="wh-action-icon wh-action-pollo"><img src="{{ asset('images/pollo/pollo-receive.jpg') }}" alt="" width="64" height="64"></span>
            <span class="wh-action-text"><span class="wh-action-title">Receive @include('layouts.partials.module-badge', ['badges' => $whBadges, 'key' => 'receive', 'class' => 'ms-1 align-middle'])</span><span class="wh-action-sub">Check in a delivery against its PO</span></span>
            <i class="bi bi-chevron-right wh-action-go"></i>
        </a>
        <a href="{{ route('warehouse.deliver.index') }}" class="wh-action deliver">
            <span class="wh-action-icon wh-action-pollo"><img src="{{ asset('images/pollo/pollo-deliver.jpg') }}" alt="" width="64" height="64"></span>
            <span class="wh-action-text"><span class="wh-action-title">Deliver @include('layouts.partials.module-badge', ['badges' => $whBadges, 'key' => 'deliver', 'class' => 'ms-1 align-middle'])</span><span class="wh-action-sub">Send items out to a client site</span></span>
            <i class="bi bi-chevron-right wh-action-go"></i>
        </a>
        <a href="{{ route('warehouse.schedules.index') }}" class="wh-action schedules">
            <span class="wh-action-icon wh-action-pollo"><img src="{{ asset('images/pollo/pollo-schedules.jpg') }}" alt="" width="64" height="64"></span>
            <span class="wh-action-text"><span class="wh-action-title">Schedules @include('layouts.partials.module-badge', ['badges' => $whBadges, 'key' => 'schedules', 'class' => 'ms-1 align-middle'])</span><span class="wh-action-sub">@if($outgoing['unscheduled'] > 0){{ $outgoing['unscheduled'] }} waiting for a dispatch date @else Dispatch dates and list of schedule @endif</span></span>
            <i class="bi bi-chevron-right wh-action-go"></i>
        </a>
    </div>

    <div class="asvi-card" data-live-refresh="wh-last-received">
        <div class="px-3 py-2 border-bottom d-flex justify-content-between align-items-center">
            <span class="fw-bold small">Last received</span>
            <a href="{{ route('items.index') }}" class="small wh-card-link">Current inventory &rsaquo;</a>
        </div>
        @if($recent->isEmpty())
            <div class="p-4 text-center small text-muted">Nothing received yet. Tap Receive to start.</div>
        @else
            {{-- Phone: one row per receipt --}}
            <div class="d-md-none">
                @foreach($recent as $r)
                    <div class="wh-mlist-row d-flex align-items-center gap-3">
                        <span class="wh-recent-icon"><i class="bi bi-check2"></i></span>
                        <div class="min-w-0 flex-grow-1">
                            <div class="fw-semibold font-monospace text-break">{{ $r->purchaseOrder->po_number }}</div>
                            <div class="small text-muted">{{ $r->lines_count }} item{{ $r->lines_count === 1 ? '' : 's' }} &middot; {{ $r->receiver->name ?? '—' }}@if($r->comment) &middot; “{{ \Illuminate\Support\Str::limit($r->comment, 40) }}”@endif</div>
                        </div>
                        <div class="small text-muted text-nowrap">{{ $r->received_date->format('M j') }}</div>
                    </div>
                @endforeach
            </div>
            <div class="table-responsive d-none d-md-block">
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
