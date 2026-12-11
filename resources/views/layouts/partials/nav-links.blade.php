@if(auth()->user()?->hasRole(\App\Models\Role::SLUG_WAREHOUSE))
<div class="asvi-nav-section">Warehouse</div>

<a href="{{ route('warehouse.dashboard') }}"
   class="asvi-nav-link {{ request()->routeIs('warehouse.dashboard') ? 'active' : '' }}">
    <i class="bi bi-speedometer2"></i>
    <span>Dashboard</span>
</a>

<a href="{{ route('warehouse.receive.index') }}"
   class="asvi-nav-link {{ request()->routeIs('warehouse.receive.*') ? 'active' : '' }}">
    <i class="bi bi-box-arrow-in-down"></i>
    <span>Receive</span>
</a>

<a href="{{ route('warehouse.deliver.index') }}"
   class="asvi-nav-link {{ request()->routeIs('warehouse.deliver.*') ? 'active' : '' }}">
    <i class="bi bi-truck"></i>
    <span>Deliver</span>
</a>

<a href="{{ route('warehouse.schedules.index') }}"
   class="asvi-nav-link {{ request()->routeIs('warehouse.schedules.*') ? 'active' : '' }}">
    <i class="bi bi-calendar-week"></i>
    <span>Schedules</span>
</a>

<a href="{{ route('purchase-orders.index') }}"
   class="asvi-nav-link {{ request()->routeIs('purchase-orders.*') ? 'active' : '' }}">
    <i class="bi bi-receipt"></i>
    <span>Purchase Orders</span>
</a>

<a href="{{ route('items.index') }}"
   class="asvi-nav-link {{ request()->routeIs('items.*') ? 'active' : '' }}">
    <i class="bi bi-box-seam"></i>
    <span>Current Inventory</span>
</a>

<a href="{{ route('project-materials.index') }}"
   class="asvi-nav-link {{ request()->routeIs('project-materials.*') ? 'active' : '' }}">
    <i class="bi bi-buildings"></i>
    <span>Project Materials</span>
</a>

<a href="{{ route('qr.scan') }}"
   class="asvi-nav-link {{ request()->routeIs('qr.*') ? 'active' : '' }}">
    <i class="bi bi-qr-code-scan"></i>
    <span>Scan QR</span>
</a>
@else
<a href="{{ route('portal.index') }}"
   class="asvi-nav-link mt-1 {{ request()->routeIs('portal.index') ? 'active' : '' }}">
    <i class="bi bi-grid-1x2"></i>
    <span>Home</span>
</a>

@php
    $portalModules = \App\Http\Controllers\PortalController::modulesForUser(auth()->user());

    // Dashboard is listed with the modules, as on the Home page.
    $navModules = collect($portalModules)->keyBy('key')->put('dashboard', [
        'key' => 'dashboard',
        'title' => 'Dashboard',
        'icon' => 'bi-speedometer2',
        'url' => route('dashboard'),
        'allowed' => true,
    ]);

    // Visual grouping only - keep in step with the groups in portal/index.blade.php.
    $navGroups = [
        'Stock in & out' => ['purchase-orders', 'warehouse'],
        (config('inventory.modules.physical_count') ? 'Planning & counts' : 'Inventory') => ['item-catalog', 'project-materials', 'material-request', 'physical-count'],
        'Reports & admin' => ['dashboard', 'transaction-history', 'admin-settings'],
    ];

    // Any module not listed above (e.g. added later) still shows, in its own group.
    $navUngrouped = $navModules->keys()->diff(collect($navGroups)->flatten());
    if ($navUngrouped->isNotEmpty()) {
        $navGroups['More'] = $navUngrouped->all();
    }
@endphp

@foreach($navGroups as $navGroupTitle => $navKeys)
    @php $navGroupModules = collect($navKeys)->map(fn ($key) => $navModules->get($key))->filter(); @endphp
    @continue($navGroupModules->isEmpty())

    <div class="asvi-nav-section">{{ $navGroupTitle }}</div>

    @foreach($navGroupModules as $navModule)
        @php
            $isActive = request()->is('coming-soon/' . $navModule['key'])
                || ($navModule['key'] === 'dashboard' && request()->routeIs('dashboard'))
                || ($navModule['key'] === 'item-catalog' && request()->routeIs('items.*', 'categories.*', 'suppliers.*'))
                || ($navModule['key'] === 'warehouse' && request()->routeIs('warehouse.*'))
                || ($navModule['key'] === 'purchase-orders' && request()->routeIs('purchase-orders.*'))
                || ($navModule['key'] === 'project-materials' && request()->routeIs('project-materials.*'))
                || ($navModule['key'] === 'material-request' && request()->routeIs('material-requests.*'))
                || ($navModule['key'] === 'physical-count' && request()->routeIs('physical-count.*'))
                || ($navModule['key'] === 'transaction-history' && request()->routeIs('transaction-history.*'))
                || ($navModule['key'] === 'admin-settings' && request()->routeIs('admin.*'));
        @endphp
        <a href="{{ $navModule['url'] }}"
           class="asvi-nav-link {{ $isActive ? 'active' : '' }} {{ ! $navModule['allowed'] ? 'is-restricted' : '' }}">
            <i class="bi {{ $navModule['icon'] }}"></i>
            <span class="flex-grow-1 text-truncate">{{ $navModule['title'] }}</span>
            @unless($navModule['allowed'])
                <i class="bi bi-lock-fill ms-1 small opacity-75" title="Restricted for your role" style="font-size: 0.78rem;"></i>
            @endunless
        </a>
    @endforeach
@endforeach

@endif

<div class="asvi-nav-section">Account</div>

<a href="{{ route('account.password.edit') }}"
   class="asvi-nav-link {{ request()->routeIs('account.password.*') ? 'active' : '' }}">
    <i class="bi bi-key"></i>
    <span>Change Password</span>
</a>
