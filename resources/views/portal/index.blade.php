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
                <img src="{{ asset('images/pollo-home.png') }}"
                     alt=""
                     width="440"
                     height="369"
                     decoding="async">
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
