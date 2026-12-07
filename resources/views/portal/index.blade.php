@extends('layouts.app')

@section('title', 'Staff Portal')
@section('page-title', 'Staff Portal')
@section('page-subtitle', 'Apollo Solar Ventures Inc.')

@section('content')
    {{-- Compact Portal Header --}}
    <section class="asvi-welcome-banner p-3 p-md-4 mb-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">
            <div class="d-flex align-items-center gap-3">
                <img src="{{ asset('images/asvi-logo.png') }}"
                     alt="Apollo Solar Ventures Inc."
                     width="48"
                     height="48"
                     class="flex-shrink-0">
                <div>
                    <div class="small text-muted">
                        Apollo Solar Ventures Inc. &middot; Signed in as <strong>{{ auth()->user()->name }}</strong> ({{ auth()->user()->role->name ?? 'User' }})
                    </div>
                    <h2 class="h5 fw-bold mb-1">ASVI Inventory</h2>
                    <p class="small text-muted mb-0">
                        Main store stock, supplier receipts, site material requests, and dispatches.
                    </p>
                </div>
            </div>

            <a href="{{ route('dashboard') }}" class="btn btn-asvi-primary">
                Open Dashboard
            </a>
        </div>
    </section>

    {{-- Plain Even Module Grid --}}
    <section aria-labelledby="portal-modules-heading">
        <h3 id="portal-modules-heading" class="small text-uppercase fw-semibold text-muted mb-2">Modules</h3>

        <div class="row row-cols-1 row-cols-sm-2 row-cols-xl-4 g-3">
            @foreach($modules as $module)
                <div class="col">
                    <a href="{{ $module['url'] }}"
                       class="asvi-module-card {{ ! $module['allowed'] ? 'is-restricted' : '' }}">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                            <span class="fw-bold">{{ $module['title'] }}</span>
                            @unless($module['allowed'])
                                <span class="badge asvi-badge-restricted">
                                    <i class="bi bi-lock-fill me-1"></i>Restricted
                                </span>
                            @endunless
                        </div>
                        <p class="small text-muted mb-0">{{ $module['description'] }}</p>
                    </a>
                </div>
            @endforeach
        </div>
    </section>
@endsection
