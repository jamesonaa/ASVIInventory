{{-- Desktop Sidebar --}}
<aside class="asvi-sidebar d-none d-lg-flex">
    <a href="{{ route('portal.index') }}" class="asvi-sidebar-brand">
        <img src="{{ asset('images/brand/asvi-logo-pollo.png') }}" alt="Apollo Solar Ventures Inc." class="asvi-brand-logo asvi-brand-logo--pollo" width="50" height="36">
        <div>
            <div class="asvi-brand-title">ASVI Inventory</div>
            <div class="asvi-brand-subtitle">Apollo Solar Ventures Inc.</div>
        </div>
    </a>
    @include('layouts.partials.notifications-bell', ['feed' => $asviFeed ?? null, 'placement' => 'sidebar'])

    <div class="asvi-sidebar-panel">
        <nav class="asvi-sidebar-nav" aria-label="Main navigation">
            @include('layouts.partials.nav-links')
        </nav>

        <div class="asvi-sidebar-footer">
            @include('layouts.partials.user-menu', ['placement' => 'sidebar'])
        </div>
    </div>
</aside>

{{-- Mobile Offcanvas Sidebar --}}
<div class="offcanvas offcanvas-start asvi-offcanvas-sidebar d-lg-none"
     tabindex="-1"
     id="asviMobileSidebar"
     aria-labelledby="asviMobileSidebarLabel">
    <div class="offcanvas-header border-bottom border-light border-opacity-10">
        <a href="{{ route('portal.index') }}" class="d-flex align-items-center gap-2 text-decoration-none text-white" id="asviMobileSidebarLabel">
            <img src="{{ asset('images/brand/asvi-logo-pollo.png') }}" alt="Apollo Solar Ventures Inc." class="asvi-brand-logo asvi-brand-logo--pollo" width="50" height="36">
            <div>
                <div class="asvi-brand-title">ASVI Inventory</div>
                <div class="asvi-brand-subtitle">Apollo Solar Ventures Inc.</div>
            </div>
        </a>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close navigation"></button>
    </div>
    <div class="offcanvas-body px-0 py-2 d-flex flex-column">
        <nav class="flex-grow-1" aria-label="Mobile navigation">
            @include('layouts.partials.nav-links')
        </nav>
        <div class="asvi-sidebar-footer">
            <div class="fw-semibold text-white-50">Main Store Operations</div>
            <div>Internal use only</div>
        </div>
    </div>
</div>
