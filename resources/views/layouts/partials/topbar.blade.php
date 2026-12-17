<header class="asvi-topbar">
    <div class="d-flex align-items-center gap-2 min-w-0">
        <button class="btn btn-outline-secondary btn-sm d-lg-none"
                type="button"
                data-bs-toggle="offcanvas"
                data-bs-target="#asviMobileSidebar"
                aria-controls="asviMobileSidebar"
                aria-label="Open navigation menu">
            <i class="bi bi-list"></i>
        </button>

        <div class="text-truncate">
            <div class="small text-muted text-truncate" style="font-size: 11px; line-height: 1.1;">@yield('page-subtitle', 'Apollo Solar Ventures Inc.')</div>
            <h1 class="mb-0 fw-bold text-truncate" style="font-size: 1rem;">@yield('page-title', 'Home')</h1>
        </div>
    </div>

    <div class="d-flex align-items-center gap-2 flex-shrink-0 ms-auto me-2">
        @include('layouts.partials.notifications-bell', ['feed' => $asviFeed ?? null, 'placement' => 'topbar'])
    </div>

    {{-- Phones/tablets only: on desktop the account menu sits at the bottom of the sidebar. --}}
    <div class="d-flex align-items-center gap-2 flex-shrink-0 d-lg-none">
        @if(auth()->user()?->hasRole(\App\Models\Role::SLUG_WAREHOUSE))
            <button type="button" class="wchat-top-btn" data-wchat-open aria-label="Chat">
                <span class="wchat-top-face" aria-hidden="true"><img class="wchat-top-pollo" src="{{ asset('images/chat/pollo-chat.webp') }}" alt="" width="38" height="38" aria-hidden="true"></span>
                <span class="wchat-badge" data-wchat-badge hidden></span>
            </button>
        @endif
        @include('layouts.partials.user-menu', ['placement' => 'topbar'])
    </div>
</header>
