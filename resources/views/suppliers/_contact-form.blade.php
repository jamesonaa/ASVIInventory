@php $bag = $errors->getBag('supplier'.$supplier->id); @endphp
<form method="POST" action="{{ route('supplier-contacts.update', $supplier) }}" class="row g-2 align-items-end mt-1">
    @csrf @method('PUT')
    @foreach([['contact_person', 'Contact person', 'text', 120, 'col-6 col-md-2'], ['phone', 'Mobile no.', 'tel', 40, 'col-6 col-md-2'], ['email', 'Email', 'email', 150, 'col-12 col-md-3'], ['address', 'Address', 'text', 255, 'col-12 col-md']] as [$name, $label, $type, $max, $col])
        <div class="{{ $col }}"><label class="form-label small mb-1" for="s{{ $supplier->id }}_{{ $name }}">{{ $label }}</label>
            <input type="{{ $type }}" id="s{{ $supplier->id }}_{{ $name }}" name="{{ $name }}" maxlength="{{ $max }}" value="{{ $bag->any() ? old($name) : $supplier->{$name} }}" class="form-control form-control-sm {{ $bag->has($name) ? 'is-invalid' : '' }}">
            @if($bag->has($name))<div class="invalid-feedback">{{ $bag->first($name) }}</div>@endif</div>
    @endforeach
    <div class="col-auto"><button class="btn btn-sm btn-outline-primary">Save</button></div>
</form>
