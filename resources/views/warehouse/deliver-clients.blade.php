@extends('layouts.app')

@section('title', 'Deliver')
@section('page-title', 'Deliver')
@section('page-subtitle', 'Pick the clients to deliver to')

@include('warehouse._styles')

@php $cErr = $errors->client; @endphp

@section('content')
    <div class="asvi-page-header">
        <div>
            <div class="asvi-page-context"><a href="{{ route('warehouse.dashboard') }}">Dashboard</a> &rsaquo; Deliver</div>
            <h2 class="h1 mb-0">Item List for delivery</h2>
        </div>
        <form method="GET" action="{{ route('warehouse.deliver.index') }}" class="d-flex gap-2 wh-search">
            <button type="button" class="btn btn-sm btn-asvi-primary text-nowrap" data-bs-toggle="collapse" data-bs-target="#addClient" aria-expanded="{{ $cErr->any() ? 'true' : 'false' }}">
                <i class="bi bi-person-plus me-1"></i>Add client
            </button>
            <input type="search" name="q" value="{{ $search }}" class="form-control form-control-sm" placeholder="Find client" aria-label="Find client">
            <button class="btn btn-sm btn-outline-secondary" type="submit" aria-label="Search"><i class="bi bi-search"></i></button>
        </form>
    </div>

    {{-- Add a client --}}
    <div class="collapse {{ $cErr->any() ? 'show' : '' }} mb-3" id="addClient">
        <form method="POST" action="{{ route('warehouse.clients.store') }}" class="asvi-card p-3" id="clientForm" data-unsaved-guard @if($cErr->any()) data-unsaved-start-dirty @endif>
            @csrf
            <div class="fw-bold mb-2">New client</div>
            <div class="row g-2">
                <div class="col-12 col-md-6">
                    <label for="c_name" class="form-label small fw-semibold mb-1">Client / company name <span class="text-danger">*</span></label>
                    <input type="text" id="c_name" name="name" maxlength="150" required value="{{ old('name') }}"
                           class="form-control @if($cErr->has('name')) is-invalid @endif" placeholder="e.g. Marawoy Elementary School">
                    @if($cErr->has('name'))<div class="invalid-feedback">{{ $cErr->first('name') }}</div>@endif
                </div>
                <div class="col-12 col-md-6">
                    <label for="c_address" class="form-label small fw-semibold mb-1">Delivery address / site</label>
                    <input type="text" id="c_address" name="address" maxlength="255" value="{{ old('address') }}" class="form-control" placeholder="Barangay, city">
                </div>
                <div class="col-7 col-md-6">
                    <label for="c_person" class="form-label small fw-semibold mb-1">Contact person</label>
                    <input type="text" id="c_person" name="contact_person" maxlength="120" value="{{ old('contact_person') }}" class="form-control">
                </div>
                <div class="col-5 col-md-6">
                    <label for="c_mobile" class="form-label small fw-semibold mb-1">Mobile</label>
                    <input type="tel" id="c_mobile" name="contact_mobile" maxlength="40" value="{{ old('contact_mobile') }}" class="form-control" placeholder="09xx">
                </div>
            </div>
            <div id="keepBox"></div>
            <div class="d-flex justify-content-end gap-2 mt-3">
                <button type="button" class="btn btn-outline-secondary" data-bs-toggle="collapse" data-bs-target="#addClient">Close</button>
                <button type="submit" class="btn btn-asvi-primary"><i class="bi bi-plus-lg me-1"></i>Add to client list</button>
            </div>
        </form>
    </div>

    <form method="GET" action="{{ route('warehouse.deliver.items') }}" id="nextForm">
        <div class="asvi-card mb-3">
            <div class="px-3 py-2 border-bottom small text-muted d-flex justify-content-between align-items-center">
                <span class="fw-bold text-body">Client list</span>
                <span id="pickCount">{{ count($selected) }} selected</span>
            </div>
            @forelse($clients as $client)
                @php $checked = in_array($client->id, $selected, true); @endphp
                <div class="wh-check wh-client {{ $checked ? 'is-checked' : '' }}">
                    <input class="form-check-input wh-tick" type="checkbox" name="clients[]" value="{{ $client->id }}" id="client{{ $client->id }}"
                           @checked($checked) aria-label="Deliver to {{ $client->name }}">
                    <label class="flex-grow-1 min-w-0" for="client{{ $client->id }}" style="cursor: pointer;">
                        <span class="d-block fw-semibold">{{ $client->name }}</span>
                        <span class="small text-muted d-block text-truncate">
                            {{ $client->address ?: 'No address yet' }}
                            @if($client->contact_person || $client->contact_mobile)
                                &middot; {{ trim($client->contact_person.' '.$client->contact_mobile) }}
                            @endif
                        </span>
                        @if($client->open_deliveries_count > 0)
                            <span class="badge rounded-pill text-bg-light border mt-1">{{ $client->open_deliveries_count }} delivery waiting</span>
                        @endif
                    </label>
                </div>
            @empty
                <div class="p-4 text-center small text-muted">
                    @if($search !== '')
                        No client matches "{{ $search }}".
                    @else
                        No clients yet. Tap <strong>Add client</strong> to add the first one.
                    @endif
                </div>
            @endforelse
        </div>

        <div class="d-flex gap-2 wh-receive-actions">
            <a href="{{ route('warehouse.schedules.index') }}" class="btn btn-outline-secondary flex-fill py-2"><i class="bi bi-calendar-week me-1"></i>Schedule</a>
            <button type="submit" class="btn btn-asvi-primary flex-fill py-2" id="nextBtn" @disabled(count($selected) === 0)>
                Next<i class="bi bi-arrow-right ms-1"></i>
            </button>
        </div>
    </form>
@endsection

@push('scripts')
<script>
(function () {
    const boxes = Array.from(document.querySelectorAll('.wh-client .wh-tick'));
    const count = document.getElementById('pickCount');
    const next = document.getElementById('nextBtn');
    const keep = document.getElementById('keepBox');
    function refresh() {
        const ticked = boxes.filter(function (b) { return b.checked; });
        boxes.forEach(function (b) { b.closest('.wh-client').classList.toggle('is-checked', b.checked); });
        count.textContent = ticked.length + ' selected';
        next.disabled = ticked.length === 0;
        // Adding a client keeps the clients already ticked.
        keep.innerHTML = '';
        ticked.forEach(function (b) {
            const h = document.createElement('input');
            h.type = 'hidden'; h.name = 'keep[]'; h.value = b.value;
            keep.appendChild(h);
        });
    }
    boxes.forEach(function (b) { b.addEventListener('change', refresh); });
    refresh();
})();
</script>
@endpush
