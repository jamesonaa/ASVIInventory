{{--
    Operations Calendar: compact view on the dashboard + full calendar in a modal.
    Uses only what DashboardController already sends: $eventsByDay, $currentMonth, $prevMonth, $nextMonth.
    Events have dates but no times, so only dates are shown.
--}}
@php
    $calKinds = [
        'delivery' => ['label' => 'Supplier Delivery', 'short' => 'Supplier Delivery', 'icon' => 'bi-truck'],
        'pending' => ['label' => 'Project: Pending', 'short' => 'Pending', 'icon' => 'bi-hourglass-split'],
        'ongoing' => ['label' => 'Project: Ongoing', 'short' => 'Ongoing', 'icon' => 'bi-tools'],
        'finished' => ['label' => 'Project: Finished', 'short' => 'Finished', 'icon' => 'bi-check-circle-fill'],
    ];

    // Projects repeat on every day they run; keep one entry per event and remember which days it covers.
    $calEvents = [];
    $calDayIds = [];
    foreach ($eventsByDay as $calDay => $calDayEvents) {
        foreach ($calDayEvents as $ev) {
            $kind = str_replace('asvi-cal-', '', $ev['badge_class']);
            $id = 'ev'.substr(md5($ev['kind'].'|'.$ev['detail_name'].'|'.$ev['detail_dates'].($ev['kind'] === 'delivery' ? '|'.$calDay.'|'.$ev['title'].'|'.$ev['detail_meta'] : '')), 0, 12);
            if (! isset($calEvents[$id])) {
                $calEvents[$id] = [
                    'id' => $id,
                    'k' => $kind,
                    'title' => $ev['title'],
                    'type' => $ev['detail_type'],
                    'name' => $ev['detail_name'],
                    'status' => $ev['detail_status'],
                    'dates' => $ev['detail_dates'],
                    'meta' => $ev['detail_meta'],
                    'first' => $calDay,
                    'last' => $calDay,
                ];
            } elseif ($calDay > $calEvents[$id]['last']) {
                $calEvents[$id]['last'] = $calDay;
            }
            $calDayIds[$calDay][] = $id;
        }
    }
    uasort($calEvents, fn ($a, $b) => [$a['first'], $a['title']] <=> [$b['first'], $b['title']]);

    $calCounts = array_fill_keys(array_keys($calKinds), 0);
    foreach ($calEvents as $ev) {
        $calCounts[$ev['k']] = ($calCounts[$ev['k']] ?? 0) + 1;
    }

    $calToday = now()->toDateString();
    $calGridStart = $currentMonth->copy()->startOfMonth()->startOfWeek(\Carbon\CarbonInterface::SUNDAY);
    $calGridEnd = $currentMonth->copy()->endOfMonth()->endOfWeek(\Carbon\CarbonInterface::SATURDAY);
    $calIsThisMonth = $currentMonth->format('Y-m') === now()->format('Y-m');

    $calTodayEvents = array_values(array_filter($calEvents, fn ($e) => $e['first'] <= $calToday && $e['last'] >= $calToday));
    $calUpcoming = array_values(array_filter($calEvents, fn ($e) => $e['first'] > $calToday));
    // Past months have nothing "upcoming": list the month's events instead.
    $calSideTitle = $currentMonth->copy()->endOfMonth()->toDateString() < $calToday ? 'Events this month' : 'Upcoming Schedule';
    $calSideEvents = $calSideTitle === 'Events this month' ? array_values($calEvents) : array_merge($calTodayEvents, $calUpcoming);

    $calWhen = function (array $e) use ($calToday): string {
        $d = \Carbon\Carbon::parse($e['first']);
        $label = $e['first'] === $calToday ? 'Today, '.$d->format('M j') : $d->format('D, M j');
        if ($e['last'] !== $e['first']) {
            $label .= ' – '.\Carbon\Carbon::parse($e['last'])->format('M j');
        }

        return $label;
    };

    // Week view: this week when looking at the current month, otherwise the month's first week.
    $calWeekStart = $calIsThisMonth ? now()->startOfWeek(\Carbon\CarbonInterface::SUNDAY) : $calGridStart->copy();

    $calNav = fn (string $month, bool $open) => route('dashboard', array_filter(['month' => $month, 'calendar' => $open ? 1 : null]));
@endphp

{{-- ===== Compact calendar (view only) ===== --}}
<div class="asvi-card ocal-card">
    <div class="ocal-card-head">
        <div>
            <h2 class="ocal-title">Operations Calendar &mdash; {{ $currentMonth->format('F Y') }}</h2>
            <div class="ocal-sub">Supplier deliveries and project timelines by status</div>
        </div>
        <div class="ocal-nav">
            <a href="{{ $calNav($prevMonth, false) }}" class="btn btn-sm ocal-btn"><i class="bi bi-chevron-left"></i> Prev</a>
            <a href="{{ $calNav(now()->format('Y-m'), false) }}" class="btn btn-sm ocal-btn">Today</a>
            <a href="{{ $calNav($nextMonth, false) }}" class="btn btn-sm ocal-btn">Next <i class="bi bi-chevron-right"></i></a>
            <button type="button" class="btn btn-sm btn-asvi-primary ocal-open" data-bs-toggle="modal" data-bs-target="#opsCalendarModal">
                <i class="bi bi-box-arrow-up-right me-1"></i>View Full Calendar <i class="bi bi-arrow-right ms-1"></i>
            </button>
        </div>
    </div>

    <div class="ocal-legend">
        @foreach($calKinds as $k => $kind)
            <span class="ocal-legend-item"><span class="ocal-dot ocal-dot--{{ $k }}"></span>{{ $kind['label'] }} ({{ $calCounts[$k] }})</span>
        @endforeach
    </div>

    <div class="ocal-mini" role="button" tabindex="0" data-bs-toggle="modal" data-bs-target="#opsCalendarModal" aria-label="Open the full calendar">
        @foreach(['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $dh)
            <div class="ocal-mini-head">{{ $dh }}</div>
        @endforeach
        @for($d = $calGridStart->copy(); $d->lte($calGridEnd); $d->addDay())
            @php
                $key = $d->toDateString();
                $ids = array_values(array_unique($calDayIds[$key] ?? []));
                $outside = $d->month !== $currentMonth->month;
                $isToday = $key === $calToday;
                $firstEv = $ids ? $calEvents[$ids[0]] : null;
                $restKinds = array_unique(array_map(fn ($id) => $calEvents[$id]['k'], array_slice($ids, $firstEv ? 1 : 0)));
            @endphp
            <div class="ocal-mini-cell {{ $outside ? 'is-outside' : '' }} {{ $isToday ? 'is-today' : '' }}">
                <div class="ocal-mini-day">
                    <span class="ocal-daynum">{{ $d->day }}</span>
                    @if($isToday)<span class="ocal-today-tag">Today</span>@endif
                </div>
                @if($firstEv)
                    <span class="ocal-chip ocal-chip--{{ $firstEv['k'] }}" title="{{ $firstEv['title'] }}"><span class="ocal-dot ocal-dot--{{ $firstEv['k'] }}"></span>{{ $firstEv['title'] }}</span>
                @endif
                @if($ids)
                    <span class="ocal-dots">
                        @foreach(array_unique(array_map(fn ($id) => $calEvents[$id]['k'], $ids)) as $k)
                            <span class="ocal-dot ocal-dot--{{ $k }} {{ $firstEv && $k === $firstEv['k'] && ! in_array($k, $restKinds, true) ? 'ocal-dot--phone-only' : '' }}"></span>
                        @endforeach
                    </span>
                @endif
            </div>
        @endfor
    </div>

    <div class="ocal-strip">
        <div class="ocal-strip-item">
            <div class="ocal-strip-title">Today &amp; Upcoming</div>
            @php
                $tDeliveries = count(array_filter($calTodayEvents, fn ($e) => $e['k'] === 'delivery'));
                $tProjects = count($calTodayEvents) - $tDeliveries;
            @endphp
            <div class="ocal-strip-text">
                @if($calTodayEvents)
                    Today: {{ $tDeliveries }} {{ \Illuminate\Support\Str::plural('Delivery', $tDeliveries) }}, {{ $tProjects }} {{ \Illuminate\Support\Str::plural('Project', $tProjects) }}
                @else
                    Nothing scheduled today
                @endif
            </div>
        </div>
        @forelse(array_slice($calUpcoming, 0, 2) as $ev)
            <div class="ocal-strip-item">
                <div class="ocal-strip-title">{{ $calWhen($ev) }}</div>
                <div class="ocal-strip-text">{{ $ev['title'] }} <span class="text-muted">[{{ $calKinds[$ev['k']]['short'] }}]</span></div>
            </div>
        @empty
            <div class="ocal-strip-item">
                <div class="ocal-strip-title">Coming up</div>
                <div class="ocal-strip-text">No more events this month</div>
            </div>
        @endforelse
    </div>
</div>

{{-- ===== Full calendar modal ===== --}}
<div class="modal fade ocal-modal" id="opsCalendarModal" tabindex="-1" aria-labelledby="opsCalTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-fullscreen-lg-down">
        <div class="modal-content ocal-modal-content">
            {{-- Pollo says which month is showing: pops up when the calendar opens, and again on hover. --}}
            <div class="ocal-pollo-wrap">
                <div class="ocal-bubble" aria-hidden="true">This is <strong>{{ $currentMonth->format('F') }}</strong>!</div>
                <img src="{{ asset('images/pollo/pollo-calendar.webp') }}" alt="" class="ocal-pollo" aria-hidden="true" width="190" height="200">
            </div>

            <div class="ocal-modal-head">
                <div class="min-w-0">
                    <h2 class="ocal-modal-title" id="opsCalTitle">Operations Calendar {{ $currentMonth->format('Y') }} <span class="visually-hidden">&mdash; {{ $currentMonth->format('F') }}</span></h2>
                    <div class="ocal-modal-month" aria-hidden="true">{{ $currentMonth->format('F') }}</div>
                    <div class="ocal-sub">Supplier deliveries and project timelines by status</div>
                </div>
                <div class="d-flex align-items-center gap-2 flex-shrink-0">
                    <div class="ocal-views" role="tablist" aria-label="Calendar view">
                        <button type="button" class="is-active" data-ocal-view="month" role="tab" aria-selected="true">Month</button>
                        <button type="button" data-ocal-view="week" role="tab" aria-selected="false">Week</button>
                        <button type="button" data-ocal-view="list" role="tab" aria-selected="false">List</button>
                    </div>
                    <button type="button" class="ocal-close" data-bs-dismiss="modal" aria-label="Close calendar"><i class="bi bi-x-lg"></i></button>
                </div>
            </div>

            <div class="ocal-toolbar">
                <div class="ocal-filters" aria-label="Show or hide event types">
                    @foreach($calKinds as $k => $kind)
                        <button type="button" class="ocal-filter ocal-filter--{{ $k }}" data-ocal-filter="{{ $k }}" aria-pressed="true">
                            <i class="bi {{ $kind['icon'] }}"></i>{{ $kind['label'] }}<span class="ocal-count">{{ $calCounts[$k] }}</span>
                        </button>
                    @endforeach
                </div>
                <div class="ocal-nav">
                    <a href="{{ $calNav($prevMonth, true) }}" class="btn btn-sm ocal-btn"><i class="bi bi-chevron-left"></i> Prev</a>
                    <a href="{{ $calNav(now()->format('Y-m'), true) }}" class="btn btn-sm ocal-btn">Today</a>
                    <a href="{{ $calNav($nextMonth, true) }}" class="btn btn-sm ocal-btn">Next <i class="bi bi-chevron-right"></i></a>
                </div>
            </div>

            <div class="ocal-body">
                <div class="ocal-main">
                    {{-- Month --}}
                    <div data-ocal-pane="month">
                        <div class="ocal-grid">
                            @foreach(['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'] as $dh)
                                <div class="ocal-grid-head">{{ $dh }}</div>
                            @endforeach
                            @for($d = $calGridStart->copy(); $d->lte($calGridEnd); $d->addDay())
                                @php
                                    $key = $d->toDateString();
                                    $ids = array_values(array_unique($calDayIds[$key] ?? []));
                                @endphp
                                <div class="ocal-grid-cell {{ $d->month !== $currentMonth->month ? 'is-outside' : '' }} {{ $key === $calToday ? 'is-today' : '' }}">
                                    <span class="ocal-daynum">{{ $d->day }}</span>
                                    @foreach($ids as $i => $id)
                                        @php $ev = $calEvents[$id]; @endphp
                                        <button type="button" class="ocal-ev ocal-ev--{{ $ev['k'] }} {{ $i >= 3 ? 'is-extra' : '' }}" data-ocal-ev="{{ $id }}" title="{{ $ev['title'] }}">{{ $ev['title'] }}</button>
                                    @endforeach
                                    @if(count($ids) > 3)
                                        <button type="button" class="ocal-more" data-ocal-more>+{{ count($ids) - 3 }} more</button>
                                    @endif
                                </div>
                            @endfor
                        </div>
                    </div>

                    {{-- Week --}}
                    <div data-ocal-pane="week" hidden>
                        <div class="ocal-week">
                            @for($d = $calWeekStart->copy(), $n = 0; $n < 7; $d->addDay(), $n++)
                                @php
                                    $key = $d->toDateString();
                                    $ids = array_values(array_unique($calDayIds[$key] ?? []));
                                @endphp
                                <div class="ocal-week-day {{ $key === $calToday ? 'is-today' : '' }}">
                                    <div class="ocal-week-head"><span>{{ $d->format('D') }}</span><strong>{{ $d->format('M j') }}</strong></div>
                                    @forelse($ids as $id)
                                        @php $ev = $calEvents[$id]; @endphp
                                        <button type="button" class="ocal-ev ocal-ev--{{ $ev['k'] }}" data-ocal-ev="{{ $id }}">{{ $ev['title'] }}</button>
                                    @empty
                                        <div class="ocal-empty-day">&mdash;</div>
                                    @endforelse
                                </div>
                            @endfor
                        </div>
                    </div>

                    {{-- List --}}
                    <div data-ocal-pane="list" hidden>
                        @forelse($calEvents as $ev)
                            <button type="button" class="ocal-list-row ocal-ev--{{ $ev['k'] }}" data-ocal-ev="{{ $ev['id'] }}">
                                <span class="ocal-list-date">{{ $calWhen($ev) }}</span>
                                <span class="ocal-list-title">{{ $ev['title'] }}</span>
                                <span class="ocal-badge ocal-badge--{{ $ev['k'] }}">{{ $calKinds[$ev['k']]['short'] }}</span>
                            </button>
                        @empty
                            <div class="ocal-empty">No deliveries or projects in {{ $currentMonth->format('F Y') }}.</div>
                        @endforelse
                    </div>
                </div>

                <aside class="ocal-side">
                    <div data-ocal-side="list">
                        <div class="ocal-side-title">{{ $calSideTitle }}</div>
                        <div class="ocal-side-sub">{{ count($calSideEvents) }} {{ \Illuminate\Support\Str::plural('event', count($calSideEvents)) }}</div>
                        @forelse($calSideEvents as $ev)
                            <button type="button" class="ocal-up ocal-ev--{{ $ev['k'] }}" data-ocal-ev="{{ $ev['id'] }}">
                                <span class="ocal-up-top">
                                    <span class="ocal-up-date">{{ $calWhen($ev) }}</span>
                                    <span class="ocal-badge ocal-badge--{{ $ev['k'] }}">{{ $calKinds[$ev['k']]['short'] }}</span>
                                </span>
                                <span class="ocal-up-title">{{ $ev['title'] }}</span>
                            </button>
                        @empty
                            <div class="ocal-empty">Nothing coming up this month.</div>
                        @endforelse
                    </div>

                    <div data-ocal-side="detail" hidden>
                        <button type="button" class="ocal-back" data-ocal-back><i class="bi bi-arrow-left"></i> Back</button>
                        <span class="ocal-badge" data-ocal-d="badge"></span>
                        <div class="ocal-detail-name" data-ocal-d="title"></div>
                        <dl class="ocal-detail">
                            <dt data-ocal-d="nameLabel">Name</dt><dd data-ocal-d="name"></dd>
                            <dt>Type</dt><dd data-ocal-d="type"></dd>
                            <dt>Status</dt><dd data-ocal-d="status"></dd>
                            <dt>Date(s)</dt><dd data-ocal-d="dates"></dd>
                            <dt>Details</dt><dd data-ocal-d="meta"></dd>
                        </dl>
                    </div>
                </aside>
            </div>
        </div>
    </div>
</div>

<script type="application/json" id="opsCalData">@json(['events' => $calEvents, 'labels' => array_map(fn ($k) => $k['short'], $calKinds)])</script>
