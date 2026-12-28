{{-- Secretary: what the project owner sent, and the form that books it. Large on purpose: it is the main job on this page. --}}
@php
    $choice = old('client_choice', $sameClients->isEmpty() ? 'new' : '');
    $fields = [
        ['name', 'Client name', $jo->client_name, 150], ['contact_person', 'Contact person', $jo->contact_person, 120],
        ['contact_mobile', 'Mobile no.', $jo->contact_mobile, 40], ['email', 'Email', $jo->client_email, 150],
        ['address', 'Client address', $jo->client_address, 255], ['site_address', 'Site address', $jo->site_address, 255],
    ];
@endphp
<form method="POST" action="{{ route('job-orders.book', $jo) }}" class="asvi-card mb-4" id="bookForm">
    @csrf
    <div class="p-3 p-md-4 border-bottom">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
            <div>
                <h3 class="fs-2 fw-bold mb-1">New job order from {{ $jo->owner->name }}</h3>
                <div class="fs-6 text-muted">Check what the project owner sent, complete the client profile, then book it.</div>
            </div>
            @if($canSeeConforme && $jo->conforme_path)
                <a href="{{ route('job-orders.conforme', $jo) }}" target="_blank" rel="noopener" class="btn btn-lg btn-outline-primary"><i class="bi bi-file-earmark-check me-2"></i>Open signed CONFORME</a>
            @endif
        </div>
        <dl class="row g-3 mb-0 fs-5">
            @foreach($details as $label => $value)
                <div class="{{ $label === 'Notes' ? 'col-12' : 'col-12 col-md-6 col-xl-4' }}">
                    <dt class="fs-6 fw-semibold text-muted">{{ $label }}</dt>
                    <dd class="mb-0 text-break">{{ $value }}</dd>
                </div>
            @endforeach
            <div class="col-12 col-md-6 col-xl-4">
                <dt class="fs-6 fw-semibold text-muted">Materials</dt>
                <dd class="mb-0">{{ $materials->count() }} item{{ $materials->count() === 1 ? '' : 's' }}, {{ $toOrder->count() }} to buy</dd>
            </div>
        </dl>
    </div>

    <div class="p-3 p-md-4">
        <h4 class="fs-4 fw-bold mb-3">Client profile</h4>
        @if($sameClients->isNotEmpty())
            <p class="fs-5 mb-2">A client with a similar name is already on file. Is it the same client?</p>
            @foreach($sameClients as $c)
                <div class="form-check fs-5 mb-2"><input class="form-check-input" type="radio" name="client_choice" id="client{{ $c->id }}" value="{{ $c->id }}" required @checked($choice === (string) $c->id)>
                    <label class="form-check-label" for="client{{ $c->id }}">Yes, it is <strong>{{ $c->name }}</strong> <span class="text-muted fs-6">{{ implode(' · ', array_filter([$c->site_address ?? $c->address, $c->contact_mobile])) }}</span></label></div>
            @endforeach
            <div class="form-check fs-5 mb-3"><input class="form-check-input" type="radio" name="client_choice" id="clientNew" value="new" required @checked($choice === 'new')>
                <label class="form-check-label" for="clientNew">No, make a new client profile</label></div>
        @else
            <input type="hidden" name="client_choice" value="new">
        @endif
        <div class="row g-3" id="clientFields">
            @foreach($fields as [$name, $label, $value, $max])
                <div class="col-12 col-md-6">
                    <label class="form-label fs-6 fw-semibold mb-1" for="b_{{ $name }}">{{ $label }}</label>
                    <input type="{{ $name === 'email' ? 'email' : 'text' }}" id="b_{{ $name }}" name="{{ $name }}" value="{{ old($name, $value) }}" maxlength="{{ $max }}" class="form-control form-control-lg @error($name) is-invalid @enderror">
                    @error($name)<div class="invalid-feedback fs-6">{{ $message }}</div>@enderror
                </div>
            @endforeach
        </div>

        <h4 class="fs-4 fw-bold mt-4 mb-3"><label for="project_id">Project</label></h4>
        <select id="project_id" name="project_id" class="form-select form-select-lg">
            <option value="">New project {{ $jo->project_no }}</option>
            @foreach($projects as $p)<option value="{{ $p->id }}" @selected((string) old('project_id') === (string) $p->id)>Existing: {{ $p->name }}</option>@endforeach
        </select>

        <div class="d-flex flex-wrap justify-content-end gap-3 mt-4">
            <button type="button" class="btn btn-lg btn-outline-danger" data-bs-toggle="modal" data-bs-target="#returnModal">Return to owner</button>
            <button class="btn btn-lg btn-asvi-primary px-5"><i class="bi bi-check2-circle me-2"></i>Accept and book</button>
        </div>
    </div>
</form>
