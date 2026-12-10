@extends('layouts.app')

@section('title', 'Dispatch schedule')
@section('page-title', 'Schedules')
@section('page-subtitle', 'When each delivery leaves the warehouse')

@include('warehouse._styles')

@php $fmt = fn ($q, $u = null) => \App\Models\Item::formatQuantity($q, $u); @endphp

@section('content')
    <div class="asvi-page-header">
        <div>
            <div class="asvi-page-context"><a href="{{ route('warehouse.dashboard') }}">Dashboard</a> &rsaquo; Schedules</div>
            <h2 class="h1 mb-0">Dispatch schedule</h2>
        </div>
        <a href="{{ route('warehouse.deliver.index') }}" class="btn btn-sm btn-asvi-primary"><i class="bi bi-truck me-1"></i>New delivery</a>
    </div>

    {{-- Top box: deliveries that still need a date --}}
    <div class="asvi-card mb-4 wh-sched-box">
        <div class="px-3 py-2 border-bottom d-flex justify-content-between align-items-center">
            <span class="fw-bold small"><i class="bi bi-hourglass-split me-1"></i>Needs a schedule</span>
            <span class="small text-muted">{{ $pending->count() }}</span>
        </div>
        @forelse($pending as $d)
            @php $bag = $errors->{'schedule'.$d->id}; $isNew = $batch !== '' && $d->batch_key === $batch; @endphp
            <div class="wh-sched-pending {{ $isNew ? 'is-new' : '' }}">
                <div class="d-flex justify-content-between gap-2">
                    <div class="min-w-0">
                        <div class="fw-bold text-truncate">{{ $d->client->name }}</div>
                        <div class="small text-muted">
                            <span class="font-monospace">{{ $d->delivery_no }}</span>
                            @if($d->client->address) &middot; {{ $d->client->address }} @endif
                            @if($d->client->contact_person || $d->client->contact_mobile) &middot; {{ trim($d->client->contact_person.' '.$d->client->contact_mobile) }} @endif
                        </div>
                    </div>
                    @if($isNew)<span class="badge text-bg-warning align-self-start">New</span>@endif
                </div>
                <ul class="wh-sched-items">
                    @foreach($d->items as $line)
                        <li><span>{{ $line->item->name }}</span><strong>{{ $fmt($line->quantity, $line->item->unit) }} {{ $line->item->unit }}</strong></li>
                    @endforeach
                </ul>
                <form method="POST" action="{{ route('warehouse.deliveries.schedule', $d) }}" class="row g-2 align-items-end">
                    @csrf @method('PUT')
                    <input type="hidden" name="batch" value="{{ $batch }}">
                    <div class="col-7 col-md-3">
                        <label class="form-label small fw-semibold mb-1" for="date{{ $d->id }}">Dispatch date <span class="text-danger">*</span></label>
                        <input type="date" id="date{{ $d->id }}" name="dispatch_date" required min="{{ now()->toDateString() }}"
                               value="{{ $bag->any() ? old('dispatch_date') : '' }}" class="form-control form-control-sm @if($bag->has('dispatch_date')) is-invalid @endif">
                        @if($bag->has('dispatch_date'))<div class="invalid-feedback">{{ $bag->first('dispatch_date') }}</div>@endif
                    </div>
                    <div class="col-5 col-md-2">
                        <label class="form-label small fw-semibold mb-1" for="time{{ $d->id }}">Time</label>
                        <input type="time" id="time{{ $d->id }}" name="dispatch_time" value="{{ $bag->any() ? old('dispatch_time') : '' }}" class="form-control form-control-sm">
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label small fw-semibold mb-1" for="veh{{ $d->id }}">Vehicle / plate</label>
                        <input type="text" id="veh{{ $d->id }}" name="vehicle" maxlength="60" value="{{ $bag->any() ? old('vehicle') : '' }}" class="form-control form-control-sm">
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label small fw-semibold mb-1" for="drv{{ $d->id }}">Driver</label>
                        <input type="text" id="drv{{ $d->id }}" name="driver" maxlength="100" value="{{ $bag->any() ? old('driver') : '' }}" class="form-control form-control-sm">
                    </div>
                    <div class="col-12 col-md-3 d-flex gap-2">
                        <button type="submit" class="btn btn-sm btn-asvi-primary flex-fill"><i class="bi bi-calendar-plus me-1"></i>Add to schedule</button>
                    </div>
                    <div class="col-12">
                        <input type="text" name="notes" maxlength="500" value="{{ $bag->any() ? old('notes') : '' }}" class="form-control form-control-sm" placeholder="Note for the driver (optional)" aria-label="Note">
                    </div>
                </form>
                <form method="POST" action="{{ route('warehouse.deliveries.cancel', $d) }}" class="mt-2 text-end wh-cancel-form">
                    @csrf
                    <button type="submit" class="btn btn-link btn-sm text-danger p-0">Cancel this delivery</button>
                </form>
            </div>
        @empty
            <div class="p-4 text-center small text-muted">
                Every delivery has a schedule. Tap <strong>New delivery</strong> to pick clients and items.
            </div>
        @endforelse
    </div>

    {{-- List of schedule --}}
    <div class="d-flex justify-content-between align-items-center mb-2">
        <h3 class="h5 fw-bold mb-0">List of schedule</h3>
        <span class="small text-muted">{{ $scheduledCount }} upcoming</span>
    </div>
    @forelse($scheduled as $date => $group)
        @php $day = \Illuminate\Support\Carbon::parse($date); @endphp
        <div class="wh-sched-day">
            <span class="wh-sched-date {{ $day->isToday() ? 'is-today' : ($day->isPast() ? 'is-late' : '') }}">
                {{ $day->isToday() ? 'Today' : ($day->isTomorrow() ? 'Tomorrow' : $day->format('D, M j')) }}
                @if($day->isPast() && ! $day->isToday()) &middot; overdue @endif
            </span>
        </div>
        <div class="asvi-card mb-3">
            @foreach($group as $d)
                <div class="wh-sched-row">
                    <div class="wh-sched-time">{{ $d->dispatch_time ? \Illuminate\Support\Carbon::createFromFormat('H:i', $d->dispatch_time)->format('g:i A') : 'Any time' }}</div>
                    <div class="min-w-0 flex-grow-1">
                        <div class="fw-bold">{{ $d->client->name }} <span class="font-monospace small text-muted fw-normal">{{ $d->delivery_no }}</span></div>
                        <div class="small text-muted">
                            {{ $d->items->count() }} item{{ $d->items->count() === 1 ? '' : 's' }}:
                            {{ $d->items->map(fn ($l) => $l->item->name.' × '.$fmt($l->quantity, $l->item->unit))->implode(', ') }}
                        </div>
                        @if($d->vehicle || $d->driver || $d->client->address)
                            <div class="small text-muted">
                                @if($d->client->address)<i class="bi bi-geo-alt me-1"></i>{{ $d->client->address }} @endif
                                @if($d->vehicle) &middot; <i class="bi bi-truck me-1"></i>{{ $d->vehicle }} @endif
                                @if($d->driver) &middot; <i class="bi bi-person me-1"></i>{{ $d->driver }} @endif
                            </div>
                        @endif
                        @if($d->notes)<div class="small fst-italic">“{{ $d->notes }}”</div>@endif
                    </div>
                    <div class="wh-sched-actions">
                        <form method="POST" action="{{ route('warehouse.deliveries.dispatch', $d) }}" class="wh-dispatch-form">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-success w-100"><i class="bi bi-send-check me-1"></i>Dispatched</button>
                        </form>
                        <form method="POST" action="{{ route('warehouse.deliveries.cancel', $d) }}" class="wh-cancel-form">
                            @csrf
                            <button type="submit" class="btn btn-sm btn-outline-secondary w-100">Cancel</button>
                        </form>
                    </div>
                </div>
            @endforeach
        </div>
    @empty
        <div class="asvi-card p-4 text-center small text-muted mb-3">Nothing on the schedule yet.</div>
    @endforelse

    @if($dispatched->isNotEmpty())
        <h3 class="h6 fw-bold text-muted mt-4 mb-2">Recently dispatched</h3>
        <div class="asvi-card">
            @foreach($dispatched as $d)
                <div class="wh-mlist-row d-flex align-items-center gap-3">
                    <span class="wh-recent-icon"><i class="bi bi-check2"></i></span>
                    <div class="min-w-0 flex-grow-1">
                        <div class="fw-semibold">{{ $d->client->name }}</div>
                        <div class="small text-muted"><span class="font-monospace">{{ $d->delivery_no }}</span> &middot; {{ $d->items_count }} item{{ $d->items_count === 1 ? '' : 's' }} &middot; {{ $d->dispatcher->name ?? '—' }}</div>
                    </div>
                    <div class="small text-muted text-nowrap">{{ $d->dispatched_at->format('M j') }}</div>
                </div>
            @endforeach
        </div>
    @endif

    {{-- Confirm box (no browser pop-ups) --}}
    <div class="modal fade" id="confirmModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-body">
                    <p class="mb-0" id="confirmText"></p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Go back</button>
                    <button type="button" class="btn btn-asvi-primary" id="confirmGo">Yes</button>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
(function () {
    const modalEl = document.getElementById('confirmModal');
    const text = document.getElementById('confirmText');
    const go = document.getElementById('confirmGo');
    let pending = null;
    function ask(form, message, label) {
        form.addEventListener('submit', function (e) {
            if (form.dataset.confirmed) return;
            e.preventDefault();
            pending = form; text.textContent = message; go.textContent = label;
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        });
    }
    document.querySelectorAll('.wh-dispatch-form').forEach(function (f) {
        ask(f, 'Mark this delivery as dispatched? The items will be written to the inventory sheet (Issued tab) and taken out of stock.', 'Yes, dispatched');
    });
    document.querySelectorAll('.wh-cancel-form').forEach(function (f) {
        ask(f, 'Cancel this delivery? The items set aside for it become available again.', 'Yes, cancel it');
    });
    go.addEventListener('click', function () {
        if (!pending) return;
        pending.dataset.confirmed = '1';
        go.disabled = true;
        pending.submit();
    });
})();
</script>
@endpush
