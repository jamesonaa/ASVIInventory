@php
    $isEdit = $mode === 'edit';
    $p = $isEdit ? 'edit_sup_' : 'add_sup_';
    $ctx = $isEdit ? 'edit_supplier' : 'create_supplier';
    $hasErr = old('_form_context') === $ctx;
    $v = fn (string $field, mixed $fallback = '') => $hasErr ? old($field, $fallback) : $fallback;
@endphp

<input type="hidden" name="_form_context" value="{{ $ctx }}">
@if($isEdit)
    <input type="hidden" name="_edit_id" id="edit_sup_id" value="{{ $hasErr ? old('_edit_id') : '' }}">
@endif

<div class="row g-3">
    <div class="col-12 col-md-4">
        <label for="{{ $p }}name" class="form-label small fw-semibold">Supplier Name <span class="text-danger">*</span></label>
        <input type="text" id="{{ $p }}name" name="name" value="{{ $v('name') }}" class="form-control form-control-sm {{ $hasErr && $errors->has('name') ? 'is-invalid' : '' }}" required>
        @if($hasErr) @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
    </div>

    <div class="col-12 col-md-4">
        <label for="{{ $p }}contact" class="form-label small fw-semibold">Contact Person</label>
        <input type="text" id="{{ $p }}contact" name="contact_person" value="{{ $v('contact_person') }}" class="form-control form-control-sm {{ $hasErr && $errors->has('contact_person') ? 'is-invalid' : '' }}">
        @if($hasErr) @error('contact_person') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
    </div>

    <div class="col-12 col-md-4">
        <label for="{{ $p }}phone" class="form-label small fw-semibold">Phone</label>
        <input type="text" id="{{ $p }}phone" name="phone" value="{{ $v('phone') }}" class="form-control form-control-sm {{ $hasErr && $errors->has('phone') ? 'is-invalid' : '' }}">
        @if($hasErr) @error('phone') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
    </div>

    <div class="col-12 col-md-4">
        <label for="{{ $p }}email" class="form-label small fw-semibold">Email</label>
        <input type="email" id="{{ $p }}email" name="email" value="{{ $v('email') }}" class="form-control form-control-sm {{ $hasErr && $errors->has('email') ? 'is-invalid' : '' }}">
        @if($hasErr) @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
    </div>

    <div class="col-12 col-md-8">
        <label for="{{ $p }}address" class="form-label small fw-semibold">Address</label>
        <input type="text" id="{{ $p }}address" name="address" value="{{ $v('address') }}" class="form-control form-control-sm {{ $hasErr && $errors->has('address') ? 'is-invalid' : '' }}">
        @if($hasErr) @error('address') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
    </div>

    <div class="col-12 col-md-8">
        <label for="{{ $p }}notes" class="form-label small fw-semibold">Notes</label>
        <input type="text" id="{{ $p }}notes" name="notes" value="{{ $v('notes') }}" class="form-control form-control-sm {{ $hasErr && $errors->has('notes') ? 'is-invalid' : '' }}">
        @if($hasErr) @error('notes') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
    </div>

    <div class="col-12 col-md-4 d-flex align-items-end">
        <input type="hidden" name="is_active" value="0">
        <div class="form-check form-switch mb-1">
            <input class="form-check-input" type="checkbox" role="switch" id="{{ $p }}active" name="is_active" value="1" {{ $v('is_active', true) ? 'checked' : '' }}>
            <label class="form-check-label small fw-semibold" for="{{ $p }}active">Active Supplier</label>
        </div>
    </div>
</div>
