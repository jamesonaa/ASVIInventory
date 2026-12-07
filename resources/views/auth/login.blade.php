@extends('layouts.guest')

@section('title', 'Sign In')

@section('content')
    <div class="asvi-card overflow-hidden">
        <div class="p-4 text-center text-white" style="background-color: var(--asvi-navy); border-bottom: 4px solid var(--asvi-gold);">
            <img src="{{ asset('images/asvi-logo.png') }}"
                 alt="Apollo Solar Ventures Inc."
                 width="68"
                 height="68"
                 class="mb-2 rounded-circle bg-white p-1">
            <div class="small text-uppercase fw-semibold" style="color: var(--asvi-gold); letter-spacing: 0.05em;">
                Apollo Solar Ventures Inc.
            </div>
            <h1 class="h4 fw-bold mb-1">ASVI Inventory</h1>
            <p class="small text-white-50 mb-0">Main Store &amp; Site Material Control</p>
        </div>

        <div class="p-4">
            <h2 class="h6 fw-bold mb-1">Staff Sign In</h2>
            <p class="small text-muted mb-3">Sign in with your company credentials to continue.</p>

            <form method="POST" action="{{ route('login.attempt') }}" novalidate>
                @csrf

                <div class="mb-3">
                    <label for="email" class="form-label small fw-semibold">Email Address</label>
                    <input type="email"
                           id="email"
                           name="email"
                           value="{{ old('email') }}"
                           class="form-control @error('email') is-invalid @enderror"
                           autocomplete="email"
                           autofocus
                           required>
                    @error('email')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="mb-3">
                    <label for="password" class="form-label small fw-semibold">Password</label>
                    <div class="input-group">
                        <input type="password"
                               id="password"
                               name="password"
                               class="form-control @error('password') is-invalid @enderror"
                               autocomplete="current-password"
                               required>
                        <button class="btn btn-outline-secondary"
                                type="button"
                                id="togglePasswordBtn"
                                aria-label="Show or hide password">
                            <i class="bi bi-eye" id="togglePasswordIcon"></i>
                        </button>
                        @error('password')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div class="form-check">
                        <input class="form-check-input"
                               type="checkbox"
                               name="remember"
                               id="remember"
                               {{ old('remember') ? 'checked' : '' }}>
                        <label class="form-check-label small" for="remember">
                            Remember me
                        </label>
                    </div>
                    <span class="small text-muted">Internal access only</span>
                </div>

                <button type="submit" class="btn btn-asvi-primary w-100 py-2">
                    <i class="bi bi-box-arrow-in-right me-2"></i>Sign In
                </button>
            </form>
        </div>
    </div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const toggleBtn = document.getElementById('togglePasswordBtn');
    const passwordInput = document.getElementById('password');
    const toggleIcon = document.getElementById('togglePasswordIcon');

    if (toggleBtn && passwordInput && toggleIcon) {
        toggleBtn.addEventListener('click', () => {
            const isHidden = passwordInput.type === 'password';
            passwordInput.type = isHidden ? 'text' : 'password';
            toggleIcon.className = isHidden ? 'bi bi-eye-slash' : 'bi bi-eye';
        });
    }
});
</script>
@endpush
