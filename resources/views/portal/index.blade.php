@extends('layouts.app')

@section('title', 'Home')
@section('page-title', 'Home')
@section('page-subtitle', 'Apollo Solar Ventures Inc.')

@php
    // Presentation only. Philippine time for the greeting and date (the app clock itself runs on UTC).
    $phNow = now('Asia/Manila');
    $hour = (int) $phNow->format('G');
    $greeting = match (true) {
        $hour >= 5 && $hour < 12 => 'Magandang umaga',
        $hour === 12 => 'Magandang tanghali',
        $hour > 12 && $hour < 18 => 'Magandang hapon',
        default => 'Magandang gabi',
    };
    $firstName = \Illuminate\Support\Str::of(auth()->user()->name)->trim()->before(' ');

    // Dashboard is shown as one more module card.
    $moduleCards = collect($modules)->keyBy('key')->put('dashboard', [
        'key' => 'dashboard',
        'title' => 'Dashboard',
        'description' => 'Summary metrics, low-stock alerts, and recent stock movements.',
        'icon' => 'bi-speedometer2',
        'url' => route('dashboard'),
        'allowed' => true,
    ]);

    // Visual grouping only; module data and permissions come from the controller unchanged.
    $moduleGroups = [
        'Overview' => ['dashboard', 'transaction-history'],
        'Stock in & out' => ['purchase-orders', 'warehouse'],
        'Inventory' => ['item-catalog', 'project-materials', 'bom-check', 'material-request', 'physical-count'],
    ];
    $settingsGroup = ['admin-settings'];

    // Any module not listed (e.g. added later) still shows, under "More"; Settings stays last.
    $ungrouped = $moduleCards->keys()->diff(collect($moduleGroups)->flatten())->diff($settingsGroup);
    if ($ungrouped->isNotEmpty()) {
        $moduleGroups['More'] = $ungrouped->all();
    }
    $moduleGroups['Settings'] = $settingsGroup;
@endphp

@section('content')
    {{-- Welcome hero with Pollo, the ASVI mascot --}}
    <section class="home-hero mb-4" aria-labelledby="home-hero-title">
        <div class="home-pollo-wrap">
            <button type="button"
                    class="home-pollo"
                    aria-label="Pollo, your inventory buddy"
                    aria-describedby="homePolloBubble">
                <span class="home-pollo-art" data-pollo-eyes>
                    {{-- The irises sit behind Pollo; his eye whites are see-through, so the lids frame them --}}
                    <span class="home-eye home-eye--left" aria-hidden="true">
                        <img src="{{ asset('images/pollo-iris.png') }}" alt="" data-pollo-iris>
                    </span>
                    <span class="home-eye home-eye--right" aria-hidden="true">
                        <img src="{{ asset('images/pollo-iris.png') }}" alt="" data-pollo-iris>
                    </span>
                    <img class="home-pollo-img"
                         src="{{ asset('images/pollo-home-eyes.webp') }}"
                         alt=""
                         width="480"
                         height="404"
                         decoding="async">
                </span>
            </button>

            <div class="home-bubble" id="homePolloBubble" role="tooltip">
                <strong class="home-bubble-title">{{ $greeting }}, {{ $firstName }}!</strong>
                Ano ang agenda natin ngayon?
            </div>
        </div>

        <div class="home-hero-text">
            <p class="home-hero-kicker">Welcome to</p>
            <h2 id="home-hero-title" class="home-hero-title">ASVI Inventory!</h2>
            <p class="home-hero-sub">Hi, I'm <span class="home-name">Pollo</span>! Let's manage our inventory together!</p>
        </div>

        <div class="home-today">
            <span class="home-today-label">Today</span>
            <time class="home-today-date" datetime="{{ $phNow->toDateString() }}">
                <span class="home-today-day">{{ $phNow->format('l') }}</span>
                {{ $phNow->format('F j, Y') }}
            </time>
        </div>
    </section>

    {{-- Modules, grouped --}}
    <h2 class="visually-hidden">Modules</h2>

    @foreach($moduleGroups as $groupTitle => $keys)
        @php $groupCards = collect($keys)->map(fn ($key) => $moduleCards->get($key))->filter(); @endphp
        @continue($groupCards->isEmpty())

        <section class="home-group home-group-{{ \Illuminate\Support\Str::slug($groupTitle) }}" aria-labelledby="home-group-{{ $loop->index }}">
            <h3 id="home-group-{{ $loop->index }}" class="home-section-title">{{ $groupTitle }}</h3>

            <div class="home-grid">
                @foreach($groupCards as $module)
                    <div>
                        <a href="{{ $module['url'] }}"
                           class="home-module home-accent-{{ $module['key'] }} {{ ! $module['allowed'] ? 'is-restricted' : '' }}">
                            <span class="home-module-tile" aria-hidden="true"><i class="bi {{ $module['icon'] }} home-module-icon"></i></span>
                            <span class="home-module-body">
                                <span class="home-module-title">
                                    {{ $module['title'] }}
                                    @unless($module['allowed'])
                                        <span class="badge asvi-badge-restricted ms-1">
                                            <i class="bi bi-lock-fill me-1"></i>Restricted
                                        </span>
                                    @endunless
                                </span>
                                <span class="home-module-desc">{{ $module['description'] }}</span>
                            </span>
                            <span class="home-module-go" aria-hidden="true"><i class="bi bi-chevron-right"></i></span>
                        </a>
                    </div>
                @endforeach
            </div>
        </section>
    @endforeach
@endsection

@push('scripts')
<script>
    // Pollo's eyes follow the mouse. Mouse only: on touch and with reduced motion he just looks ahead.
    (function () {
        var art = document.querySelector('[data-pollo-eyes]');
        if (!art) return;
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
        if (!window.matchMedia('(hover: hover) and (pointer: fine)').matches) return;

        var irises = Array.prototype.slice.call(art.querySelectorAll('[data-pollo-iris]'));
        var mouse = null;
        var queued = false;

        function look() {
            queued = false;
            // Both eyes aim from the point between them, so they look the same way (no cross-eyes)
            var x = 0, y = 0;
            if (mouse) {
                var a = irises[0].parentNode.getBoundingClientRect();
                var b = irises[irises.length - 1].parentNode.getBoundingClientRect();
                var dx = mouse.x - (a.left + a.width / 2 + b.left + b.width / 2) / 2;
                var dy = mouse.y - (a.top + a.height / 2 + b.top + b.height / 2) / 2;
                var dist = Math.sqrt(dx * dx + dy * dy) || 1;
                var pull = dist / (dist + 120);   // eases out: close moves are small, far moves reach the edge
                x = (dx / dist) * pull;
                y = (dy / dist) * pull;
            }
            irises.forEach(function (iris) {
                iris.style.setProperty('--look-x', x.toFixed(3));
                iris.style.setProperty('--look-y', y.toFixed(3));
            });
        }

        function queue() {
            if (!queued) { queued = true; requestAnimationFrame(look); }
        }

        document.addEventListener('pointermove', function (e) {
            if (e.pointerType && e.pointerType !== 'mouse') return;
            mouse = { x: e.clientX, y: e.clientY };
            queue();
        }, { passive: true });

        document.documentElement.addEventListener('mouseleave', function () {
            mouse = null;
            queue();
        });
        window.addEventListener('scroll', queue, { passive: true });
    })();
</script>
@endpush
