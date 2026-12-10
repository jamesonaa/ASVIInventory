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

<a href="{{ route('qr.scan') }}"
   class="asvi-nav-link {{ request()->routeIs('qr.*') ? 'active' : '' }}">
    <i class="bi bi-qr-code-scan"></i>
    <span>Scan QR</span>
</a>
@else
<div class="asvi-nav-section">Workspace</div>

<a href="{{ route('portal.index') }}"
   class="asvi-nav-link {{ request()->routeIs('portal.index') ? 'active' : '' }}">
    <i class="bi bi-grid-1x2"></i>
    <span>Staff Portal</span>
</a>

<a href="{{ route('dashboard') }}"
   class="asvi-nav-link {{ request()->routeIs('dashboard') ? 'active' : '' }}">
    <i class="bi bi-speedometer2"></i>
    <span>Dashboard</span>
</a>

@php
    $portalModules = \App\Http\Controllers\PortalController::modulesForUser(auth()->user());
@endphp

<div class="asvi-nav-section">Inventory Modules</div>

@foreach($portalModules as $navModule)
    @php
        $isActive = request()->is('coming-soon/' . $navModule['key'])
            || ($navModule['key'] === 'item-catalog' && request()->routeIs('items.*', 'categories.*', 'suppliers.*'))
            || ($navModule['key'] === 'warehouse' && request()->routeIs('warehouse.*'))
            || ($navModule['key'] === 'purchase-orders' && request()->routeIs('purchase-orders.*'))
            || ($navModule['key'] === 'receive-stock' && request()->routeIs('receive-stock.*'))
            || ($navModule['key'] === 'material-request' && request()->routeIs('material-requests.*'))
            || ($navModule['key'] === 'issue-release' && request()->routeIs('issue-release.*'))
            || ($navModule['key'] === 'return-adjustment' && request()->routeIs('return-adjustment.*'))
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

@endif

<div class="asvi-nav-section">Account</div>

<a href="{{ route('account.password.edit') }}"
   class="asvi-nav-link {{ request()->routeIs('account.password.*') ? 'active' : '' }}">
    <i class="bi bi-key"></i>
    <span>Change Password</span>
</a>
