@extends('layouts.app')

@section('title', 'Clients')
@section('page-title', 'Clients')
@section('page-subtitle', 'Client profiles')

@section('content')
    <div class="asvi-page-header">
        <div><div class="asvi-page-context">Projects &rsaquo; Clients</div><h2 class="h1 mb-0">Clients</h2></div>
        <form method="GET" class="d-flex gap-2"><input type="search" name="q" value="{{ $search }}" class="form-control form-control-sm" placeholder="Name or address" aria-label="Search clients"><button class="btn btn-sm btn-outline-secondary">Search</button></form>
    </div>
    <div class="asvi-card">
        @if($clients->isEmpty())
            <div class="p-4 text-center small text-muted">{{ $search !== '' ? 'No clients match.' : 'No clients yet. A profile is made when the secretary books a job order.' }}</div>
        @else
            <div class="table-responsive"><table class="table asvi-table align-middle">
                <thead><tr><th>Client</th><th>Contact</th><th>Site</th><th>Project owner</th><th class="text-end">Job orders</th></tr></thead>
                <tbody>@foreach($clients as $c)
                    <tr><td><a href="{{ route('clients.show', $c) }}" class="fw-semibold">{{ $c->name }}</a></td><td>{{ $c->contact_person ?? '—' }}<div class="small text-muted">{{ $c->contact_mobile }}</div></td><td>{{ $c->site_address ?? $c->address ?? '—' }}</td><td>{{ $c->owner->name ?? '—' }}</td><td class="asvi-num">{{ $c->job_orders_count }}</td></tr>
                @endforeach</tbody>
            </table></div>
            <div class="p-2">{{ $clients->links() }}</div>
        @endif
    </div>
@endsection
