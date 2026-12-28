@extends('layouts.app')

@php
    $revising = $mode === 'revise';
    $heading = ['create' => 'New job order', 'edit' => 'Edit '.$jo->job_order_no, 'revise' => 'Revise the BOQ of '.$jo->job_order_no][$mode];
    $rows = old('lines', $lines);
    // A new BOQ starts with every usual section, ready to fill in.
    if (! collect($rows)->contains(fn ($row) => filled($row['item'] ?? null) || filled($row['qty'] ?? null))) {
        $rows = array_map(fn (string $name) => ['section' => $name], $sections);
    }
    $groups = collect($rows)->groupBy(fn ($row) => $row['section'] ?? '', preserveKeys: true);
    $req = '<span class="text-danger">*</span>';
    $action = ['create' => route('job-orders.store'), 'edit' => $jo->exists ? route('job-orders.update', $jo) : '', 'revise' => $jo->exists ? route('job-orders.revise', $jo) : ''][$mode];
    $fields = [
        ['job_order_no', 'Job Order No.', 'col-6 col-md-3', 'text', true, 60],
        ['project_no', 'Project No.', 'col-6 col-md-3', 'text', true, 30],
        ['client_name', 'Client name', 'col-12 col-md-6', 'text', true, 150],
        ['contact_person', 'Contact person', 'col-6 col-md-3', 'text', false, 120],
        ['contact_mobile', 'Mobile no.', 'col-6 col-md-3', 'tel', false, 40],
        ['client_email', 'Client email', 'col-12 col-md-6', 'email', false, 150],
        ['client_address', 'Client address', 'col-12 col-md-6', 'text', false, 255],
        ['site_address', 'Site address (installation)', 'col-12 col-md-6', 'text', true, 255],
        ['description', 'Project (system and size)', 'col-12 col-md-6', 'text', false, 255],
        ['target_date', 'Target installation date', 'col-6 col-md-3', 'date', false, null],
    ];
@endphp

@section('title', $heading)
@section('page-title', 'Job Orders')
@section('page-subtitle', $heading)

@include('job-orders._section-styles')
@push('styles')
<style>
    .jo-title { font-size: .75rem; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: #082B51; margin-bottom: .75rem; }
    .jo-line { padding: .35rem 0; }
    @media (max-width: 767.98px) { .jo-line { border-bottom: 1px solid var(--bs-border-color); padding-bottom: .75rem; } }
</style>
@endpush

@section('content')
    <div class="asvi-page-header">
        <div>
            <div class="asvi-page-context"><a href="{{ route('job-orders.index') }}">Job Orders</a> &rsaquo; {{ $heading }}</div>
            <h2 class="h1 mb-0">{{ $heading }}</h2>
        </div>
    </div>

    <form method="POST" action="{{ $action }}" enctype="multipart/form-data" id="joForm">
        @csrf
        @if($mode === 'edit') @method('PUT') @endif
        @if($mode === 'create')
            {{-- Lets the server tell an untouched number from a typed one, see JobOrderController::saveForm() --}}
            @foreach(['job_order_no', 'project_no'] as $number)
                <input type="hidden" name="offered[{{ $number }}]" value="{{ old("offered.{$number}", $jo->{$number}) }}">
            @endforeach
        @endif

        @if($revising)
            <div class="asvi-card p-3 mb-3">
                <label class="form-label small fw-semibold" for="reason">Why did the BOQ change? {!! $req !!}</label>
                <input type="text" id="reason" name="reason" value="{{ old('reason') }}" maxlength="500" required class="form-control @error('reason') is-invalid @enderror" placeholder="e.g. Client added two panels">
                <div class="form-text">This saves revision {{ $jo->revision + 1 }}. The current BOQ is kept in the history, and set-aside stock follows the new one.</div>
            </div>
        @else
            <div class="asvi-card p-3 mb-3">
                <div class="jo-title">Client and project</div>
                <div class="row g-3">
                    @foreach($fields as [$name, $label, $col, $type, $required, $max])
                        @php $value = $type === 'date' ? $jo->{$name}?->toDateString() : $jo->{$name}; @endphp
                        <div class="{{ $col }}">
                            <label class="form-label small fw-semibold" for="{{ $name }}">{{ $label }} @if($required){!! $req !!}@endif</label>
                            <input type="{{ $type }}" id="{{ $name }}" name="{{ $name }}" value="{{ old($name, $value) }}" @if($max) maxlength="{{ $max }}" @endif @required($required) class="form-control @error($name) is-invalid @enderror">
                            @error($name)<div class="invalid-feedback">{{ $message }}</div>@enderror
                            @if($name === 'project_no')<div class="form-text">Change it if the quotation has another number.</div>@endif
                        </div>
                    @endforeach
                    <div class="col-12 col-md-9">
                        <label class="form-label small fw-semibold" for="conforme">Signed CONFORME (PDF or photo)</label>
                        <input type="file" id="conforme" name="conforme" accept="application/pdf,image/jpeg,image/png,image/webp" class="form-control @error('conforme') is-invalid @enderror">
                        @error('conforme')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-text">
                            @if($jo->conforme_name) Attached: {{ $jo->conforme_name }}. Choose a file only to replace it. @else Needed before you can hand over. @endif
                        </div>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold" for="notes">Notes for the secretary</label>
                        <textarea id="notes" name="notes" rows="2" maxlength="1000" class="form-control">{{ old('notes', $jo->notes) }}</textarea>
                    </div>
                </div>
            </div>
        @endif

        <div class="asvi-card p-3 mb-3">
            <div class="jo-title">Approved BOQ</div>
            <p class="small text-muted mb-3">Items come from the General Pricelist. Type part of the name and choose from the list. If an item is missing, add it to the General Pricelist first.</p>
            @if($problem)<div class="alert alert-warning py-2 small">Could not read the General Pricelist just now: {{ $problem }} {{ $products->isEmpty() ? 'Items cannot be chosen until it can be read.' : 'The list below is from the last time it was read.' }}</div>@endif
            @error('lines')<div class="alert alert-danger py-2 small">{{ $message }}</div>@enderror
            <datalist id="itemOptions">
                @foreach($products as $product)
                    <option value="{{ $product['title'] }}" data-unit="{{ $product['unit'] }}">{{ $product['about'] }}</option>
                @endforeach
            </datalist>
            <datalist id="sectionOptions">@foreach($sections as $s)<option value="{{ $s }}"></option>@endforeach</datalist>
            <datalist id="unitOptions">@foreach($units as $u)<option value="{{ $u }}"></option>@endforeach</datalist>

            <div id="joSections">
                @foreach($groups as $name => $group)
                    @include('job-orders._form-section', ['name' => $name, 'rows' => $group])
                @endforeach
            </div>
            <template id="joSectionTemplate">@include('job-orders._form-section', ['name' => '', 'rows' => []])</template>
            <template id="joLineTemplate">@include('job-orders._line', ['i' => '__I__', 'row' => [], 'section' => ''])</template>
            <button type="button" class="btn btn-sm btn-outline-primary mt-3" id="joAddSection"><i class="bi bi-plus-lg me-1"></i>Add section</button>
        </div>

        <div class="d-flex flex-wrap justify-content-end gap-2">
            <a href="{{ $jo->exists ? route('job-orders.show', $jo) : route('job-orders.index') }}" class="btn btn-outline-secondary">Go back</a>
            @if($revising)
                <button type="submit" class="btn btn-asvi-primary">Save revision {{ $jo->revision + 1 }}</button>
            @else
                <button type="submit" class="btn btn-outline-primary">Save draft</button>
                <button type="submit" name="then" value="handover" class="btn btn-asvi-primary"><i class="bi bi-send me-1"></i>Save and hand over to secretary</button>
            @endif
        </div>
    </form>
@endsection

@push('scripts')
<script>
(function () {
    const box = document.getElementById('joSections');
    const lineTemplate = document.getElementById('joLineTemplate');
    const sectionTemplate = document.getElementById('joSectionTemplate');
    const units = {};
    document.querySelectorAll('#itemOptions option').forEach(function (o) { units[o.value] = o.dataset.unit; });
    let next = Math.max(-1, ...Array.from(box.querySelectorAll('.jo-line'), function (r) { return parseInt(r.dataset.line, 10); })) + 1;

    // A catalog item brings its own unit, and that unit cannot be changed here.
    function syncUnit(row) {
        const unit = row.querySelector('.jo-unit');
        const known = units[row.querySelector('.jo-item').value];
        if (known) { unit.value = known; unit.dataset.fromItem = '1'; }
        else if (unit.dataset.fromItem) { unit.value = ''; delete unit.dataset.fromItem; }
        unit.readOnly = !!known;
    }
    function count(section) {
        const n = Array.from(section.querySelectorAll('.jo-item')).filter(function (i) { return i.value.trim() !== ''; }).length;
        section.querySelector('.jo-count').textContent = n + (n === 1 ? ' item' : ' items');
    }
    function add(section, focus) {
        const lines = section.querySelector('.jo-lines');
        lines.insertAdjacentHTML('beforeend', lineTemplate.innerHTML.replaceAll('__I__', next++));
        const row = lines.lastElementChild;
        row.querySelector('.jo-section').value = section.querySelector('.jo-section-name').value;
        if (focus) { row.querySelector('.jo-item').focus(); row.scrollIntoView({ block: 'nearest' }); }
    }
    function addSection() {
        box.insertAdjacentHTML('beforeend', sectionTemplate.innerHTML);
        const section = box.lastElementChild;
        add(section, false);
        count(section);
        section.querySelector('.jo-section-name').focus();
    }
    document.getElementById('joAddSection').addEventListener('click', addSection);
    box.addEventListener('input', function (e) {
        const section = e.target.closest('.jo-section-box');
        if (e.target.matches('.jo-section-name')) section.querySelectorAll('.jo-section').forEach(function (s) { s.value = e.target.value; });
        if (e.target.matches('.jo-item')) { syncUnit(e.target.closest('.jo-line')); count(section); }
    });
    box.addEventListener('click', function (e) {
        const section = e.target.closest('.jo-section-box');
        if (e.target.closest('.jo-add')) return add(section, true);
        if (e.target.closest('.jo-section-remove')) {
            const n = parseInt(section.querySelector('.jo-count').textContent, 10);
            if (n > 0 && !confirm('Remove this section and its ' + n + (n === 1 ? ' item?' : ' items?'))) return;
            section.remove();
            if (!box.children.length) addSection();
            return;
        }
        if (!e.target.closest('.jo-remove')) return;
        e.target.closest('.jo-line').remove();
        if (!section.querySelector('.jo-line')) add(section, true);
        count(section);
    });
    // Enter in a line goes on to the next line instead of sending the form.
    box.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter' || !e.target.matches('.jo-section-name, .jo-item, .jo-qty, .jo-unit')) return;
        e.preventDefault();
        const row = e.target.closest('.jo-line');
        if (!row) return e.target.closest('.jo-section-box').querySelector('.jo-item').focus();
        if (e.target.matches('.jo-item')) return row.querySelector('.jo-qty').focus();
        if (row.nextElementSibling) row.nextElementSibling.querySelector('.jo-item').focus(); else add(row.closest('.jo-section-box'), true);
    });
    box.querySelectorAll('.jo-line').forEach(syncUnit);
    box.querySelectorAll('.jo-section-box').forEach(count);
    const wrong = box.querySelector('.is-invalid');
    if (wrong) wrong.scrollIntoView({ block: 'center' });
})();
</script>
@endpush
