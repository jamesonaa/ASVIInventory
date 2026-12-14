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

    // Pollo's ID card: what he helps with, in Pollo's words. Only the pages this user can open are listed.
    $polloSkills = collect([
        ['key' => 'item-catalog',        'icon' => 'bi-box-seam',      'title' => 'Tracks every item',          'text' => 'Solar panels, inverters, and live stock counts.'],
        ['key' => 'purchase-orders',     'icon' => 'bi-receipt',       'title' => 'Gets deliveries ready',      'text' => 'Logs incoming POs before warehouse arrival.'],
        ['key' => 'warehouse',           'icon' => 'bi-truck',         'title' => 'Receives and delivers',      'text' => 'PO receiving, site dispatch, and QR scanning.'],
        ['key' => 'project-materials',   'icon' => 'bi-buildings',     'title' => 'Knows project usage',        'text' => 'Tracks and exports materials issued per project.'],
        ['key' => 'bom-check',           'icon' => 'bi-list-check',    'title' => 'Checks a BOQ for you',       'text' => 'Instant stock status: green, amber, or red.'],
        ['key' => 'dashboard',           'icon' => 'bi-speedometer2',  'title' => 'Warns on low stock',         'text' => 'Flags items below minimum stock levels.'],
        ['key' => 'calendar',            'icon' => 'bi-calendar-week', 'title' => 'Keeps the schedule',         'text' => 'Unified calendar for deliveries and project timelines.', 'module' => 'dashboard'],
        ['key' => 'material-request',    'icon' => 'bi-clipboard-check', 'title' => 'Handles site requests',    'text' => 'Submit and track field material requests.'],
        ['key' => 'physical-count',      'icon' => 'bi-search',        'title' => 'Double-checks the count',    'text' => 'Compares shelf counts with system records.'],
        ['key' => 'transaction-history', 'icon' => 'bi-clock-history', 'title' => 'Remembers every move',       'text' => 'Full audit log of stock movements and suppliers.'],
        ['key' => 'admin-settings',      'icon' => 'bi-gear',          'title' => 'Helps admins run things',    'text' => 'Manages users, roles, projects, and Sheet sync.'],
    ])->map(function (array $skill) use ($moduleCards) {
        $module = $moduleCards->get($skill['module'] ?? $skill['key']);
        if (! $module || ! $module['allowed']) {
            return null;
        }

        return $skill + ['page' => $skill['key'] === 'calendar' ? 'Dashboard' : $module['title']];
    })->filter()->push([
        'key' => 'account', 'icon' => 'bi-shield-lock', 'title' => 'Keeps your account safe',
        'text' => 'Update your account password anytime.', 'page' => 'Change Password',
    ])->values();
@endphp

@section('content')
    {{-- Welcome hero with Pollo, the ASVI mascot --}}
    <section class="home-hero mb-4" aria-labelledby="home-hero-title">
        <div class="home-pollo-wrap">
            <button type="button"
                    class="home-pollo"
                    aria-label="View Pollo's ID card"
                    aria-describedby="homePolloBubble"
                    aria-haspopup="dialog"
                    data-bs-toggle="modal"
                    data-bs-target="#meetPolloModal">
                <span class="home-pollo-art" data-pollo-eyes>
                    {{-- The irises sit behind Pollo; his eye whites are see-through, so the lids frame them --}}
                    <span class="home-eye home-eye--left" aria-hidden="true">
                        <img src="{{ asset('images/pollo/pollo-iris.png') }}" alt="" data-pollo-iris>
                    </span>
                    <span class="home-eye home-eye--right" aria-hidden="true">
                        <img src="{{ asset('images/pollo/pollo-iris.png') }}" alt="" data-pollo-iris>
                    </span>
                    <img class="home-pollo-img"
                         src="{{ asset('images/pollo/pollo-home-eyes.webp') }}"
                         alt=""
                         width="480"
                         height="404"
                         decoding="async">
                </span>
                {{-- "Click me" hint, inside the button so it opens the dialog too --}}
                <span class="home-pollo-tag" aria-hidden="true">View Pollo&rsquo;s ID</span>
            </button>

            <div class="home-bubble" id="homePolloBubble" role="tooltip">
                <strong class="home-bubble-title">{{ $greeting }}, <span class="pollo-name">{{ $firstName }}</span>!</strong>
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

    {{-- Pollo's ID card: his staff ID, hanging on a lanyard --}}
    @php
        // Decorative barcode for "ASVI-BOT-01": bar and gap widths come from a hash, so it never changes
        $polloBars = [];
        $barX = 0;
        foreach (str_split(md5('ASVI-BOT-01').md5('POLLO'), 1) as $i => $hex) {
            $barW = 1 + (hexdec($hex) % 3);
            if ($i % 2 === 0) {
                $polloBars[] = [$barX, $barW];
            }
            $barX += $barW;
        }
    @endphp
    <div class="modal fade meet-pollo" id="meetPolloModal" tabindex="-1" aria-labelledby="meetPolloTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg modal-fullscreen-sm-down">
            <div class="modal-content meet-pollo-card">
                {{-- Lanyard: the cartoon strap, repeated up to the top of the screen, then the clip hooked into the card's slot --}}
                <span class="meet-pollo-lanyard" aria-hidden="true">
                    <span class="meet-pollo-strap" style="background-image: url('{{ asset('images/pollo/id-card/pollo-lanyard-strap.webp') }}')"></span>
                    <img class="meet-pollo-clip" src="{{ asset('images/pollo/id-card/pollo-lanyard-clip.webp') }}" alt="" width="71" height="165">
                </span>

                <div class="meet-pollo-band">
                    <img class="meet-pollo-band-logo" src="{{ asset('images/brand/asvi-logo.webp') }}" alt="" width="36" height="36">
                    <span class="meet-pollo-band-text">Apollo Solar Ventures Inc.<span class="meet-pollo-band-extra"> &middot; Official Assistant ID</span></span>
                    <span class="meet-pollo-slot" aria-hidden="true"></span>
                </div>

                <div class="meet-pollo-sheet">
                    <aside class="meet-pollo-side">
                        <i class="bi bi-brightness-high meet-pollo-watermark" aria-hidden="true"></i>

                        {{-- ID photo. Wave: one still picture with only his arm swapped through 4 poses.
                             Lift: 7 full frames of him lifting a solar panel. --}}
                        <div class="meet-pollo-photo" aria-hidden="true">
                            <span class="meet-pollo-art is-wave" data-pollo-show>
                                <img src="{{ asset('images/pollo/id-card/pollo-wave-base.webp') }}" alt="" width="420" height="575" loading="lazy" decoding="async">
                                <span class="meet-pollo-arm" style="background-image: url('{{ asset('images/pollo/id-card/pollo-wave-arm.webp') }}')"></span>
                                <span class="meet-pollo-lift" style="background-image: url('{{ asset('images/pollo/id-card/pollo-lift.webp') }}')"></span>
                            </span>
                        </div>

                        <div class="meet-pollo-switch" role="group" aria-label="Pollo's animation">
                            <button type="button" class="is-active" aria-pressed="true" data-pollo-pose="wave">Wave</button>
                            <button type="button" aria-pressed="false" data-pollo-pose="lift">Lift</button>
                        </div>

                        <dl class="meet-pollo-fields">
                            <dt>Name:</dt>
                            <dd>Pollo</dd>
                            <dt>Role:</dt>
                            <dd>Main Store Assistant</dd>
                            <dt>ID No.:</dt>
                            <dd>ASVI-BOT-01</dd>
                            <dt>Status:</dt>
                            <dd><span class="meet-pollo-status">Active</span></dd>
                        </dl>

                        <div class="meet-pollo-sign">
                            <span class="meet-pollo-signature" aria-hidden="true">Pollo</span>
                            <span class="meet-pollo-valid">Valid: {{ now()->year }}</span>
                        </div>
                    </aside>

                    <div class="meet-pollo-main">
                        <div class="meet-pollo-head">
                            <h2 class="meet-pollo-title" id="meetPolloTitle">Assigned Roles &amp; Responsibilities</h2>
                            <p class="meet-pollo-sub">Department: Warehouse &amp; Inventory Operations</p>
                        </div>

                        <div class="modal-body meet-pollo-body">
                            <p class="meet-pollo-intro">Official capabilities and system modules assigned to Pollo (ID: ASVI-BOT-01):</p>

                            <ul class="meet-pollo-grid">
                                @foreach($polloSkills as $skill)
                                    <li>
                                        <div class="meet-pollo-item meet-pollo-item--{{ $skill['key'] }}">
                                            <span class="meet-pollo-icon" aria-hidden="true"><i class="bi {{ $skill['icon'] }}"></i></span>
                                            <span class="meet-pollo-text">
                                                <span class="meet-pollo-item-title">{{ $skill['title'] }}</span>
                                                <span class="meet-pollo-page">{{ $skill['page'] }}</span>
                                                <span class="meet-pollo-desc">{{ $skill['text'] }}</span>
                                            </span>
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                        </div>

                        <div class="meet-pollo-foot">
                            <span class="meet-pollo-barcode" aria-hidden="true">
                                <svg viewBox="0 0 {{ $barX }} 30" width="132" height="28" preserveAspectRatio="none" focusable="false">
                                    @foreach($polloBars as [$x, $w])
                                        <rect x="{{ $x }}" y="0" width="{{ $w }}" height="30"/>
                                    @endforeach
                                </svg>
                                <span>ASVI-BOT-01</span>
                            </span>
                            <button type="button" class="btn btn-asvi-primary meet-pollo-ok" data-bs-dismiss="modal">
                                Got it, Pollo!
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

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
        var arts = Array.prototype.slice.call(document.querySelectorAll('[data-pollo-eyes]'));   // the hero Pollo
        if (!arts.length) return;
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
        if (!window.matchMedia('(hover: hover) and (pointer: fine)').matches) return;
        var mouse = null;
        var queued = false;

        function look() {
            queued = false;
            arts.forEach(function (art) {
                var irises = art.querySelectorAll('[data-pollo-iris]');
                // Both eyes aim from the point between them, so they look the same way (no cross-eyes)
                var x = 0, y = 0;
                var a = irises[0].parentNode.getBoundingClientRect();
                var b = irises[irises.length - 1].parentNode.getBoundingClientRect();
                if (mouse && a.width) {   // width is 0 while the dialog is closed
                    var dx = mouse.x - (a.left + a.width / 2 + b.left + b.width / 2) / 2;
                    var dy = mouse.y - (a.top + a.height / 2 + b.top + b.height / 2) / 2;
                    var dist = Math.sqrt(dx * dx + dy * dy) || 1;
                    var pull = dist / (dist + 120);   // eases out: close moves are small, far moves reach the edge
                    x = (dx / dist) * pull;
                    y = (dy / dist) * pull;
                }
                Array.prototype.forEach.call(irises, function (iris) {
                    iris.style.setProperty('--look-x', x.toFixed(3));
                    iris.style.setProperty('--look-y', y.toFixed(3));
                });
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

    // Pollo's ID card: the Wave / Lift switch under his ID photo
    (function () {
        var art = document.querySelector('[data-pollo-show]');
        if (!art) return;
        var buttons = Array.prototype.slice.call(document.querySelectorAll('[data-pollo-pose]'));
        buttons.forEach(function (btn) {
            btn.addEventListener('click', function () {
                var pose = btn.getAttribute('data-pollo-pose');
                art.classList.toggle('is-wave', pose === 'wave');
                art.classList.toggle('is-lift', pose === 'lift');   // lift starts again from frame 1 each time
                buttons.forEach(function (b) {
                    b.classList.toggle('is-active', b === btn);
                    b.setAttribute('aria-pressed', b === btn ? 'true' : 'false');
                });
            });
        });
    })();
</script>
@endpush
