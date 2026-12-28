{{-- One BOQ section of the form: a name, its own scrolling lines and its own Add button. --}}
<section class="boq-section jo-section-box">
    <div class="boq-head">
        <input type="text" class="form-control form-control-sm fw-bold jo-section-name" style="max-width: 20rem" value="{{ $name }}" list="sectionOptions" maxlength="80" placeholder="Section name" aria-label="Section name" autocomplete="off">
        <span class="d-flex align-items-center gap-2"><span class="small text-muted jo-count"></span>
            <button type="button" class="btn btn-sm btn-link text-danger p-0 jo-section-remove">Remove section</button></span>
    </div>
    <div class="boq-scroll px-3 py-2">
        <div class="row g-2 d-none d-md-flex small fw-semibold text-muted">
            <div class="col">Item</div><div class="col-md-2 text-end">Qty</div><div class="col-md-2">Unit</div><div class="col-auto" style="width:3rem"></div>
        </div>
        <div class="jo-lines">
            @foreach($rows as $i => $row)
                @include('job-orders._line', ['i' => $i, 'row' => $row, 'section' => $name])
            @endforeach
        </div>
    </div>
    <div class="px-3 py-2 border-top"><button type="button" class="btn btn-sm btn-outline-secondary jo-add"><i class="bi bi-plus-lg me-1"></i>Add item</button></div>
</section>
