@extends('layouts.app')

@section('title', 'RFQs')
@section('page-title', 'RFQs')
@section('page-subtitle', 'Requests for quotation to suppliers')

@section('content')
    <div class="asvi-page-header">
        <div><div class="asvi-page-context">Projects &rsaquo; RFQs</div><h2 class="h1 mb-0">Requests for quotation</h2></div>
        <form method="GET"><select name="status" class="form-select form-select-sm" onchange="this.form.submit()" aria-label="Filter by status">
            <option value="">All statuses</option>
            @foreach(['draft' => 'Not sent yet', 'sent' => 'Waiting for reply', 'replied' => 'Quoted', 'cancelled' => 'Cancelled'] as $v => $l)<option value="{{ $v }}" @selected($status === $v)>{{ $l }}</option>@endforeach
        </select></form>
    </div>
    <div class="asvi-card">
        @if($rfqs->isEmpty())
            <div class="p-4 text-center small text-muted">No RFQs here. They are drafted when a job order needs items that are not in stock.</div>
        @else
            <div class="table-responsive"><table class="table asvi-table align-middle">
                <thead><tr><th>RFQ</th><th>Supplier</th><th>Job order</th><th class="text-end">Items</th><th>Reply by</th><th>Status</th></tr></thead>
                <tbody>
                    @foreach($rfqs as $r)
                        <tr>
                            <td><a href="{{ route('rfqs.show', $r) }}" class="font-monospace fw-semibold">{{ $r->rfq_no }}</a></td>
                            <td>{{ $r->supplier->name }}</td>
                            <td><a href="{{ route('job-orders.show', $r->jobOrder) }}">{{ $r->jobOrder->job_order_no }}</a> <span class="small text-muted">{{ $r->jobOrder->client_name }}</span></td>
                            <td class="asvi-num">{{ $r->lines_count }}</td>
                            <td class="text-nowrap {{ $r->status === 'sent' && $r->reply_by?->isPast() && ! $r->reply_by->isToday() ? 'text-danger fw-semibold' : '' }}">{{ $r->reply_by?->format('M j, Y') ?? '—' }}</td>
                            <td><span class="badge text-bg-{{ $r->statusColor() }}">{{ $r->statusLabel() }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
            <div class="p-2">{{ $rfqs->links() }}</div>
        @endif
    </div>
@endsection
