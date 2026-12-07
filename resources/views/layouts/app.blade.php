<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'ASVI Inventory') — Apollo Solar Ventures Inc.</title>
    <link rel="icon" type="image/png" href="{{ asset('images/asvi-logo.png') }}">
    <link rel="shortcut icon" type="image/png" href="{{ asset('images/asvi-logo.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('styles')
</head>
<body>
    <div class="asvi-shell">
        @include('layouts.partials.sidebar')

        <div class="asvi-main">
            @include('layouts.partials.topbar')

            <main class="asvi-content">
                <div class="container-fluid px-0">
                    @include('layouts.partials.alerts')
                    @yield('content')
                </div>
            </main>

            <footer class="asvi-footer d-flex flex-wrap justify-content-between align-items-center gap-2">
                <span>&copy; {{ date('Y') }} Apollo Solar Ventures Inc. &mdash; Internal Main Store System</span>
                <span>ASVI Inventory</span>
            </footer>
        </div>
    </div>

    @stack('scripts')
</body>
</html>
