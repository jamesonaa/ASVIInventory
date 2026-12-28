{{-- Access boxes of one account. $prefix: id prefix, $role: role select id, $checked: ticked areas --}}
<fieldset class="col-12 adm-access" data-access-set data-access-role="{{ $role }}">
    <input type="hidden" name="access_form" value="1">
    <div class="d-flex flex-wrap align-items-baseline gap-2 mb-1">
        <legend class="form-label mb-0 w-auto float-none">Access</legend>
        <span class="small text-muted" data-access-note>Choosing a role ticks its usual boxes. Change any of them for this person.</span>
    </div>
    @foreach(collect(\App\Support\Access::AREAS)->groupBy('group', true) as $group => $areas)
        <div class="adm-access-group">{{ $group }}</div>
        <div class="row g-2">
            @foreach($areas as $key => $area)
                <div class="col-12 col-md-6">
                    <div class="form-check">
                        <input type="checkbox" class="form-check-input" id="{{ $prefix }}_{{ str_replace('.', '_', $key) }}" name="access[]" value="{{ $key }}"
                               data-roles="{{ implode(' ', $area['roles']) }}" data-needs="{{ $area['needs'] ?? '' }}" @checked(in_array($key, $checked, true))>
                        <label class="form-check-label" for="{{ $prefix }}_{{ str_replace('.', '_', $key) }}">{{ $area['label'] }}<span class="d-block small text-muted">{{ $area['hint'] }}</span></label>
                    </div>
                </div>
            @endforeach
        </div>
    @endforeach
    @if($errors->has('access') || $errors->has('access.*'))<div class="text-danger small mt-1">Reload the page and tick the boxes again.</div>@endif
</fieldset>
