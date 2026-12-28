@extends('layouts.app')

@section('title', 'Dashboard')
@section('page-title', 'Dashboard')
@section('page-subtitle', 'Your work as of ' . now()->format('M j, Y'))

@push('styles')
<style>
    .wd-tile { display: flex; gap: .75rem; align-items: flex-start; height: 100%; padding: 1rem; color: inherit; text-decoration: none; border-left: 4px solid var(--wd-tone); }
    .wd-tile:hover, .wd-tile:focus-visible { border-color: var(--wd-tone); color: inherit; }
    .wd-tile i { font-size: 1.25rem; color: var(--wd-tone); }
    .wd-count { font-size: 1.75rem; font-weight: 700; line-height: 1.1; color: var(--asvi-navy); }
    .wd-tone-danger { --wd-tone: #C0392B; } .wd-tone-warning { --wd-tone: #E0A412; } .wd-tone-success { --wd-tone: #11845B; }
    .wd-tone-info { --wd-tone: #1F5FA8; } .wd-tone-muted { --wd-tone: #C5CDD6; }
    .wd-row { display: flex; gap: .75rem; align-items: center; padding: .65rem 1rem; color: inherit; text-decoration: none; border-top: 1px solid var(--asvi-border); border-left: 4px solid var(--wd-tone); }
    .wd-row:hover, .wd-row:focus-visible { background: rgba(11, 45, 80, .04); color: inherit; }
    .wd-text { flex: 1 1 auto; min-width: 0; }
    .wd-text > div { overflow-wrap: anywhere; }
    .wd-do { flex: 0 0 auto; min-width: 5.25rem; text-align: center; }
</style>
@endpush

@section('content')
    <div class="asvi-page-header">
        <div>
            <div class="asvi-page-context">{{ auth()->user()->role?->name }} &middot; {{ now()->format('M j, Y') }}</div>
            <h2 class="h1 mb-0">Dashboard</h2>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @foreach($quickActions as $action)
                <a href="{{ $action['url'] }}" class="btn btn-sm {{ $loop->first ? 'btn-asvi-primary' : 'btn-outline-secondary' }}"><i class="bi {{ $action['icon'] }} me-1"></i>{{ $action['label'] }}</a>
            @endforeach
        </div>
    </div>

    <div class="d-flex justify-content-end small text-muted mb-1"><span data-live-stamp><i class="bi bi-arrow-repeat me-1"></i>Updates by itself</span></div>
    <div data-live-refresh="dash-work">
        <div class="row row-cols-2 row-cols-lg-4 g-3 mb-3">
            @foreach($tiles as $tile)
                <div class="col">
                    <a href="{{ $tile['url'] }}" class="asvi-card wd-tile wd-tone-{{ $tile['tone'] }}">
                        <i class="bi {{ $tile['icon'] }}" aria-hidden="true"></i>
                        <span>
                            <span class="d-block small fw-semibold">{{ $tile['label'] }}</span>
                            <span class="d-block wd-count">{{ $tile['count'] }}</span>
                            <span class="d-block small text-muted">{{ $tile['hint'] }}</span>
                        </span>
                    </a>
                </div>
            @endforeach
        </div>

        <div class="row g-3 mb-3">
            {{-- Accounts that only follow projects have nothing to act on. --}}
            @if($hasActions)
                <div class="col-12 {{ $upcoming === null ? '' : 'col-xl-6' }}">
                    <div class="asvi-card h-100 overflow-hidden">
                        <h3 class="h6 fw-bold p-3 mb-0">Needs your action</h3>
                        @forelse($actions as $row)
                            <a href="{{ $row['url'] }}" class="wd-row wd-tone-{{ $row['tone'] }}">
                                <span class="wd-text">
                                    <div class="fw-semibold">{{ $row['title'] }}</div>
                                    <div class="small text-muted">{{ $row['about'] }}</div>
                                </span>
                                <span class="small text-nowrap {{ $row['tone'] === 'danger' ? 'text-danger fw-semibold' : 'text-muted' }}">{{ $row['when'] }}</span>
                                <span class="btn btn-sm btn-outline-secondary wd-do">{{ $row['do'] }}</span>
                            </a>
                        @empty
                            <div class="px-3 pb-4 text-center small text-muted"><i class="bi bi-check2-circle d-block h4 mb-1 text-success"></i>Nothing is waiting for you.</div>
                        @endforelse
                        @if($moreActions > 0)
                            <div class="px-3 py-2 small text-muted border-top">And {{ $moreActions }} more. Open them from the boxes above.</div>
                        @endif
                    </div>
                </div>
            @endif

            @if($upcoming !== null)
                <div class="col-12 {{ $hasActions ? 'col-xl-6' : '' }}">
                    <div class="asvi-card h-100">
                        <h3 class="h6 fw-bold p-3 mb-0">Projects by target date</h3>
                        @if($upcoming->isEmpty())
                            <div class="px-3 pb-4 text-center small text-muted">No active projects.</div>
                        @else
                            <div class="table-responsive">
                                <table class="table asvi-table align-middle mb-0">
                                    <thead><tr><th>Project</th><th>Target date</th><th>Materials ready</th><th class="d-none d-sm-table-cell">Status</th></tr></thead>
                                    <tbody>
                                        @foreach($upcoming as $jo)
                                            @php $ready = (float) $jo->needed_sum > 0 ? (int) floor(((float) $jo->reserved_sum + (float) $jo->delivered_sum) / (float) $jo->needed_sum * 100) : 0; @endphp
                                            <tr>
                                                <td><a href="{{ route('job-orders.show', $jo) }}" class="fw-semibold">{{ $jo->client_name }}</a><div class="small text-muted">{{ $jo->job_order_no }} &middot; {{ $jo->site_address }}</div></td>
                                                <td class="text-nowrap {{ $jo->target_date?->lt(today()) ? 'text-danger fw-semibold' : '' }}">{{ $jo->target_date?->format('M j, Y') ?? 'No date' }}</td>
                                                <td>{{ $ready }}%</td>
                                                <td class="d-none d-sm-table-cell">@include('job-orders._status')</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                </div>
            @endif
        </div>
    </div>

    @if(auth()->user()->canUse('calendar'))
        @include('dashboard.partials.operations-calendar')
        @include('dashboard.partials.operations-calendar-script')
    @endif
@endsection
