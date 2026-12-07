@extends('layouts.app')

@section('title', $module['title'] . ' — Coming Soon')
@section('page-title', $module['title'])
@section('page-subtitle', 'Apollo Solar Ventures Inc. — Module Status')

@section('content')
    <div class="row justify-content-center">
        <div class="col-12 col-md-9 col-lg-7">
            <div class="asvi-card p-4 p-md-5 text-center">
                <div class="asvi-module-icon mx-auto mb-3" style="width: 56px; height: 56px; font-size: 1.5rem;">
                    <i class="bi {{ $module['icon'] }}"></i>
                </div>

                <span class="badge asvi-role-badge px-3 py-1 mb-3">
                    Coming Soon &bull; {{ $module['phase'] }}
                </span>

                <h2 class="h4 fw-bold mb-2">{{ $module['title'] }}</h2>
                <p class="text-muted mb-4">
                    {{ $module['description'] }}
                </p>

                <div class="alert alert-light border text-start small mb-4" role="note">
                    <i class="bi bi-info-circle me-2 text-primary"></i>
                    This module is not implemented yet. No placeholder actions or simulated data are shown here.
                </div>

                <a href="{{ route('portal.index') }}" class="btn btn-asvi-primary px-4">
                    <i class="bi bi-arrow-left me-2"></i>Back to Staff Portal
                </a>
            </div>
        </div>
    </div>
@endsection
