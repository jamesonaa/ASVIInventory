{{--
    Notification bell (Admin and Warehouse Staff); $feed comes from the layout, $placement is topbar (phones) or sidebar (desktop): deliveries due, POs to receive, low stock.
    Worked out live; public/js/asvi-bell.js refreshes it every 15 s while the tab is open.
--}}
@php $bellPlacement = $placement ?? 'topbar'; @endphp
@if(! empty($feed))
    <div class="{{ $bellPlacement === 'sidebar' ? 'dropend' : 'dropdown' }} asvi-bell asvi-bell--{{ $bellPlacement }}" data-asvi-bell data-url="{{ route('notifications.index') }}">
        <button type="button" class="btn asvi-bell-btn" data-bs-toggle="dropdown" data-bs-auto-close="outside" aria-expanded="false"
                aria-label="Notifications{{ $feed['total'] ? ': '.$feed['total'] : '' }}" data-bell-button>
            <i class="bi bi-bell" aria-hidden="true"></i>
            <span class="asvi-bell-badge" data-bell-badge @if($feed['total'] === 0) hidden @endif>{{ $feed['total'] > 99 ? '99+' : $feed['total'] }}</span>
        </button>
        <div class="dropdown-menu {{ $bellPlacement === 'sidebar' ? '' : 'dropdown-menu-end' }} asvi-bell-menu" data-bell-menu>
            @include('layouts.partials.notifications-list', ['feed' => $feed])
        </div>
    </div>

    @once
        {{-- Inline: the top bar is drawn after the head's styles stack. --}}
        <style>
            .asvi-bell-btn { position: relative; width: 40px; height: 40px; border-radius: 50%; border: 1px solid var(--bs-border-color); background: #fff; color: #082B51; display: inline-flex; align-items: center; justify-content: center; font-size: 1.15rem; padding: 0; }
            .asvi-bell-btn:hover, .asvi-bell-btn[aria-expanded="true"] { background: #EEF1F5; }
            .asvi-bell-badge { position: absolute; top: -4px; right: -4px; min-width: 20px; height: 20px; padding: 0 5px; border-radius: 999px; background: #B42318; color: #fff; font-size: .7rem; font-weight: 700; line-height: 20px; text-align: center; border: 2px solid #fff; }
            .asvi-bell-menu { width: min(92vw, 380px); padding: 0; overflow: hidden; border-radius: .75rem; box-shadow: 0 12px 32px rgba(8, 43, 81, .18); }
            .asvi-bell-head { display: flex; justify-content: space-between; align-items: baseline; padding: .75rem 1rem; border-bottom: 1px solid var(--bs-border-color); }
            .asvi-bell-body { max-height: min(70vh, 480px); overflow-y: auto; }
            .asvi-bell-group { padding: .5rem 0; border-bottom: 1px solid var(--bs-border-color); }
            .asvi-bell-group:last-child { border-bottom: 0; }
            .asvi-bell-group-title { display: flex; align-items: center; gap: .4rem; padding: .15rem 1rem .35rem; font-size: .75rem; font-weight: 700; text-transform: uppercase; letter-spacing: .03em; color: #5b6573; }
            .asvi-bell-chip { background: #EEF1F5; color: #082B51; border-radius: 999px; padding: 0 .45rem; font-size: .7rem; }
            .asvi-bell-item { display: flex; gap: .6rem; align-items: flex-start; padding: .45rem 1rem; color: inherit; text-decoration: none; }
            .asvi-bell-item:hover, .asvi-bell-item:focus { background: #F7F9FC; }
            .asvi-bell-dot { width: 9px; height: 9px; border-radius: 50%; margin-top: .45rem; flex-shrink: 0; background: #2F6FB0; }
            .asvi-bell-dot--warn { background: #F6B719; }
            .asvi-bell-dot--danger { background: #B42318; }
            .asvi-bell-more { display: block; padding: .25rem 1rem .1rem 2.15rem; font-size: .8rem; font-weight: 600; color: #2F6FB0; text-decoration: none; }
            .asvi-bell-empty { display: flex; gap: .6rem; align-items: center; padding: 1rem; color: #5b6573; font-size: .9rem; }
            .asvi-bell-empty .bi { font-size: 1.5rem; color: #2E7D4F; }
            /* Per-module counts (sidebar, Home, warehouse buttons) */
            .asvi-mod-badge { display: inline-flex; align-items: center; justify-content: center; min-width: 20px; height: 20px; padding: 0 6px; border-radius: 999px; font-size: .7rem; font-weight: 700; line-height: 1; flex-shrink: 0; cursor: default; }
            .asvi-mod-badge[hidden] { display: none; }
            .asvi-mod-badge--danger { background: #B42318; color: #fff; }
            .asvi-mod-badge--info { background: #D9DEE5; color: #2b3440; }
            .asvi-bell--sidebar { position: absolute; top: 14px; right: 12px; z-index: 5; }
            /* The open list sits above the page next to the sidebar. */
            @media (min-width: 992px) { .asvi-sidebar:has(.asvi-bell-menu.show) { z-index: 1020; } }
            .asvi-bell--sidebar .asvi-bell-btn { width: 36px; height: 36px; font-size: 1rem; }
        </style>
        @push('scripts')
        <script src="{{ asset('js/asvi-bell.js') }}" defer></script>
        @endpush
    @endonce
@endif
