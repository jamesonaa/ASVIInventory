@extends(auth()->check() ? 'layouts.app' : 'layouts.guest')

@section('title', '403 Access Denied')
@section('page-title', 'Access Denied')
@section('page-subtitle', 'Apollo Solar Ventures Inc. — Authorization Check')

@section('content')
    <div class="row justify-content-center">
        <div class="col-12 col-md-9 col-lg-7">
            <div class="asvi-card p-4 p-md-5 text-center" style="border-top: 4px solid var(--asvi-gold);">
                <div class="asvi-module-icon mx-auto mb-3"
                     style="width: 60px; height: 60px; font-size: 1.65rem; background-color: var(--asvi-navy); color: var(--asvi-gold); border-color: var(--asvi-navy);">
                    <i class="bi bi-shield-exclamation"></i>
                </div>

                <span class="badge asvi-role-badge px-3 py-1 mb-3">
                    HTTP 403 &bull; Unauthorized
                </span>

                <h2 class="h4 fw-bold mb-2">You do not have access to this page</h2>
                <p class="text-muted mb-4">
                    {{ $exception->getMessage() ?: 'Your current role does not have permission to open this module or perform this action.' }}
                </p>

                @auth
                    <div class="alert alert-light border small mb-4">
                        Signed in as <strong>{{ auth()->user()->name }}</strong>
                        (Role: <strong>{{ auth()->user()->role->name ?? 'Unassigned' }}</strong>).
                        Contact an Administrator if you need additional access.
                    </div>
                @endauth

                <a href="{{ auth()->check() ? route('portal.index') : route('login') }}" class="btn btn-asvi-primary px-4">
                    <i class="bi bi-arrow-left me-2"></i>{{ auth()->check() ? 'Back to Staff Portal' : 'Go to Sign In' }}
                </a>
            </div>
        </div>
    </div>
@endsection
