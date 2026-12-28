@if(auth()->user()?->usesWarehouseMenu())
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

<a href="{{ route('job-orders.index') }}"
   class="asvi-nav-link {{ request()->routeIs('job-orders.*') ? 'active' : '' }}">
    <i class="bi bi-briefcase"></i>
    <span>Job Orders</span>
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

<a href="{{ route('calendar.index') }}"
   class="asvi-nav-link {{ request()->routeIs('calendar.*') ? 'active' : '' }}">
    <i class="bi bi-calendar3"></i>
    <span>Calendar</span>
</a>

{{-- Opens the Warehouse Chat notepad (in the layout); the badge shows unread messages --}}
<a href="#" class="asvi-nav-link" role="button" data-wchat-open aria-label="Chat">
    <i class="bi bi-chat-dots"></i>
    <span class="flex-grow-1">Chat</span>
    <span class="wchat-badge" data-wchat-badge hidden></span>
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

<a href="{{ route('bom.index') }}"
   class="asvi-nav-link {{ request()->routeIs('bom.*') ? 'active' : '' }}">
    <i class="bi bi-list-check"></i>
    <span>BOM Check</span>
</a>

<a href="{{ route('qr.scan') }}"
   class="asvi-nav-link {{ request()->routeIs('qr.*') ? 'active' : '' }}">
    <i class="bi bi-qr-code-scan"></i>
    <span>Scan QR</span>
</a>
{{-- Change Password lives in the account menu (sidebar footer on desktop, top bar on phones). --}}
@else
@php
    $navUser = auth()->user();
    $navJobKeys = ['job-orders', 'clients', 'rfqs', 'supplier-contacts'];
    // Job orders waiting for this person: new ones for the secretary, returned ones for their owner.
    $navJobCount = 0;
    if ($navUser?->canUse('job_orders.book')) {
        $navJobCount += \App\Models\JobOrder::query()->where('status', \App\Models\JobOrder::STATUS_HANDED_OVER)->count();
    }
    if ($navUser?->canUse('job_orders.create') && ! $navUser->isAdmin()) {
        $navJobCount += \App\Models\JobOrder::query()->where('owner_id', $navUser->id)->where('status', \App\Models\JobOrder::STATUS_RETURNED)->count();
    }

    $portalModules = \App\Http\Controllers\PortalController::modulesForUser(auth()->user());

    // Dashboard is listed with the modules, as on the Home page.
    // Home is listed with the modules so it can sit in the groups below.
    // Change Password is in the account menu (sidebar footer / phone top bar), not here.
    // The calendar is on the Dashboard; it has its own link only for accounts without one.
    $navModules = collect($portalModules)->keyBy('key')->when($navUser?->hasDashboard(), fn ($m) => $m->forget('calendar'))
        ->put('home', [
            'key' => 'home',
            'title' => 'Home',
            'icon' => 'bi-grid-1x2',
            'url' => route('portal.index'),
            'allowed' => true,
        ])
        ->put('dashboard', [
            'key' => 'dashboard',
            'title' => 'Dashboard',
            'icon' => 'bi-speedometer2',
            'url' => route('dashboard'),
            'allowed' => (bool) $navUser?->hasDashboard(),
        ])
        ->put('stock-overview', [
            'key' => 'stock-overview',
            'title' => 'Stock Overview',
            'icon' => 'bi-bar-chart',
            'url' => route('dashboard.inventory'),
            'allowed' => (bool) $navUser?->hasStockOverview(),
        ]);

    // Visual grouping only - keep in step with the groups in portal/index.blade.php.
    $navGroups = [
        'Overview' => ['home', 'dashboard', 'calendar', 'transaction-history'],
        'Projects' => $navJobKeys,
        'Stock in & out' => ['purchase-orders', 'warehouse'],
        'Inventory' => ['stock-overview', 'item-catalog', 'project-materials', 'bom-check', 'material-request', 'physical-count'],
    ];
    $navSettings = ['admin-settings'];

    // Any module not listed (e.g. added later) still shows, under "More"; Settings stays last.
    $navUngrouped = $navModules->keys()->diff(collect($navGroups)->flatten())->diff($navSettings);
    if ($navUngrouped->isNotEmpty()) {
        $navGroups['More'] = $navUngrouped->all();
    }
    $navGroups['Settings'] = $navSettings;
@endphp

@foreach($navGroups as $navGroupTitle => $navKeys)
    {{-- Everyone sees only the pages they can open. --}}
    @php $navGroupModules = collect($navKeys)->map(fn ($key) => $navModules->get($key))->filter(fn ($m) => $m && $m['allowed']); @endphp
    @continue($navGroupModules->isEmpty())

    <div class="asvi-nav-section">{{ $navGroupTitle }}</div>

    @foreach($navGroupModules as $navModule)
        @php
            $isActive = request()->is('coming-soon/' . $navModule['key'])
                || ($navModule['key'] === 'home' && request()->routeIs('portal.index'))
                || ($navModule['key'] === 'dashboard' && request()->routeIs('dashboard'))
                || ($navModule['key'] === 'stock-overview' && request()->routeIs('dashboard.inventory'))
                || (in_array($navModule['key'], ['calendar', ...$navJobKeys], true) && request()->routeIs($navModule['key'].'.*'))
                || ($navModule['key'] === 'item-catalog' && request()->routeIs('items.*', 'categories.*', 'suppliers.*'))
                || ($navModule['key'] === 'warehouse' && request()->routeIs('warehouse.*'))
                || ($navModule['key'] === 'purchase-orders' && request()->routeIs('purchase-orders.*'))
                || ($navModule['key'] === 'project-materials' && request()->routeIs('project-materials.*'))
                || ($navModule['key'] === 'bom-check' && request()->routeIs('bom.*'))
                || ($navModule['key'] === 'material-request' && request()->routeIs('material-requests.*'))
                || ($navModule['key'] === 'physical-count' && request()->routeIs('physical-count.*'))
                || ($navModule['key'] === 'transaction-history' && request()->routeIs('transaction-history.*'))
                || ($navModule['key'] === 'admin-settings' && request()->routeIs('admin.*'));
        @endphp
        <a href="{{ $navModule['url'] }}"
           class="asvi-nav-link {{ $isActive ? 'active' : '' }}">
            <i class="bi {{ $navModule['icon'] }}"></i>
            <span class="flex-grow-1 text-truncate">{{ $navModule['title'] }}</span>
            @if($navModule['key'] === 'job-orders' && $navJobCount > 0)
                <span class="badge rounded-pill text-bg-warning" title="Waiting for you">{{ $navJobCount }}</span>
            @endif
        </a>
    @endforeach
@endforeach

@endif
