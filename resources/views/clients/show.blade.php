@extends('layouts.app')

@section('title', $client->name)
@section('page-title', 'Client')
@section('page-subtitle', $client->name)

@include('warehouse._styles')

@php $fields = [['name', 'Client name', 150], ['contact_person', 'Contact person', 120], ['contact_mobile', 'Mobile no.', 40], ['email', 'Email', 150], ['address', 'Client address', 255], ['site_address', 'Site address', 255], ['notes', 'Notes', 255]]; @endphp

@section('content')
    <div class="asvi-page-header"><div>
        <div class="asvi-page-context"><a href="{{ route('clients.index') }}">Clients</a> &rsaquo; {{ $client->name }}</div><h2 class="h1 mb-0">{{ $client->name }}</h2>
        <div class="small text-muted">Project owner: {{ $client->owner->name ?? '—' }}</div>
    </div></div>
    <div class="asvi-card p-3 mb-3">
        @if($canEdit)
            <form method="POST" action="{{ route('clients.update', $client) }}" class="row g-2">@csrf @method('PUT')
                @foreach($fields as [$name, $label, $max])
                    <div class="col-12 col-md-4"><label class="form-label small fw-semibold mb-1" for="{{ $name }}">{{ $label }}</label><input type="{{ $name === 'email' ? 'email' : 'text' }}" id="{{ $name }}" name="{{ $name }}" maxlength="{{ $max }}" @required($name === 'name') value="{{ old($name, $client->{$name}) }}" class="form-control form-control-sm @error($name) is-invalid @enderror"></div>
                @endforeach
                <div class="col-12 text-end"><button class="btn btn-sm btn-asvi-primary">Save</button></div>
            </form>
        @else
            <dl class="row g-0 mb-0 small">@foreach($fields as [$name, $label])<dt class="col-5 col-md-2 text-muted py-1">{{ $label }}</dt><dd class="col-7 col-md-4 mb-0 py-1">{{ $client->{$name} ?: '—' }}</dd>@endforeach</dl>
        @endif
    </div>
    <div class="asvi-card mb-3"><div class="px-3 py-2 border-bottom fw-bold small">Job orders</div>
        @forelse($jobOrders as $jo)
            <a href="{{ route('job-orders.show', $jo) }}" class="wh-mlist-row d-flex justify-content-between"><span><span class="font-monospace fw-semibold">{{ $jo->job_order_no }}</span> &middot; {{ $jo->project_no }} <span class="small text-muted">{{ $jo->description }}</span></span>@include('job-orders._status')</a>
        @empty<div class="p-3 small text-muted">No job orders you can open.</div>@endforelse
    </div>
    <div class="asvi-card"><div class="px-3 py-2 border-bottom fw-bold small">Deliveries</div>
        @forelse($client->deliveries as $d)
            <div class="wh-mlist-row d-flex justify-content-between"><span class="font-monospace">{{ $d->delivery_no }}</span><span class="small text-muted">{{ $d->whenLabel() }} &middot; {{ $d->statusLabel() }}</span></div>
        @empty<div class="p-3 small text-muted">No deliveries yet.</div>@endforelse
    </div>
@endsection
