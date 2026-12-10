@extends('layouts.app')

@section('title', 'New Purchase Order')
@section('page-title', 'New Purchase Order')
@section('page-subtitle', 'Form ASVI-PO-01')

@include('warehouse._styles')

@push('styles')
<style>
    .po-section { border-top: 1px solid var(--bs-border-color); padding-top: 1rem; margin-top: 1rem; }
    .po-section:first-of-type { border-top: 0; padding-top: 0; margin-top: 0; }
    .po-section-title { font-size: .75rem; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: #082B51; margin-bottom: .75rem; }
    .po-req { color: var(--bs-danger); }
    .po-amount { font-variant-numeric: tabular-nums; }
    .po-total { font-size: 1.1rem; font-weight: 700; font-variant-numeric: tabular-nums; }
    .po-line-unit { min-width: 3rem; }
</style>
@endpush

@section('content')
    @php $req = '<span class="po-req" aria-hidden="true">*</span>'; @endphp
    <div class="asvi-page-context mb-2"><a href="{{ route('purchase-orders.index') }}">Purchase Orders</a> &rsaquo; New</div>

    <form method="POST" action="{{ route('purchase-orders.store') }}" class="asvi-card p-3" id="poForm">
        @csrf
        <p class="small text-muted mb-3">Fields marked <span class="po-req">*</span> are required, as on form ASVI-PO-01. Write the same Job Order No. on every form of the same project.</p>

        {{-- 1. Tracking details --}}
        <div class="po-section">
            <div class="po-section-title">Tracking details</div>
            <div class="row g-3">
                <div class="col-6 col-md-3">
                    <label class="form-label small fw-semibold" for="po_number">PO No. {!! $req !!}</label>
                    <input type="text" name="po_number" id="po_number" value="{{ old('po_number') }}" class="form-control @error('po_number') is-invalid @enderror" required maxlength="60" placeholder="e.g. PO-2026-0123">
                    @error('po_number')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label small fw-semibold" for="job_order_no">Job Order No. {!! $req !!}</label>
                    <input type="text" name="job_order_no" id="job_order_no" value="{{ old('job_order_no') }}" class="form-control @error('job_order_no') is-invalid @enderror" required maxlength="60">
                    @error('job_order_no')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label small fw-semibold" for="pr_no">PR No.</label>
                    <input type="text" name="pr_no" id="pr_no" value="{{ old('pr_no') }}" class="form-control @error('pr_no') is-invalid @enderror" maxlength="60">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label small fw-semibold" for="order_date">Date issued {!! $req !!}</label>
                    <input type="date" name="order_date" id="order_date" value="{{ old('order_date', now()->toDateString()) }}" max="{{ now()->toDateString() }}" class="form-control @error('order_date') is-invalid @enderror" required>
                    @error('order_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
        </div>

        {{-- 2. Supplier --}}
        <div class="po-section">
            <div class="po-section-title">Supplier</div>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label small fw-semibold" for="supplier_id">Supplier name {!! $req !!}</label>
                    <select name="supplier_id" id="supplier_id" class="form-select @error('supplier_id') is-invalid @enderror" required>
                        <option value="">Choose…</option>
                        @foreach($suppliers as $s)
                            <option value="{{ $s->id }}" data-contact="{{ $s->contact_person }}" data-phone="{{ $s->phone }}" data-address="{{ $s->address }}" @selected((string) old('supplier_id') === (string) $s->id)>{{ $s->name }}</option>
                        @endforeach
                    </select>
                    @error('supplier_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div class="form-text">Contact and address fill in from the supplier list; change them if this PO is different.</div>
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label small fw-semibold" for="supplier_contact_person">Contact person {!! $req !!}</label>
                    <input type="text" name="supplier_contact_person" id="supplier_contact_person" value="{{ old('supplier_contact_person') }}" class="form-control @error('supplier_contact_person') is-invalid @enderror" required maxlength="120">
                    @error('supplier_contact_person')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label small fw-semibold" for="supplier_contact_mobile">Mobile no. {!! $req !!}</label>
                    <input type="tel" name="supplier_contact_mobile" id="supplier_contact_mobile" value="{{ old('supplier_contact_mobile') }}" class="form-control @error('supplier_contact_mobile') is-invalid @enderror" required maxlength="40" inputmode="tel" placeholder="09XX XXX XXXX">
                    @error('supplier_contact_mobile')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-12">
                    <label class="form-label small fw-semibold" for="supplier_address">Supplier address {!! $req !!}</label>
                    <input type="text" name="supplier_address" id="supplier_address" value="{{ old('supplier_address') }}" class="form-control @error('supplier_address') is-invalid @enderror" required maxlength="255">
                    @error('supplier_address')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label small fw-semibold" for="quotation_no">Supplier quotation no.</label>
                    <input type="text" name="quotation_no" id="quotation_no" value="{{ old('quotation_no') }}" class="form-control" maxlength="60">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label small fw-semibold" for="quotation_date">Quotation date</label>
                    <input type="date" name="quotation_date" id="quotation_date" value="{{ old('quotation_date') }}" class="form-control @error('quotation_date') is-invalid @enderror">
                    @error('quotation_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
        </div>

        {{-- 3. Delivery and payment --}}
        <div class="po-section">
            <div class="po-section-title">Delivery and payment</div>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label small fw-semibold" for="deliver_to">Deliver to (final delivery site) {!! $req !!}</label>
                    <input type="text" name="deliver_to" id="deliver_to" value="{{ old('deliver_to') }}" class="form-control @error('deliver_to') is-invalid @enderror" required maxlength="255" placeholder="Site or warehouse address">
                    @error('deliver_to')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label small fw-semibold" for="expected_date">Agreed delivery date {!! $req !!}</label>
                    <input type="date" name="expected_date" id="expected_date" value="{{ old('expected_date') }}" class="form-control @error('expected_date') is-invalid @enderror" required>
                    @error('expected_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label small fw-semibold" for="site_contact">Site contact (technical team) {!! $req !!}</label>
                    <input type="text" name="site_contact" id="site_contact" value="{{ old('site_contact') }}" class="form-control @error('site_contact') is-invalid @enderror" required maxlength="150" placeholder="Name and mobile">
                    @error('site_contact')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-6">
                    <label class="form-label small fw-semibold" for="payment_terms">Payment terms {!! $req !!}</label>
                    <input type="text" name="payment_terms" id="payment_terms" value="{{ old('payment_terms') }}" list="termOptions" class="form-control @error('payment_terms') is-invalid @enderror" required maxlength="100" placeholder="Pick or type">
                    <datalist id="termOptions">@foreach(\App\Models\PurchaseOrder::PAYMENT_TERMS as $t)<option value="{{ $t }}">@endforeach</datalist>
                    @error('payment_terms')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label small fw-semibold" for="cheque_no">Cheque no.</label>
                    <input type="text" name="cheque_no" id="cheque_no" value="{{ old('cheque_no') }}" class="form-control" maxlength="60">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label small fw-semibold" for="cheque_date">Cheque date</label>
                    <input type="date" name="cheque_date" id="cheque_date" value="{{ old('cheque_date') }}" class="form-control @error('cheque_date') is-invalid @enderror">
                    @error('cheque_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
            </div>
        </div>

        {{-- 4. Items --}}
        <div class="po-section">
            <div class="po-section-title">Items {!! $req !!}</div>
            <datalist id="itemOptions">
                @foreach($items as $item)
                    <option value="{{ $item->sku }} | {{ $item->name }}" data-unit="{{ $item->unit }}"></option>
                @endforeach
            </datalist>
            <div class="small text-muted mb-2">Type the code or name, pick it from the list, then enter the quantity and unit price.</div>
            @error('lines')<div class="alert alert-danger py-2 small">{{ $message }}</div>@enderror
            <div class="row g-2 d-none d-md-flex small fw-semibold text-muted mb-1">
                <div class="col-md">Item description</div>
                <div class="col-md-2 text-end">Qty ordered</div>
                <div class="col-md-2 text-end">Unit price (PHP)</div>
                <div class="col-md-2 text-end">Amount (PHP)</div>
                <div class="col-auto" style="width: 2.75rem;"></div>
            </div>
            <div id="linesBox" class="mb-2">
                @php $oldLines = old('lines', [['item' => '', 'qty' => '', 'price' => '']]); @endphp
                @foreach($oldLines as $i => $line)
                    <div class="row g-2 align-items-center wh-line po-line">
                        <div class="col-12 col-md">
                            <input type="text" name="lines[{{ $i }}][item]" value="{{ $line['item'] ?? '' }}" list="itemOptions" class="form-control po-item @error('lines.'.$i.'.item') is-invalid @enderror" autocomplete="off" placeholder="Item" aria-label="Item">
                            @error('lines.'.$i.'.item')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        </div>
                        <div class="col-5 col-md-2">
                            <div class="input-group">
                                <input type="number" name="lines[{{ $i }}][qty]" value="{{ $line['qty'] ?? '' }}" min="0" step="any" inputmode="decimal" class="form-control text-end po-qty @error('lines.'.$i.'.qty') is-invalid @enderror" placeholder="Qty" aria-label="Quantity ordered">
                                <span class="input-group-text po-line-unit px-1 justify-content-center small">–</span>
                            </div>
                        </div>
                        <div class="col col-md-2">
                            <input type="number" name="lines[{{ $i }}][price]" value="{{ $line['price'] ?? '' }}" min="0" step="0.01" inputmode="decimal" class="form-control text-end po-price @error('lines.'.$i.'.price') is-invalid @enderror" placeholder="Unit price" aria-label="Unit price in pesos">
                        </div>
                        <div class="col-12 col-md-2 order-last order-md-0 text-end po-amount small fw-semibold">0.00</div>
                        <div class="col-auto">
                            <button type="button" class="btn btn-outline-danger remove-line" aria-label="Remove line"><i class="bi bi-x-lg"></i></button>
                        </div>
                        @foreach(['qty', 'price'] as $f)
                            @error('lines.'.$i.'.'.$f)<div class="col-12 small text-danger mt-0">{{ $message }}</div>@enderror
                        @endforeach
                    </div>
                @endforeach
            </div>
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                <button type="button" class="btn btn-sm btn-outline-secondary" id="addLine"><i class="bi bi-plus-lg me-1"></i>Add item</button>
                <div>Total PO amount (PHP): <span class="po-total" id="poTotal">0.00</span></div>
            </div>
        </div>

        {{-- 5. Approval --}}
        <div class="po-section">
            <div class="po-section-title">Approval</div>
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label small fw-semibold">Prepared by (Secretariat)</label>
                    <input type="text" class="form-control" value="{{ auth()->user()->name }}" disabled>
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold" for="approved_by_name">Approved by (President) {!! $req !!}</label>
                    <input type="text" name="approved_by_name" id="approved_by_name" value="{{ old('approved_by_name') }}" class="form-control @error('approved_by_name') is-invalid @enderror" required maxlength="120">
                    @error('approved_by_name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-4">
                    <label class="form-label small fw-semibold" for="notes">Notes</label>
                    <input type="text" name="notes" id="notes" value="{{ old('notes') }}" maxlength="500" class="form-control">
                </div>
            </div>
            <div class="form-text">Signatures and the supplier's conforme go on the printed copy.</div>
        </div>

        <div class="d-flex justify-content-end gap-2 mt-3">
            <a href="{{ route('purchase-orders.index') }}" class="btn btn-outline-secondary flex-fill flex-md-grow-0">Cancel</a>
            <button type="submit" class="btn btn-asvi-primary flex-fill flex-md-grow-0">Save PO</button>
        </div>
    </form>
@endsection

@push('scripts')
<script>
(function () {
    const box = document.getElementById('linesBox');
    const units = {};
    document.querySelectorAll('#itemOptions option').forEach(function (o) { units[o.value] = o.dataset.unit || ''; });
    const peso = new Intl.NumberFormat('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    function recalc() {
        let total = 0;
        box.querySelectorAll('.po-line').forEach(function (row) {
            const qty = parseFloat(row.querySelector('.po-qty').value) || 0;
            const price = parseFloat(row.querySelector('.po-price').value) || 0;
            const amount = Math.round(qty * price * 100) / 100;
            total += amount;
            row.querySelector('.po-amount').textContent = peso.format(amount);
            const unit = units[row.querySelector('.po-item').value];
            row.querySelector('.po-line-unit').textContent = unit || '–';
        });
        document.getElementById('poTotal').textContent = peso.format(total);
    }

    let next = box.querySelectorAll('.po-line').length;
    document.getElementById('addLine').addEventListener('click', function () {
        const row = document.createElement('div');
        row.className = 'row g-2 align-items-center wh-line po-line';
        row.innerHTML = '<div class="col-12 col-md"><input type="text" name="lines[' + next + '][item]" list="itemOptions" class="form-control po-item" autocomplete="off" placeholder="Item" aria-label="Item"></div>'
            + '<div class="col-5 col-md-2"><div class="input-group"><input type="number" name="lines[' + next + '][qty]" min="0" step="any" inputmode="decimal" class="form-control text-end po-qty" placeholder="Qty" aria-label="Quantity ordered"><span class="input-group-text po-line-unit px-1 justify-content-center small">–</span></div></div>'
            + '<div class="col col-md-2"><input type="number" name="lines[' + next + '][price]" min="0" step="0.01" inputmode="decimal" class="form-control text-end po-price" placeholder="Unit price" aria-label="Unit price in pesos"></div>'
            + '<div class="col-12 col-md-2 order-last order-md-0 text-end po-amount small fw-semibold">0.00</div>'
            + '<div class="col-auto"><button type="button" class="btn btn-outline-danger remove-line" aria-label="Remove line"><i class="bi bi-x-lg"></i></button></div>';
        box.appendChild(row);
        next++;
        row.querySelector('input').focus();
    });
    box.addEventListener('click', function (e) {
        const btn = e.target.closest('.remove-line');
        if (!btn) return;
        if (box.querySelectorAll('.po-line').length > 1) { btn.closest('.po-line').remove(); }
        else { btn.closest('.po-line').querySelectorAll('input').forEach(function (i) { i.value = ''; }); }
        recalc();
    });
    box.addEventListener('input', recalc);

    // Fill supplier contact and address from the supplier list (you can still change them).
    const sup = document.getElementById('supplier_id');
    sup.addEventListener('change', function () {
        const o = sup.selectedOptions[0];
        if (!o) return;
        [['supplier_contact_person', 'contact'], ['supplier_contact_mobile', 'phone'], ['supplier_address', 'address']].forEach(function (p) {
            const el = document.getElementById(p[0]);
            if (o.dataset[p[1]]) el.value = o.dataset[p[1]];
        });
    });
    recalc();
})();
</script>
@endpush
