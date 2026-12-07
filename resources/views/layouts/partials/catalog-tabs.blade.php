<ul class="nav nav-pills gap-2 mb-3">
    <li class="nav-item">
        <a href="{{ route('items.index') }}"
           class="nav-link {{ request()->routeIs('items.*') ? 'active' : 'bg-white border text-dark' }}"
           style="{{ request()->routeIs('items.*') ? 'background-color: var(--asvi-navy);' : '' }}">
            <i class="bi bi-box-seam me-1"></i>Items
        </a>
    </li>

    @can('manage-catalog')
        <li class="nav-item">
            <a href="{{ route('categories.index') }}"
               class="nav-link {{ request()->routeIs('categories.*') ? 'active' : 'bg-white border text-dark' }}"
               style="{{ request()->routeIs('categories.*') ? 'background-color: var(--asvi-navy);' : '' }}">
                <i class="bi bi-tags me-1"></i>Categories
            </a>
        </li>

        <li class="nav-item">
            <a href="{{ route('suppliers.index') }}"
               class="nav-link {{ request()->routeIs('suppliers.*') ? 'active' : 'bg-white border text-dark' }}"
               style="{{ request()->routeIs('suppliers.*') ? 'background-color: var(--asvi-navy);' : '' }}">
                <i class="bi bi-truck me-1"></i>Suppliers
            </a>
        </li>
    @endcan
</ul>
