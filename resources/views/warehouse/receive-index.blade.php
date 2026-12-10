@extends('layouts.app')

@section('title', 'Receive')
@section('page-title', 'Receive')
@section('page-subtitle', 'Purchase Orders waiting for delivery')

@include('warehouse._styles')

@section('content')
    <div class="asvi-page-header">
        <div>
            <div class="asvi-page-context"><a href="{{ route('warehouse.dashboard') }}">Dashboard</a> &rsaquo; Receive</div>
            <h2 class="h1 mb-0">Purchase Order List</h2>
        </div>
        <form method="GET" action="{{ route('warehouse.receive.index') }}" class="d-flex gap-2 wh-search">
            <a href="{{ route('purchase-orders.create') }}" class="btn btn-sm btn-outline-secondary text-nowrap"><i class="bi bi-plus-lg me-1"></i>New PO</a>
            <input type="search" name="q" value="{{ $search }}" class="form-control form-control-sm" placeholder="Find PO #" aria-label="Find PO number">
            <button class="btn btn-sm btn-outline-secondary" type="submit"><i class="bi bi-search"></i></button>
        </form>
    </div>

    <div class="asvi-card">
        @forelse($orders as $po)
            <div class="wh-po-row">
                <div class="min-w-0">
                    <div class="wh-po-no">PO # {{ $po->po_number }}</div>
                    <div class="small text-muted text-truncate">
                        {{ $po->supplier->name ?? 'No supplier' }} &middot; {{ $po->items_count }} item{{ $po->items_count === 1 ? '' : 's' }}
                        &middot; ordered {{ $po->order_date->format('M j, Y') }}
                        @if($po->status === \App\Models\PurchaseOrder::STATUS_PARTIAL)
                            &middot; <span class="text-warning-emphasis fw-semibold">Partly received</span>
                        @endif
                    </div>
                </div>
                <a href="{{ route('warehouse.receive.show', $po) }}" class="btn btn-asvi-primary">
                    <i class="bi bi-box-arrow-in-down me-1"></i>Receive
                </a>
            </div>
        @empty
            <div class="p-4 text-center small text-muted">
                @if($search !== '')
                    No waiting PO matches "{{ $search }}".
                @else
                    No Purchase Orders are waiting. Tap New PO to add one.
                @endif
            </div>
        @endforelse
    </div>
@endsection
