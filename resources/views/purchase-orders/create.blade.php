@extends('layouts.app')

@section('title', 'New Purchase Order')
@section('page-title', 'New Purchase Order')
@section('page-subtitle', 'Copy a PO into the system')

@section('content')
    <div class="asvi-page-context mb-2"><a href="{{ route('purchase-orders.index') }}">Purchase Orders</a> &rsaquo; New</div>

    <form method="POST" action="{{ route('purchase-orders.store') }}" class="asvi-card p-3" id="poForm">
        @csrf
        @if($errors->any())
            <div class="alert alert-danger py-2 small">
                <ul class="mb-0 ps-3">@foreach($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
            </div>
        @endif

        <div class="row g-3 mb-3">
            <div class="col-md-3">
                <label class="form-label small fw-semibold" for="po_number">PO #</label>
                <input type="text" name="po_number" id="po_number" value="{{ old('po_number') }}" class="form-control" required maxlength="60" placeholder="e.g. PO-2026-0123">
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold" for="supplier_id">Supplier</label>
                <select name="supplier_id" id="supplier_id" class="form-select" required>
                    <option value="">Choose…</option>
                    @foreach($suppliers as $s)
                        <option value="{{ $s->id }}" @selected((string) old('supplier_id') === (string) $s->id)>{{ $s->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold" for="order_date">PO date</label>
                <input type="date" name="order_date" id="order_date" value="{{ old('order_date', now()->toDateString()) }}" max="{{ now()->toDateString() }}" class="form-control" required>
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label small fw-semibold" for="expected_date">Expected delivery <span class="text-muted fw-normal">(optional)</span></label>
                <input type="date" name="expected_date" id="expected_date" value="{{ old('expected_date') }}" class="form-control">
            </div>
        </div>

        <datalist id="itemOptions">
            @foreach($items as $item)
                <option value="{{ $item->sku }} | {{ $item->name }}">{{ $item->unit }}</option>
            @endforeach
        </datalist>

        <div class="table-responsive">
            <table class="table asvi-table align-middle" id="linesTable">
                <thead><tr><th style="width:40px">#</th><th>Item (type code or name, then pick)</th><th style="width:160px" class="text-end">Qty ordered</th><th style="width:40px"></th></tr></thead>
                <tbody>
                    @php $oldLines = old('lines', [['item' => '', 'qty' => '']]); @endphp
                    @foreach($oldLines as $i => $line)
                        <tr>
                            <td class="text-muted line-no">{{ $loop->iteration }}</td>
                            <td><input type="text" name="lines[{{ $i }}][item]" value="{{ $line['item'] ?? '' }}" list="itemOptions" class="form-control form-control-sm" autocomplete="off"></td>
                            <td><input type="number" name="lines[{{ $i }}][qty]" value="{{ $line['qty'] ?? '' }}" min="0" step="any" class="form-control form-control-sm text-end"></td>
                            <td><button type="button" class="btn btn-sm btn-link text-danger remove-line" aria-label="Remove line"><i class="bi bi-x-lg"></i></button></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <button type="button" class="btn btn-sm btn-outline-secondary mb-3" id="addLine"><i class="bi bi-plus-lg me-1"></i>Add item</button>

        <div class="mb-3">
            <label class="form-label small fw-semibold" for="notes">Notes <span class="text-muted fw-normal">(optional)</span></label>
            <textarea name="notes" id="notes" rows="2" maxlength="500" class="form-control">{{ old('notes') }}</textarea>
        </div>

        <div class="d-flex justify-content-end gap-2">
            <a href="{{ route('purchase-orders.index') }}" class="btn btn-outline-secondary">Cancel</a>
            <button type="submit" class="btn btn-asvi-primary">Save PO</button>
        </div>
    </form>
@endsection

@push('scripts')
<script>
(function () {
    const body = document.querySelector('#linesTable tbody');
    let next = body.rows.length;
    function renumber() { Array.from(body.rows).forEach(function (r, i) { r.querySelector('.line-no').textContent = i + 1; }); }
    document.getElementById('addLine').addEventListener('click', function () {
        const tr = document.createElement('tr');
        tr.innerHTML = '<td class="text-muted line-no"></td>'
            + '<td><input type="text" name="lines[' + next + '][item]" list="itemOptions" class="form-control form-control-sm" autocomplete="off"></td>'
            + '<td><input type="number" name="lines[' + next + '][qty]" min="0" step="any" class="form-control form-control-sm text-end"></td>'
            + '<td><button type="button" class="btn btn-sm btn-link text-danger remove-line" aria-label="Remove line"><i class="bi bi-x-lg"></i></button></td>';
        body.appendChild(tr);
        next++;
        renumber();
        tr.querySelector('input').focus();
    });
    body.addEventListener('click', function (e) {
        const btn = e.target.closest('.remove-line');
        if (!btn) return;
        if (body.rows.length > 1) { btn.closest('tr').remove(); renumber(); }
        else { btn.closest('tr').querySelectorAll('input').forEach(function (i) { i.value = ''; }); }
    });
})();
</script>
@endpush
