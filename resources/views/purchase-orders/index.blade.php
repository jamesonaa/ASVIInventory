@extends('layouts.app')

@section('title', 'Purchase Orders')
@section('page-title', 'Purchase Orders')
@section('page-subtitle', 'POs the warehouse can receive against')

@include('warehouse._styles')

@section('content')
    <div class="asvi-page-header">
        <div>
            <div class="asvi-page-context">Purchasing &rsaquo; Purchase Orders</div>
            <h2 class="h1 mb-0">Purchase Orders</h2>
        </div>
        <div class="d-flex flex-wrap gap-2 wh-search">
            <form method="GET" class="d-flex gap-2 flex-grow-1">
                <select name="status" class="form-select form-select-sm" onchange="this.form.submit()" aria-label="Filter by status">
                    <option value="">All statuses</option>
                    @foreach(['open' => 'Waiting', 'partial' => 'Partly received', 'received' => 'Received', 'cancelled' => 'Cancelled'] as $value => $label)
                        <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </form>
            <a href="{{ route('purchase-orders.create') }}" class="btn btn-sm btn-asvi-primary"><i class="bi bi-plus-lg me-1"></i>New PO</a>
        </div>
    </div>

    <div class="asvi-card">
        @if($orders->isEmpty())
            <div class="p-4 text-center small text-muted">No Purchase Orders yet. Click New PO to copy one into the system.</div>
        @else
            {{-- Phone: one row per PO --}}
            <div class="d-md-none">
                @foreach($orders as $po)
                    <a href="{{ route('purchase-orders.show', $po) }}" class="wh-mlist-row">
                        <div class="d-flex justify-content-between align-items-center gap-2">
                            <span class="wh-po-no">{{ $po->po_number }}</span>
                            @include('purchase-orders._status', ['po' => $po])
                        </div>
                        <div class="small text-muted">
                            {{ $po->supplier->name ?? '—' }} &middot; {{ $po->items_count }} item{{ $po->items_count === 1 ? '' : 's' }}
                            &middot; {{ $po->order_date->format('M j, Y') }}
                        </div>
                    </a>
                @endforeach
            </div>
            <div class="table-responsive d-none d-md-block">
                <table class="table asvi-table align-middle">
                    <thead>
                        <tr><th>PO #</th><th>Supplier</th><th>PO date</th><th>Expected</th><th class="text-end">Items</th><th>Status</th></tr>
                    </thead>
                    <tbody>
                        @foreach($orders as $po)
                            <tr>
                                <td><a href="{{ route('purchase-orders.show', $po) }}" class="font-monospace fw-semibold">{{ $po->po_number }}</a></td>
                                <td>{{ $po->supplier->name ?? '—' }}</td>
                                <td class="text-nowrap">{{ $po->order_date->format('M j, Y') }}</td>
                                <td class="text-nowrap">{{ $po->expected_date?->format('M j, Y') ?? '—' }}</td>
                                <td class="asvi-num">{{ $po->items_count }}</td>
                                <td>@include('purchase-orders._status', ['po' => $po])</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="p-2">{{ $orders->links() }}</div>
        @endif
    </div>
@endsection
