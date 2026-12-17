<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @if(session('stock_changed'))<meta name="asvi-stock-changed" content="1">@endif
    <title>@yield('title', 'ASVI Inventory') — Apollo Solar Ventures Inc.</title>
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('images/brand/favicon-32.png') }}">
    <link rel="icon" type="image/png" sizes="192x192" href="{{ asset('images/brand/favicon-192.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('images/brand/apple-touch-icon.png') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @stack('styles')
</head>
<body>
    @php
        // Notification bell (Admin, Warehouse Staff): worked out once here, shown in the sidebar and the phone top bar.
        $asviFeed = \App\Services\NotificationFeed::canSee(auth()->user()) ? app(\App\Services\NotificationFeed::class)->for(auth()->user()) : null;
    @endphp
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

    @include('layouts.partials.page-loader')
    @include('layouts.partials.logout-confirm')
    @include('layouts.partials.unsaved-guard')

    {{-- Warehouse Staff: chat notepad, opened from the sidebar or the phone top bar --}}
    @if(auth()->user()?->hasRole(\App\Models\Role::SLUG_WAREHOUSE))
        <x-warehouse-chat variant="popup" />
    @endif

    <script src="{{ asset('js/asvi-live-refresh.js') }}" defer></script>
    <script src="{{ asset('js/asvi-unsaved-guard.js') }}" defer></script>
    @stack('scripts')
</body>
</html>
