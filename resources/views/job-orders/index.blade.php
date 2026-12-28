@extends('layouts.app')

@section('title', 'Job Orders')
@section('page-title', 'Job Orders')
@section('page-subtitle', 'Approved projects, from handover to delivery')

@include('warehouse._styles')

@php $canCreate = auth()->user()->hasRole([\App\Models\Role::SLUG_ADMIN, \App\Models\Role::SLUG_PROJECT_OWNER]); @endphp

@section('content')
    <div class="asvi-page-header">
        <div>
            <div class="asvi-page-context">Projects &rsaquo; Job Orders</div>
            <h2 class="h1 mb-0">Job Orders</h2>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <form method="GET" class="d-flex gap-2">
                <input type="search" name="q" value="{{ $search }}" class="form-control form-control-sm" placeholder="Client or number" aria-label="Search job orders">
                <select name="status" class="form-select form-select-sm" onchange="this.form.submit()" aria-label="Filter by status">
                    <option value="">All statuses</option>
                    @foreach(['draft' => 'Draft', 'handed_over' => 'Waiting for secretary', 'returned' => 'Returned to owner', 'booked' => 'Booked', 'cancelled' => 'Cancelled'] as $value => $label)
                        <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </form>
            @if($canCreate)
                <a href="{{ route('job-orders.create') }}" class="btn btn-sm btn-asvi-primary"><i class="bi bi-plus-lg me-1"></i>New job order</a>
            @endif
        </div>
    </div>

    <div class="asvi-card">
        @if($jobOrders->isEmpty())
            <div class="p-4 text-center small text-muted">
                {{ $search !== '' || $status !== '' ? 'No job orders match.' : 'No job orders yet.' }}
                @if($canCreate && $search === '' && $status === '') Press New job order once a client approves the proposal. @endif
            </div>
        @else
            <div class="table-responsive">
                <table class="table asvi-table align-middle">
                    <thead><tr><th>Job order</th><th>Client</th><th>Project owner</th><th>Target date</th><th>Materials ready</th><th>Status</th></tr></thead>
                    <tbody>
                        @foreach($jobOrders as $jo)
                            @php $ready = (float) $jo->needed_sum > 0 ? (int) floor(((float) $jo->reserved_sum + (float) $jo->delivered_sum) / (float) $jo->needed_sum * 100) : 0; @endphp
                            <tr>
                                <td class="text-nowrap"><a href="{{ route('job-orders.show', $jo) }}" class="font-monospace fw-semibold">{{ $jo->job_order_no }}</a><div class="small text-muted font-monospace">{{ $jo->project_no }}</div></td>
                                <td>{{ $jo->client_name }}<div class="small text-muted">{{ $jo->site_address }}</div></td>
                                <td>{{ $jo->owner->name }}</td>
                                <td class="text-nowrap">{{ $jo->target_date?->format('M j, Y') ?? '—' }}</td>
                                <td class="text-nowrap">{{ $jo->isActive() ? $ready.'%' : '—' }}</td>
                                <td>@include('job-orders._status')</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="p-2">{{ $jobOrders->links() }}</div>
        @endif
    </div>
@endsection
