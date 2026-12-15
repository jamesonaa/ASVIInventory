@extends('layouts.guest')

@section('title', 'Sign In')

@section('content')
    @php
        // Presentation only: show Pollo's "oops" pose when the sign-in was rejected for wrong credentials.
        $polloOops = $errors->first('email') === 'These credentials do not match our records.';
    @endphp

    <div class="login-stage {{ $polloOops ? 'is-oops' : '' }}">
        {{-- Pollo, the ASVI mascot, peeking over the card's top-left edge --}}
        <div class="login-mascot">
            <button type="button"
                    class="login-pollo"
                    aria-label="Pollo, your inventory buddy"
                    aria-describedby="polloBubble">
                {{-- All poses share one canvas size, so swapping looks like Pollo just changes pose.
                     Which one shows is decided by CSS (hover, and the .is-oops class on .login-stage). --}}
                <img src="{{ asset('images/pollo/pollo.webp') }}"
                     class="login-pollo-img login-pollo-img--idle"
                     alt=""
                     width="360"
                     height="383"
                     decoding="async">
                <img src="{{ asset('images/pollo/pollo-login2.webp') }}"
                     class="login-pollo-img login-pollo-img--wave"
                     alt=""
                     width="360"
                     height="383"
                     decoding="async">
                <img src="{{ asset('images/pollo/pollo-oops.webp') }}"
                     class="login-pollo-img login-pollo-img--oops"
                     alt=""
                     width="360"
                     height="383"
                     decoding="async">
            </button>

            <div class="login-bubble" id="polloBubble" role="tooltip">
                <span class="login-bubble-msg login-bubble-msg--hi">
                    <span class="login-bubble-hi"><strong>HI!</strong> <span class="login-name">POLLO</span> here, your inventory buddy!!</span>
                </span>
                <span class="login-bubble-msg login-bubble-msg--oops">
                    <strong class="login-bubble-title">OOPS!</strong>
                    Wrong password, try mo ulit!
                </span>
            </div>
        </div>

        {{-- Screen-reader announcement for sign-in errors shown without a page reload --}}
        <div id="loginStatus" class="visually-hidden" aria-live="assertive"></div>

        {{-- Decorative warehouse pallets peeking out from behind the card's lower corners (hidden on phones) --}}
        <img src="{{ asset('images/login/pallet-panels.webp') }}" class="login-pallet login-pallet--left" alt="" aria-hidden="true" width="480" height="456" decoding="async">
        <img src="{{ asset('images/login/pallet-boxes.webp') }}" class="login-pallet login-pallet--right" alt="" aria-hidden="true" width="480" height="452" decoding="async">

        <div class="login-card">
            <div class="login-brand">
                <img src="{{ asset('images/brand/asvi-logo.webp') }}"
                     alt="Apollo Solar Ventures Inc."
                     width="52"
                     height="52"
                     class="login-brand-logo">
                <div class="login-brand-company">Apollo Solar Ventures Inc.</div>
                <h1 class="login-brand-title">ASVI Inventory</h1>
            </div>

            <form method="POST" action="{{ route('login.attempt') }}" novalidate data-login-form>
                @csrf

                <div class="login-field mb-3">
                    <label for="email" class="visually-hidden">Email Address</label>
                    <i class="bi bi-envelope login-field-icon" aria-hidden="true"></i>
                    <input type="email"
                           id="email"
                           name="email"
                           value="{{ old('email') }}"
                           class="form-control @error('email') is-invalid @enderror"
                           placeholder="Email Address"
                           autocomplete="email"
                           autofocus
                           required>
                    @error('email')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="login-field login-field--password mb-3">
                    <label for="password" class="visually-hidden">Password</label>
                    <i class="bi bi-lock login-field-icon" aria-hidden="true"></i>
                    <input type="password"
                           id="password"
                           name="password"
                           class="form-control @error('password') is-invalid @enderror"
                           placeholder="Password"
                           autocomplete="current-password"
                           required>
                    <button class="login-field-toggle"
                            type="button"
                            id="togglePasswordBtn"
                            aria-label="Show or hide password">
                        <i class="bi bi-eye" id="togglePasswordIcon"></i>
                    </button>
                    @error('password')
                        <div class="invalid-feedback">{{ $message }}</div>
                    @enderror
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
                    <span class="small login-muted">Internal access only</span>
                </div>

                <button type="submit" class="btn btn-asvi-primary login-submit w-100">
                    <span class="spinner-border spinner-border-sm me-2 login-submit-spinner" aria-hidden="true"></span>
                    <i class="bi bi-box-arrow-in-right me-2 login-submit-icon"></i>Sign In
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
<script>
/*
 * Sign in without reloading the page on errors.
 * Posts the same form to the same route; asking for JSON makes Laravel return
 * validation errors as JSON (422) instead of redirecting back. No server changes.
 * Anything unexpected falls back to a normal form submit.
 */
document.addEventListener('DOMContentLoaded', () => {
    const form = document.querySelector('[data-login-form]');
    const stage = document.querySelector('.login-stage');
    const status = document.getElementById('loginStatus');

    if (!form || !stage || !window.fetch || !window.FormData) {
        return;
    }

    const submitBtn = form.querySelector('[type="submit"]');
    const inputs = {
        email: form.querySelector('[name="email"]'),
        password: form.querySelector('[name="password"]'),
    };
    const CREDENTIALS_FAILED = 'These credentials do not match our records.';
    let busy = false;

    const setBusy = (on) => {
        busy = on;
        submitBtn.disabled = on;
        submitBtn.classList.toggle('is-loading', on);
        submitBtn.setAttribute('aria-busy', on ? 'true' : 'false');
    };

    const clearErrors = () => {
        Object.values(inputs).forEach((input) => {
            input.classList.remove('is-invalid');
            input.removeAttribute('aria-invalid');
            input.closest('.login-field')?.querySelectorAll('.invalid-feedback').forEach((el) => el.remove());
        });
    };

    const markInvalid = (input, message) => {
        input.classList.add('is-invalid');
        input.setAttribute('aria-invalid', 'true');

        if (message) {
            const feedback = document.createElement('div');
            feedback.className = 'invalid-feedback';
            feedback.textContent = message;
            input.closest('.login-field').appendChild(feedback);
        }
    };

    const setPolloOops = (on) => {
        stage.classList.remove('is-oops');
        if (on) {
            void stage.offsetWidth; // restart the bubble pop on repeat attempts
            stage.classList.add('is-oops');
        }
    };

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (busy) {
            return;
        }

        stage.classList.add('is-touched'); // no more welcome intro after the first attempt
        setBusy(true);

        let response;
        try {
            response = await fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
            });
        } catch (error) {
            form.submit();
            return;
        }

        if (response.status === 422) {
            const data = await response.json().catch(() => ({}));
            const errors = data.errors || {};
            const emailMessage = (errors.email || [])[0];

            clearErrors();
            status.textContent = '';

            if (emailMessage === CREDENTIALS_FAILED) {
                // Pollo delivers this one; fields just turn red.
                setPolloOops(true);
                markInvalid(inputs.email);
                markInvalid(inputs.password);
                inputs.password.value = '';
                inputs.password.focus();
                status.textContent = 'Oops! Wrong password, try mo ulit!';
            } else {
                setPolloOops(false);
                Object.entries(inputs).forEach(([name, input]) => {
                    if (errors[name]) {
                        markInvalid(input, errors[name][0]);
                    }
                });
                (form.querySelector('.is-invalid') || inputs.email).focus();
                status.textContent = Object.values(errors).map((messages) => messages[0]).join(' ');
            }

            setBusy(false);
            return;
        }

        if (response.ok) {
            // Signed in: the server redirected (to the intended page); go there.
            window.location.assign(response.url);
            return;
        }

        form.submit(); // e.g. expired session (419): let the normal flow handle it
    });

    // Once the user starts fixing it, Pollo calms down and the red borders clear.
    Object.values(inputs).forEach((input) => {
        input.addEventListener('input', () => {
            if (stage.classList.contains('is-oops')) {
                setPolloOops(false);
                clearErrors();
                status.textContent = '';
            }
        });
    });
});
</script>
@endpush
