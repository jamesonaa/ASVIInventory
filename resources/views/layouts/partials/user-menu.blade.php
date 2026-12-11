{{--
    Account menu (initials, name, role) with Change Password and Sign Out.
    Used in the sidebar footer on desktop ($placement = 'sidebar', opens upward)
    and in the top bar on phones ($placement = 'topbar').
--}}
@auth
    @php
        $placement = $placement ?? 'topbar';
        // Presentation only: up to two initials from the user's name, e.g. "Juan Dela Cruz" -> "JD".
        $userInitials = collect(preg_split('/\s+/', trim(auth()->user()->name)))
            ->filter()
            ->take(2)
            ->map(fn ($word) => mb_strtoupper(mb_substr($word, 0, 1)))
            ->implode('');
    @endphp
    <div class="{{ $placement === 'sidebar' ? 'dropup asvi-sidebar-user' : 'dropdown' }}">
        <button class="{{ $placement === 'sidebar' ? 'asvi-sidebar-user-btn' : 'asvi-user-btn dropdown-toggle' }}"
                type="button"
                data-bs-toggle="dropdown"
                aria-expanded="false"
                aria-label="Account menu for {{ auth()->user()->name }}">
            <span class="asvi-user-avatar" aria-hidden="true">{{ $userInitials ?: '?' }}</span>
            @if($placement === 'sidebar')
                <span class="asvi-sidebar-user-text">
                    <span class="asvi-sidebar-user-name">{{ auth()->user()->name }}</span>
                    <span class="asvi-sidebar-user-role">{{ auth()->user()->role->name ?? 'User' }}</span>
                </span>
                <i class="bi bi-caret-up-fill asvi-sidebar-user-caret" aria-hidden="true"></i>
            @else
                <span class="asvi-user-name text-truncate d-none d-sm-inline">
                    {{ auth()->user()->name }}
                </span>
                <span class="badge asvi-role-badge d-none d-md-inline-block">
                    {{ auth()->user()->role->name ?? 'User' }}
                </span>
            @endif
        </button>
        <ul class="dropdown-menu {{ $placement === 'sidebar' ? 'w-100' : 'dropdown-menu-end' }}">
            <li class="px-3 py-2 border-bottom">
                <div class="fw-semibold small">{{ auth()->user()->name }}</div>
                <div class="text-muted" style="font-size: 11px;">{{ auth()->user()->email }}</div>
            </li>
            <li>
                <a class="dropdown-item small py-2" href="{{ route('account.password.edit') }}">
                    <i class="bi bi-key me-2"></i>Change Password
                </a>
            </li>
            <li><hr class="dropdown-divider my-1"></li>
            <li>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button type="submit" class="dropdown-item small py-2 text-danger">
                        <i class="bi bi-box-arrow-right me-2"></i>Sign Out
                    </button>
                </form>
            </li>
        </ul>
    </div>
@endauth
