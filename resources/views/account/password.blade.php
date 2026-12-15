@extends('layouts.app')

@section('title', 'Change Password')
@section('page-title', 'Change Password')
@section('page-subtitle', 'Update your ASVI Inventory account password')

@section('content')
    <div class="pw-page">
        <div class="pw-card">
            {{-- Pollo keeps the secret, leaning on the top of the card --}}
            <div class="pw-pollo" aria-hidden="true">
                <div class="pw-bubble">Shhh&hellip; your secret<br>is safe with me! <span class="pw-bubble-spark">&#10022;</span></div>
                <img src="{{ asset('images/pollo/pollo-shh.webp') }}" alt="" width="320" height="419" decoding="async">
            </div>

            <div class="pw-head">
                <span class="pw-head-icon" aria-hidden="true"><i class="bi bi-shield-lock"></i></span>
                <div>
                    <h2 class="pw-title">Account Security</h2>
                    <div class="pw-sub">
                        Signed in as {{ auth()->user()->name }} ({{ auth()->user()->role->name ?? 'User' }})
                    </div>
                </div>
            </div>

            <form method="POST" action="{{ route('account.password.update') }}" novalidate class="pw-body">
                @csrf
                @method('PUT')

                <div class="mb-3">
                    <label for="current_password" class="form-label small fw-semibold">Current Password</label>
                    <div class="pw-field">
                        <i class="bi bi-lock pw-field-icon" aria-hidden="true"></i>
                        <input type="password"
                               id="current_password"
                               name="current_password"
                               class="form-control @error('current_password') is-invalid @enderror"
                               autocomplete="current-password"
                               required>
                        <button type="button" class="pw-toggle" data-pw-toggle="current_password" aria-label="Show password" aria-pressed="false">
                            <i class="bi bi-eye-slash" aria-hidden="true"></i>
                        </button>
                    </div>
                    @error('current_password')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="mb-3">
                    <label for="password" class="form-label small fw-semibold">New Password</label>
                    <div class="pw-field">
                        <i class="bi bi-lock pw-field-icon" aria-hidden="true"></i>
                        <input type="password"
                               id="password"
                               name="password"
                               class="form-control @error('password') is-invalid @enderror"
                               autocomplete="new-password"
                               aria-describedby="pwStrengthText"
                               required>
                        <button type="button" class="pw-toggle" data-pw-toggle="password" aria-label="Show password" aria-pressed="false">
                            <i class="bi bi-eye-slash" aria-hidden="true"></i>
                        </button>
                    </div>
                    <div class="pw-meter" data-pw-meter data-level="0" aria-hidden="true">
                        <span></span><span></span><span></span>
                    </div>
                    <div class="form-text pw-hint" id="pwStrengthText">
                        Minimum 8 characters. Numbers and symbols make it stronger.
                        <span class="pw-strength-label" data-pw-label aria-live="polite"></span>
                    </div>
                    @error('password')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="mb-4">
                    <label for="password_confirmation" class="form-label small fw-semibold">Confirm New Password</label>
                    <div class="pw-field">
                        <i class="bi bi-lock pw-field-icon" aria-hidden="true"></i>
                        <input type="password"
                               id="password_confirmation"
                               name="password_confirmation"
                               class="form-control"
                               autocomplete="new-password"
                               required>
                        <button type="button" class="pw-toggle" data-pw-toggle="password_confirmation" aria-label="Show password" aria-pressed="false">
                            <i class="bi bi-eye-slash" aria-hidden="true"></i>
                        </button>
                    </div>
                    <div class="form-text pw-match" data-pw-match aria-live="polite"></div>
                </div>

                <div class="pw-actions">
                    <a href="{{ route('portal.index') }}" class="btn btn-outline-secondary">
                        <i class="bi bi-arrow-left me-1"></i>Back to Portal
                    </a>
                    <button type="submit" class="btn btn-asvi-primary px-4">
                        <i class="bi bi-check2-circle me-2"></i>Update Password
                    </button>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('scripts')
<script>
    (function () {
        // Show / hide each password field
        document.querySelectorAll('[data-pw-toggle]').forEach(function (btn) {
            var input = document.getElementById(btn.getAttribute('data-pw-toggle'));
            var icon = btn.querySelector('i');
            if (!input) return;
            btn.addEventListener('click', function () {
                var show = input.type === 'password';
                input.type = show ? 'text' : 'password';
                icon.className = show ? 'bi bi-eye' : 'bi bi-eye-slash';
                btn.setAttribute('aria-pressed', show ? 'true' : 'false');
                btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
            });
        });

        // Strength hint. Only a guide: the server rule is still just "minimum 8 characters".
        var pw = document.getElementById('password');
        var confirm = document.getElementById('password_confirmation');
        var meter = document.querySelector('[data-pw-meter]');
        var label = document.querySelector('[data-pw-label]');
        var match = document.querySelector('[data-pw-match]');
        var names = ['', 'Weak', 'Okay', 'Strong'];

        function strength(v) {
            if (!v) return 0;
            if (v.length < 8) return 1;
            var kinds = [/[a-z]/, /[A-Z]/, /[0-9]/, /[^A-Za-z0-9]/].filter(function (re) { return re.test(v); }).length;
            if (v.length >= 12 && kinds >= 3) return 3;
            return kinds >= 2 ? 2 : 1;
        }

        function update() {
            var level = strength(pw.value);
            meter.setAttribute('data-level', level);
            label.textContent = level ? '(' + names[level] + ')' : '';

            if (!confirm.value) {
                match.textContent = '';
                match.className = 'form-text pw-match';
            } else if (confirm.value === pw.value) {
                match.textContent = 'Passwords match.';
                match.className = 'form-text pw-match is-ok';
            } else {
                match.textContent = 'Passwords don’t match yet.';
                match.className = 'form-text pw-match is-off';
            }
        }

        if (pw && confirm && meter) {
            pw.addEventListener('input', update);
            confirm.addEventListener('input', update);
        }
    })();
</script>
@endpush
