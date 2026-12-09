<header class="asvi-topbar">
    <div class="d-flex align-items-center gap-3 min-w-0">
        <button class="asvi-icon-btn d-lg-none"
                type="button"
                data-bs-toggle="offcanvas"
                data-bs-target="#asviMobileSidebar"
                aria-controls="asviMobileSidebar"
                aria-label="Open navigation menu">
            <i class="bi bi-list"></i>
        </button>

        <div class="text-truncate">
            <div class="asvi-topbar-subtitle text-truncate">@yield('page-subtitle', 'Apollo Solar Ventures Inc.')</div>
            <h1 class="asvi-topbar-title mb-0 text-truncate">@yield('page-title', 'Staff Portal')</h1>
        </div>
    </div>

    <div class="d-flex align-items-center gap-2 flex-shrink-0">
        @auth
            @php
                $topbarUser = auth()->user();
                $topbarInitial = mb_substr(trim($topbarUser->name), 0, 1) ?: 'U';
            @endphp
            <div class="dropdown">
                <button class="asvi-user-btn dropdown-toggle"
                        type="button"
                        data-bs-toggle="dropdown"
                        aria-expanded="false"
                        aria-label="Account menu for {{ $topbarUser->name }}">
                    <span class="asvi-avatar" aria-hidden="true">{{ $topbarInitial }}</span>
                    <span class="d-none d-sm-inline text-truncate" style="max-width: 160px;">
                        {{ $topbarUser->name }}
                    </span>
                    <span class="badge asvi-role-badge d-none d-md-inline-block">
                        {{ $topbarUser->role->name ?? 'User' }}
                    </span>
                </button>
                <ul class="dropdown-menu dropdown-menu-end" style="min-width: 240px;">
                    <li class="d-flex align-items-center gap-2 px-3 py-2 mb-1 border-bottom">
                        <span class="asvi-avatar asvi-avatar-lg" aria-hidden="true">{{ $topbarInitial }}</span>
                        <div class="min-w-0">
                            <div class="fw-semibold small text-truncate">{{ $topbarUser->name }}</div>
                            <div class="text-muted text-truncate" style="font-size: 11px;">{{ $topbarUser->email }}</div>
                            <span class="badge asvi-role-badge d-md-none mt-1">{{ $topbarUser->role->name ?? 'User' }}</span>
                        </div>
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
