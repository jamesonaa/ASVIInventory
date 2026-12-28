@extends('layouts.app')

@section('title', 'Supplier Contacts')
@section('page-title', 'Supplier Contacts')
@section('page-subtitle', 'Used on RFQs and Purchase Orders')

@section('content')
    <div class="asvi-page-header"><div>
        <div class="asvi-page-context">Projects &rsaquo; Supplier Contacts</div><h2 class="h1 mb-0">Supplier Contacts</h2>
        <div class="small text-muted">Supplier names come from the Google Sheet. To add a supplier, add it there.</div>
    </div></div>
    <div class="asvi-card">
        @forelse($suppliers as $supplier)
            <div class="px-3 py-3 border-bottom"><div class="fw-bold">{{ $supplier->name }}</div>@include('suppliers._contact-form')</div>
        @empty
            <div class="p-4 text-center small text-muted">No suppliers yet.</div>
        @endforelse
    </div>
@endsection
