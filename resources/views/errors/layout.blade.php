{{-- Shared look for the 404 / 419 / 500 / 503 pages. Standalone on purpose:
     no sidebar, session or database, so it still shows when those are the
     reason the page failed. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title') — ASVI Inventory</title>
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('images/brand/favicon-32.png') }}">
    <link rel="icon" type="image/png" sizes="192x192" href="{{ asset('images/brand/favicon-192.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('images/brand/apple-touch-icon.png') }}">
    @vite(['resources/css/app.css'])
</head>
<body class="err-page">
    <main class="err-wrap">
        <section class="err-card" aria-labelledby="errTitle">
            <img class="err-pollo" src="{{ asset('images/pollo/'.$__env->yieldContent('pollo', 'pollo-error.webp')) }}"
                 alt="" width="@yield('pollo-width', '321')" height="560">

            <div class="err-body">
                <span class="err-code">
                    <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
                    HTTP @yield('code') &bull; @yield('label')
                </span>
                <h1 id="errTitle" class="err-title">@yield('heading')</h1>
                <p class="err-text">@yield('message')</p>
                @yield('note')

                <div class="err-actions">
                    @yield('actions')
                </div>
            </div>
        </section>
    </main>

    <footer class="asvi-footer text-center">
        &copy; {{ date('Y') }} Apollo Solar Ventures Inc. &mdash; Internal Main Store System
    </footer>
</body>
</html>
