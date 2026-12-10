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

    <div class="d-flex align-items-center gap-2 flex-shrink-0">
        @auth
            @php
                // Presentation only: up to two initials from the user's name, e.g. "Juan Dela Cruz" -> "JD".
                $userInitials = collect(preg_split('/\s+/', trim(auth()->user()->name)))
                    ->filter()
                    ->take(2)
                    ->map(fn ($word) => mb_strtoupper(mb_substr($word, 0, 1)))
                    ->implode('');
            @endphp
            <div class="dropdown">
                <button class="asvi-user-btn dropdown-toggle"
                        type="button"
                        data-bs-toggle="dropdown"
                        aria-expanded="false"
                        aria-label="Account menu for {{ auth()->user()->name }}">
                    <span class="asvi-user-avatar" aria-hidden="true">{{ $userInitials ?: '?' }}</span>
                    <span class="asvi-user-name text-truncate d-none d-sm-inline">
                        {{ auth()->user()->name }}
                    </span>
                    <span class="badge asvi-role-badge d-none d-md-inline-block">
                        {{ auth()->user()->role->name ?? 'User' }}
                    </span>
                </button>
                <ul class="dropdown-menu dropdown-menu-end">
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
    </div>
</header>
