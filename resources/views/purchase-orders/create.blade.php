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
    .po-scan { border: 1px dashed #082B51; border-radius: .5rem; background: #f5f2ea; padding: .85rem 1rem; margin-bottom: 1rem; }
    .po-scan .btn { min-height: 44px; }
    .po-filled { background-color: #fff6d6 !important; border-color: #F6B719 !important; }
    .po-readas { font-size: .75rem; color: var(--bs-secondary-color); }

    /* Two steps: PO details, then Items. Without JavaScript both show, one after the other. */
    .po-steps { display: none; gap: .5rem; margin-bottom: 1rem; }
    .po-js .po-steps { display: flex; }
    .po-step-pill { display: flex; align-items: center; gap: .5rem; flex: 1; padding: .55rem .8rem; border-radius: .5rem; background: #EEF1F5; color: #5b6573; font-size: .85rem; font-weight: 600; border: 0; text-align: left; }
    .po-step-pill .po-step-num { display: inline-flex; align-items: center; justify-content: center; width: 1.6rem; height: 1.6rem; border-radius: 50%; background: #fff; color: #082B51; font-weight: 700; flex-shrink: 0; }
    .po-step-pill.is-current { background: #082B51; color: #fff; }
    .po-step-pill.is-current .po-step-num { background: #F6B719; color: #082B51; }
    .po-js .po-step-panel { display: none; }
    .po-js .po-step-panel.is-current { display: block; }
    .po-step-panel + .po-step-panel { border-top: 1px solid var(--bs-border-color); margin-top: 1.25rem; padding-top: 1.25rem; }
    .po-js .po-step-panel + .po-step-panel { border-top: 0; margin-top: 0; padding-top: 0; }
    .po-summary { display: none; background: #f5f2ea; border-radius: .5rem; padding: .6rem .9rem; margin-bottom: 1rem; }
    .po-js .po-summary { display: flex; }
    .po-step-nav, .po-back { display: none !important; }
    .po-js .po-step-nav { display: flex !important; }
    .po-js .po-back { display: inline-block !important; }
    .po-scanbar { display: flex; flex-wrap: wrap; gap: .5rem; align-items: center; margin-bottom: .75rem; }
    .po-scanbar .btn { min-height: 44px; }
    .po-line.po-flash { animation: poFlash 1.2s ease; border-radius: .5rem; }
    @keyframes poFlash { 0% { background: #fff1c2; } 100% { background: transparent; } }
    .po-qr-video { width: 100%; max-height: 50vh; border-radius: .5rem; background: #000; object-fit: cover; }
    @media (prefers-reduced-motion: reduce) { .po-line.po-flash { animation: none; } }
</style>
@endpush

@section('content')
    @php $req = '<span class="po-req" aria-hidden="true">*</span>'; @endphp
    <div class="asvi-page-context mb-2"><a href="{{ route('purchase-orders.index') }}">Purchase Orders</a> &rsaquo; New</div>

    <form method="POST" action="{{ route('purchase-orders.store') }}" class="asvi-card p-3" id="poForm" data-unsaved-guard @if($errors->any()) data-unsaved-start-dirty @endif>
        @csrf
        @php
            // After a failed save, open the step that holds the first problem.
            $headerError = collect($errors->keys())->contains(fn ($k) => ! str_starts_with($k, 'lines'));
            $startStep = $errors->any() && ! $headerError ? 2 : 1;
        @endphp
        <div class="po-steps" role="tablist" aria-label="Steps">
            <button type="button" class="po-step-pill" data-go-step="1" role="tab"><span class="po-step-num">1</span>PO details</button>
            <button type="button" class="po-step-pill" data-go-step="2" role="tab"><span class="po-step-num">2</span>Items</button>
        </div>

        <div class="po-step-panel" data-step="1">
        {{-- Fill from a photo or file (nothing is saved until Save PO is pressed) --}}
        <div class="po-scan" id="poScan">
            <div class="d-flex flex-wrap align-items-center gap-2">
                <div class="me-auto min-w-0">
                    <div class="fw-semibold"><i class="bi bi-magic me-1"></i>Fill in from the PO</div>
                    <div class="small text-muted">Take a photo of the paper PO or upload a PDF/photo. The details are filled in for you to check.</div>
                </div>
                @if($scanEnabled)
                    <label class="btn btn-asvi-primary mb-0 flex-fill flex-md-grow-0" for="scanCamera"><i class="bi bi-camera me-1"></i>Take photo</label>
                    <label class="btn btn-outline-secondary mb-0 flex-fill flex-md-grow-0" for="scanFile"><i class="bi bi-upload me-1"></i>Upload file</label>
                    <input type="file" id="scanCamera" accept="image/*" capture="environment" class="d-none">
                    <input type="file" id="scanFile" accept="image/jpeg,image/png,image/webp,application/pdf" class="d-none">
                @else
                    <span class="small text-muted">Not set up yet: the admin needs to add a reading key (GEMINI_API_KEY or ANTHROPIC_API_KEY) to the app settings.</span>
                @endif
            </div>
            <div id="scanStatus" class="small mt-2 d-none" role="status" aria-live="polite"></div>
        </div>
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

        {{-- 4. Approval --}}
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

            <div class="justify-content-end gap-2 mt-3 po-step-nav">
                <a href="{{ route('purchase-orders.index') }}" class="btn btn-outline-secondary flex-fill flex-md-grow-0">Cancel</a>
                <button type="button" class="btn btn-asvi-primary flex-fill flex-md-grow-0" data-go-step="2">Next: Add items<i class="bi bi-arrow-right ms-1"></i></button>
            </div>
        </div>

        {{-- Step 2: Items --}}
        <div class="po-step-panel" data-step="2">
        <div class="po-summary flex-wrap align-items-center gap-2">
            <div class="me-auto min-w-0 small">
                <span class="text-muted">PO No.</span> <b id="sumPo">–</b>
                <span class="text-muted ms-2">Supplier</span> <b id="sumSupplier">–</b>
            </div>
            <button type="button" class="btn btn-sm btn-link p-0" data-go-step="1"><i class="bi bi-pencil me-1"></i>Edit details</button>
        </div>
        <div class="po-section">
            <div class="po-section-title">Items {!! $req !!}</div>
            <div class="po-scanbar">
                <button type="button" class="btn btn-asvi-primary" id="openQr" data-bs-toggle="modal" data-bs-target="#poQrModal"><i class="bi bi-qr-code-scan me-1"></i>Scan QR</button>
                <span class="small text-muted me-auto">Scan an item's QR label to add it, or type the code or name below. A USB scanner works too. Each line stays editable: change the item, the quantity, or remove it.</span>
                <button type="button" class="btn btn-outline-secondary" id="poUndoScan" disabled><i class="bi bi-arrow-counterclockwise me-1"></i>Undo last scan</button>
                <span data-asvi-sound-toggle></span>
            </div>
            <datalist id="itemOptions">
                @foreach($items as $item)
                    <option value="{{ $item->sku }} | {{ $item->name }}" data-unit="{{ $item->unit }}"></option>
                @endforeach
            </datalist>
            <div id="qrToast" class="small mb-2" role="status" aria-live="polite"></div>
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

        <div class="d-flex justify-content-end gap-2 mt-3">
            <button type="button" class="btn btn-outline-secondary flex-fill flex-md-grow-0 po-back" data-go-step="1"><i class="bi bi-arrow-left me-1"></i>Back</button>
            <button type="submit" class="btn btn-asvi-primary flex-fill flex-md-grow-0" id="savePo">Save PO</button>
        </div>
        </div>
    </form>

    {{-- Scan an item's QR label (camera, USB scanner or typing) --}}
    <div class="modal fade" id="poQrModal" tabindex="-1" aria-labelledby="poQrModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-fullscreen-sm-down">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title fs-6 fw-bold" id="poQrModalLabel">Scan item QR code</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <video id="poQrVideo" class="po-qr-video d-none mb-2" playsinline muted></video>
                    <div id="poQrNote" class="small text-muted mb-2"></div>
                    <label class="btn btn-outline-primary w-100 mb-3" for="poQrPhoto" style="min-height: 44px;">
                        <i class="bi bi-camera me-1"></i>Take a photo of the label
                    </label>
                    <input type="file" id="poQrPhoto" accept="image/*" capture="environment" class="d-none">
                    <label for="poQrInput" class="form-label small fw-semibold">Or scan with a handheld scanner / type the code</label>
                    <div class="input-group">
                        <input type="text" id="poQrInput" class="form-control" placeholder="ASVI-QR-…" autocomplete="off">
                        <button class="btn btn-outline-secondary" type="button" id="poQrGo">Add</button>
                    </div>
                    <div id="poQrResult" class="small mt-2" role="status" aria-live="polite"></div>
                </div>
                <div class="modal-footer">
                    <span class="me-auto" data-asvi-sound-toggle></span>
                    <button type="button" class="btn btn-outline-secondary" id="poUndoScanModal" disabled><i class="bi bi-arrow-counterclockwise me-1"></i>Undo last scan</button>
                    <button type="button" class="btn btn-asvi-primary" data-bs-dismiss="modal">Done</button>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script src="{{ asset('vendor/jsqr/jsQR.js') }}"></script>
<script src="{{ asset('js/asvi-qr-scanner.js') }}"></script>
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

    // ---- Fill in from a photo or file ----
    const scanUrl = @json(route('purchase-orders.scan'));
    const statusBox = document.getElementById('scanStatus');
    const esc = function (t) { const d = document.createElement('div'); d.textContent = t; return d.innerHTML; };
    function setStatus(html, cls) {
        statusBox.className = 'small mt-2 ' + (cls || '');
        statusBox.innerHTML = html;
    }
    function mark(el) { el.classList.add('po-filled'); el.addEventListener('input', function () { el.classList.remove('po-filled'); }, { once: true }); }
    // Lines someone already filled in are kept; only empty rows make way for the lines read from the PO.
    function setLines(lines) {
        Array.prototype.slice.call(box.children).forEach(function (row) {
            const used = Array.prototype.some.call(row.querySelectorAll('.po-item, .po-qty, .po-price'), function (i) { return i.value.trim() !== ''; });
            if (!used) row.remove();
        });
        lines.forEach(function (l) {
            document.getElementById('addLine').click();
            const row = box.lastElementChild;
            const item = row.querySelector('.po-item'), qty = row.querySelector('.po-qty'), price = row.querySelector('.po-price');
            if (l.item) { item.value = l.item; mark(item); } else { item.classList.add('is-invalid'); item.placeholder = 'Pick the item'; item.addEventListener('input', function () { item.classList.remove('is-invalid'); }, { once: true }); }
            if (l.qty) { qty.value = l.qty; mark(qty); }
            if (l.price) { price.value = l.price; mark(price); }
            const note = document.createElement('div');
            note.className = 'col-12 po-readas mt-0';
            note.textContent = 'On the PO: ' + l.read_as;
            row.appendChild(note);
        });
        if (!lines.length) document.getElementById('addLine').click();
        recalc();
    }
    async function scan(file) {
        if (!file) return;
        document.querySelectorAll('#poScan label.btn').forEach(function (b) { b.classList.add('disabled'); });
        setStatus('<span class="spinner-border spinner-border-sm me-2"></span>Reading the PO… this takes about 20–60 seconds.', 'text-muted');
        const fd = new FormData();
        fd.append('document', file);
        try {
            const res = await fetch(scanUrl, { method: 'POST', body: fd, headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]').content, 'Accept': 'application/json' } });
            const data = await res.json().catch(function () { return {}; });
            if (!res.ok) {
                const msg = data.message || (data.errors && Object.values(data.errors)[0][0]) || 'The file could not be read.';
                setStatus('<i class="bi bi-exclamation-triangle me-1"></i>' + esc(msg), 'text-danger');
                return;
            }
            // Fill only boxes that are still empty (or untouched); what someone already typed is kept.
            const touched = function (el) {
                if (el.tagName === 'SELECT') return el.value !== '' && !(el.options[el.selectedIndex] || {}).defaultSelected;
                return el.value.trim() !== '' && el.value !== el.defaultValue;
            };
            let count = 0;
            const kept = [];
            const typed = {};
            Object.keys(data.fields || {}).forEach(function (id) { const el = document.getElementById(id); typed[id] = !!el && touched(el); });
            Object.entries(data.fields || {}).forEach(function (kv) {
                const el = document.getElementById(kv[0]);
                if (!el) return;
                if (typed[kv[0]]) { if (String(el.value) !== String(kv[1])) kept.push(kv[0]); return; }
                el.value = kv[1];
                if (kv[0] === 'supplier_id') {
                    el.dispatchEvent(new Event('change'));
                    Object.entries(data.fields).forEach(function (f) { const e2 = document.getElementById(f[0]); if (e2 && f[0].indexOf('supplier_') === 0 && f[0] !== 'supplier_id' && !typed[f[0]]) e2.value = f[1]; });
                }
                mark(el);
                count++;
            });
            if (kept.length) {
                data.notes = (data.notes || []).concat(['Kept what you had already typed in ' + kept.length + ' box' + (kept.length === 1 ? '' : 'es') + ' (' + kept.map(function (id) { const l = document.querySelector('label[for="' + id + '"]'); return l ? l.textContent.replace(/\s+/g, ' ').replace(/\s*\*\s*$/, '').trim() : id; }).join(', ') + '). Compare them with the PO.']);
            }
            if ((data.lines || []).length) setLines(data.lines);
            let html = '<i class="bi bi-check-circle-fill text-success me-1"></i><b>Filled ' + count + ' field' + (count === 1 ? '' : 's') + ' and ' + (data.lines || []).length + ' item line' + ((data.lines || []).length === 1 ? '' : 's') + '.</b> Check every highlighted box against the paper PO, fill in anything still blank, then press Next to check the items and save.';
            if ((data.notes || []).length) html += '<ul class="mb-0 mt-1 ps-3 text-body">' + data.notes.map(function (n) { return '<li>' + esc(n) + '</li>'; }).join('') + '</ul>';
            setStatus(html, '');
        } catch (e) {
            setStatus('<i class="bi bi-exclamation-triangle me-1"></i>Could not reach the app. Check the connection and try again.', 'text-danger');
        } finally {
            document.querySelectorAll('#poScan label.btn').forEach(function (b) { b.classList.remove('disabled'); });
            ['scanCamera', 'scanFile'].forEach(function (id) { const i = document.getElementById(id); if (i) i.value = ''; });
        }
    }
    ['scanCamera', 'scanFile'].forEach(function (id) {
        const input = document.getElementById(id);
        if (input) input.addEventListener('change', function () { scan(input.files[0]); });
    });

    // ---- Two steps: PO details, then Items (one form, so nothing is lost) ----
    const form = document.getElementById('poForm');
    const panels = form.querySelectorAll('.po-step-panel');
    let step = {{ $startStep }};
    form.classList.add('po-js');

    function stepOneValid(report) {
        const fields = panels[0].querySelectorAll('input, select, textarea');
        for (const f of fields) {
            if (!f.checkValidity()) {
                if (report) { showStep(1); f.reportValidity(); f.focus(); }
                return false;
            }
        }
        return true;
    }
    function showStep(n, scroll) {
        step = n;
        panels.forEach(function (p) { p.classList.toggle('is-current', p.dataset.step === String(n)); });
        form.querySelectorAll('.po-step-pill').forEach(function (b) {
            const on = b.dataset.goStep === String(n);
            b.classList.toggle('is-current', on);
            b.setAttribute('aria-selected', on ? 'true' : 'false');
        });
        if (n === 2) {
            document.getElementById('sumPo').textContent = document.getElementById('po_number').value || '–';
            const o = sup.selectedOptions[0];
            document.getElementById('sumSupplier').textContent = o && o.value ? o.textContent : '–';
        }
        if (scroll !== false) form.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
    form.addEventListener('click', function (e) {
        const b = e.target.closest('[data-go-step]');
        if (!b) return;
        const n = parseInt(b.dataset.goStep, 10);
        if (n === 2 && !stepOneValid(true)) return;
        showStep(n);
    });
    // Saving with a missing detail: go back to step 1 and point at it.
    document.getElementById('savePo').addEventListener('click', function (e) {
        if (!stepOneValid(true)) e.preventDefault();
    });
    showStep(step, false);
    @if($errors->any())
        const firstBad = panels[step - 1].querySelector('.is-invalid');
        if (firstBad) firstBad.focus();
    @endif

    // ---- Scan an item's QR label into the item lines ----
    window.AsviQrLookupUrl = @json(route('qr.lookup'));
    const qrModal = document.getElementById('poQrModal');
    const qrInput = document.getElementById('poQrInput');
    const qrResult = document.getElementById('poQrResult');
    const qrVideo = document.getElementById('poQrVideo');
    const qrNote = document.getElementById('poQrNote');
    const toast = document.getElementById('qrToast');
    let cam = null;

    function addScannedItem(item) {
        const label = item.sku + ' | ' + item.name;
        units[label] = item.unit || '';
        const rows = Array.from(box.querySelectorAll('.po-line'));
        let row = rows.find(function (r) {
            const v = r.querySelector('.po-item').value.trim();
            return v === item.sku || v.indexOf(item.sku + ' |') === 0;
        });
        let added = false;
        if (!row) {
            row = rows.find(function (r) { return r.querySelector('.po-item').value.trim() === ''; });
            if (!row) { document.getElementById('addLine').click(); row = box.lastElementChild; }
            row.querySelector('.po-item').value = label;
            row.querySelector('.po-item').classList.remove('is-invalid');
            added = true;
        }
        recalc();
        row.classList.remove('po-flash'); void row.offsetWidth; row.classList.add('po-flash');
        return { row: row, added: added, label: label };
    }

    // Scans are handled one after another, so a fast USB scanner never loses one.
    let queue = Promise.resolve();
    function handleCode(raw) { queue = queue.then(function () { return handleOne(raw); }).catch(function () {}); return queue; }
    async function handleOne(raw) {
        const code = String(raw || '').trim();
        if (!code) return;
        qrResult.className = 'small mt-2 text-muted';
        qrResult.textContent = 'Looking up ' + code + '…';
        const res = await AsviQr.lookup(code);
        if (!res.ok || !res.data.item) {
            qrResult.className = 'small mt-2 text-danger';
            qrResult.textContent = (res.data && res.data.message) || 'That code could not be read.';
            AsviQr.feedback('error', qrResult.textContent);
            return;
        }
        const r = addScannedItem(res.data.item);
        if (r.added) { scanned.push(r.row); paintUndo(); }
        if (window.AsviUnsaved) AsviUnsaved.markDirty(form);
        const msg = (r.added ? 'Added ' : 'Already on the list: ') + r.label + (res.data.item.is_active ? '' : ' (inactive item)');
        AsviQr.feedback(r.added ? 'ok' : 'duplicate', (r.added ? 'Added: ' : 'Already scanned: ') + r.label);
        qrResult.className = 'small mt-2 text-success';
        qrResult.innerHTML = '<i class="bi bi-check-circle-fill me-1"></i>' + esc(msg) + '. Scan the next one, or press Done.';
        toast.className = 'small mb-2 text-success';
        toast.innerHTML = '<i class="bi bi-check-circle-fill me-1"></i>' + esc(msg) + '. Enter the quantity and unit price.';
        if (!qrModal.classList.contains('show')) r.row.querySelector('.po-qty').focus();
        else qrModal.dataset.focusRow = Array.from(box.children).indexOf(r.row);
    }

    // ---- Undo last scan: takes off the line the last scan added (newest first) ----
    const scanned = [];
    const undoBtns = [document.getElementById('poUndoScan'), document.getElementById('poUndoScanModal')];
    function paintUndo() {
        for (let i = scanned.length - 1; i >= 0; i--) { if (!box.contains(scanned[i])) scanned.splice(i, 1); }
        undoBtns.forEach(function (b) { b.disabled = scanned.length === 0; });
    }
    undoBtns.forEach(function (b) {
        b.addEventListener('click', function () {
            paintUndo();
            const row = scanned.pop();
            if (!row) return;
            const label = row.querySelector('.po-item').value;
            if (box.querySelectorAll('.po-line').length > 1) row.remove();
            else row.querySelectorAll('input').forEach(function (i) { i.value = ''; });
            recalc();
            paintUndo();
            const msg = 'Undid the scan of ' + label;
            qrResult.className = 'small mt-2 text-muted'; qrResult.textContent = msg + '.';
            toast.className = 'small mb-2 text-muted'; toast.textContent = msg + '.';
            AsviQr.feedback('duplicate', 'Undone: ' + label);
        });
    });
    box.addEventListener('click', function (e) { if (e.target.closest('.remove-line')) setTimeout(paintUndo, 0); });

    const photoLabel = document.querySelector('label[for="poQrPhoto"]');
    if (window.AsviQr) {
        AsviQr.photoInput(document.getElementById('poQrPhoto'), {
            onCode: handleCode,
            onStatus: function (t, kind) { qrResult.className = 'small mt-2 ' + (kind === 'error' ? 'text-danger' : 'text-muted'); qrResult.textContent = t; },
        });
        // No live camera on this address (e.g. a phone on http://): the photo button becomes the main action.
        if (!AsviQr.canUseLiveCamera()) { photoLabel.classList.replace('btn-outline-primary', 'btn-asvi-primary'); }
    }

    document.getElementById('poQrGo').addEventListener('click', function () { handleCode(qrInput.value); qrInput.value = ''; qrInput.focus(); });
    qrInput.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); document.getElementById('poQrGo').click(); } });

    qrModal.addEventListener('shown.bs.modal', async function () {
        qrResult.textContent = ''; qrModal.dataset.focusRow = '';
        qrInput.focus();
        if (!window.AsviQr) { qrNote.textContent = 'The camera scanner is not available. Use a handheld scanner or type the code.'; return; }
        if (!AsviQr.canUseLiveCamera()) { qrNote.textContent = 'The live camera only works on https:// or on this computer. Press "Take a photo of the label": your phone\'s camera opens, and the code is read from the photo.'; return; }
        cam = cam || AsviQr.camera({ video: qrVideo, onCode: handleCode, onStatus: function (t, kind) {
            qrNote.textContent = kind === 'error'
                ? 'The live camera is not available here. Press "Take a photo of the label" instead, or use a USB scanner / type the code.'
                : String(t).replace('press Start Scanner again', 'open Scan QR again');
        } });
        const ok = await cam.start();
        qrVideo.classList.toggle('d-none', !ok);
    });
    qrModal.addEventListener('hidden.bs.modal', function () {
        if (cam) cam.stop();
        qrVideo.classList.add('d-none');
        const i = parseInt(qrModal.dataset.focusRow, 10);
        if (!isNaN(i) && box.children[i]) setTimeout(function () { box.children[i].querySelector('.po-qty').focus(); }, 0);
    });

    // A USB scanner typing on the Items step (when no box has focus) adds the item straight away.
    if (window.AsviQr) {
        AsviQr.keyboardWedge(function (code) {
            if (step === 2 && !qrModal.classList.contains('show')) handleCode(code);
        });
    }
})();
</script>
@endpush
