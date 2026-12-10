@extends('layouts.app')

@section('title', 'Receive Stock')
@section('page-title', 'Receive Stock')
@section('page-subtitle', 'Incoming supplier deliveries and opening balances')

@section('content')
    <div class="asvi-page-header">
        <div>
            <div class="asvi-page-context">Main Store &rsaquo; Receiving</div>
            <h2 class="h1 mb-0">Receive Stock</h2>
        </div>

        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#openingBalanceModal">
                Opening balance
            </button>
            <button type="button" class="btn btn-sm btn-asvi-primary" data-bs-toggle="modal" data-bs-target="#receiveDeliveryModal">
                <i class="bi bi-plus-lg me-1"></i>Receive stock
            </button>
        </div>
    </div>

    {{-- Last Receipts Compact List --}}
    <div class="asvi-card">
        <div class="px-3 py-2 border-bottom d-flex justify-content-between align-items-center">
            <span class="fw-bold small">Last receipts</span>
            <span class="small text-muted">{{ $recentReceipts->count() }} recent</span>
        </div>

        @if($recentReceipts->isEmpty())
            <div class="p-4 text-center small text-muted">No receipts posted yet.</div>
        @else
            <div class="table-responsive">
                <table class="table asvi-table align-middle">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>DR / Ref</th>
                            <th>Supplier</th>
                            <th class="text-end">Items</th>
                            <th>Type</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($recentReceipts as $receipt)
                            @php
                                $receiptPayload = [
                                    'dr_number' => $receipt->is_opening_balance ? 'OPENING-BALANCE' : ($receipt->dr_number ?? '—'),
                                    'date' => $receipt->received_date?->format('M j, Y') ?? '—',
                                    'supplier' => $receipt->supplier->name ?? ($receipt->is_opening_balance ? 'Opening Balance' : '—'),
                                    'project' => $receipt->project?->name,
                                    'is_direct' => (bool) $receipt->is_direct_purchase,
                                    'recorded_by' => $receipt->user->name ?? 'System',
                                    'remarks' => $receipt->remarks ?? '—',
                                    'lines' => $receipt->stockTransactions->map(fn ($tx) => [
                                        'sku' => $tx->item->sku ?? '—',
                                        'name' => $tx->item->name ?? 'Item',
                                        'unit' => $tx->item->unit ?? '',
                                        'qty' => \App\Models\Item::formatQuantity($tx->quantity, $tx->item?->unit),
                                        'unit_cost' => $tx->unit_cost !== null ? '₱'.number_format((float) $tx->unit_cost, 2) : '—',
                                    ])->values()->all(),
                                ];
                            @endphp
                            <tr>
                                <td class="text-nowrap">{{ $receipt->received_date?->format('M j, Y') }}</td>
                                <td class="font-monospace fw-semibold">{{ $receipt->is_opening_balance ? 'OPENING' : ($receipt->dr_number ?? '—') }}</td>
                                <td>{{ $receipt->supplier->name ?? '—' }}</td>
                                <td class="asvi-num">{{ $receipt->stockTransactions->count() }}</td>
                                <td>
                                    @if($receipt->is_opening_balance)
                                        <span class="asvi-status"><span class="asvi-dot asvi-dot-muted"></span>Opening</span>
                                    @elseif($receipt->is_direct_purchase)
                                        <span class="asvi-status text-primary"><span class="asvi-dot asvi-dot-info"></span>Direct purchase</span>
                                    @else
                                        <span class="asvi-status text-success"><span class="asvi-dot asvi-dot-success"></span>Store receipt</span>
                                    @endif
                                </td>
                                <td class="text-end">
                                    <button type="button"
                                            class="btn btn-sm btn-outline-secondary py-0 px-2 view-receipt-btn"
                                            data-bs-toggle="modal"
                                            data-bs-target="#viewReceiptModal"
                                            data-receipt='@json($receiptPayload)'>
                                        View
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    {{-- Modal 1: Supplier Delivery (includes explicit Review step for Direct Purchase) --}}
    @php
        $openDelivery = old('_form_context') === 'receive_delivery' || ($tab === 'delivery' && $errors->any() && ! old('_form_context'));
        $dErr = $openDelivery;
    @endphp
    <div class="modal fade"
         id="receiveDeliveryModal"
         tabindex="-1"
         aria-labelledby="receiveDeliveryModalLabel"
         aria-hidden="true"
         @if($openDelivery) data-asvi-auto-open="true" @endif>
        <div class="modal-dialog modal-dialog-centered modal-fullscreen-sm-down modal-xl modal-dialog-scrollable">
            <div class="modal-content overflow-hidden">
                <form method="POST" action="{{ route('receive-stock.delivery.store') }}" id="receiveDeliveryForm" class="d-flex flex-column" style="max-height: inherit;" novalidate>
                    @csrf
                    <input type="hidden" name="_form_context" value="receive_delivery">

                    <div class="modal-header bg-white border-bottom px-4 py-3">
                        <div class="d-flex flex-wrap align-items-baseline justify-content-between gap-2 w-100 pe-2">
                            <h5 class="modal-title fw-bold mb-0" id="receiveDeliveryModalLabel" style="color: var(--asvi-navy); font-size: 1rem;">
                                Receive Supplier Delivery
                            </h5>
                            <span class="small text-muted">Unique DR per supplier &middot; today or past date</span>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>

                    <div class="modal-body px-4 py-3" style="overflow-y: auto;">
                        <div id="deliveryStepEdit">

        <div class="row g-3 mb-3">
            <div class="col-12 col-md-4">
                <label for="supplier_id" class="form-label">Supplier <span class="text-danger">*</span></label>
                <select id="supplier_id" name="supplier_id" class="form-select form-select-sm {{ $dErr && $errors->has('supplier_id') ? 'is-invalid' : '' }}" required>
                    <option value="">Choose supplier...</option>
                    @foreach($suppliers as $supplier)
                        <option value="{{ $supplier->id }}" {{ $dErr && (string) old('supplier_id') === (string) $supplier->id ? 'selected' : '' }}>
                            {{ $supplier->name }}
                        </option>
                    @endforeach
                </select>
                @if($dErr) @error('supplier_id') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
            </div>

            <div class="col-12 col-md-4">
                <label for="dr_number" class="form-label">DR / Invoice no. <span class="text-danger">*</span></label>
                <input type="text"
                       id="dr_number"
                       name="dr_number"
                       value="{{ $dErr ? old('dr_number') : '' }}"
                       class="form-control form-control-sm {{ $dErr && $errors->has('dr_number') ? 'is-invalid' : '' }}"
                       placeholder="e.g. DR-10234"
                       required>
                @if($dErr) @error('dr_number') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
            </div>

            <div class="col-12 col-md-4">
                <label for="received_date" class="form-label">Date received <span class="text-danger">*</span></label>
                <input type="date"
                       id="received_date"
                       name="received_date"
                       max="{{ now()->toDateString() }}"
                       value="{{ $dErr ? old('received_date', now()->toDateString()) : now()->toDateString() }}"
                       class="form-control form-control-sm {{ $dErr && $errors->has('received_date') ? 'is-invalid' : '' }}"
                       required>
                @if($dErr) @error('received_date') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
            </div>
        </div>

        <div class="border rounded p-3 mb-3" style="background-color: var(--asvi-surface-muted);">
            <input type="hidden" name="is_direct_purchase" value="0">
            <div class="form-check">
                <input class="form-check-input"
                       type="checkbox"
                       id="is_direct_purchase"
                       name="is_direct_purchase"
                       value="1"
                       {{ $dErr && old('is_direct_purchase') ? 'checked' : '' }}>
                <label class="form-check-label fw-semibold small" for="is_direct_purchase">
                    Bought for a specific project (Direct purchase — receive and issue in one step)
                </label>
            </div>

            <div class="row g-2 mt-2 {{ $dErr && old('is_direct_purchase') ? '' : 'd-none' }}" id="directPurchaseFields">
                <div class="col-12 col-md-6">
                    <label for="project_id" class="form-label">Project <span class="text-danger">*</span></label>
                    <select id="project_id" name="project_id" class="form-select form-select-sm {{ $dErr && $errors->has('project_id') ? 'is-invalid' : '' }}">
                        <option value="">Select project...</option>
                        @foreach($projects as $project)
                            <option value="{{ $project->id }}" {{ $dErr && (string) old('project_id') === (string) $project->id ? 'selected' : '' }}>
                                {{ $project->name }} ({{ $project->code }})
                            </option>
                        @endforeach
                    </select>
                    @if($dErr) @error('project_id') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
                </div>

                <div class="col-12 col-md-6">
                    <label for="released_to_user_id" class="form-label">Crew Lead Receiving</label>
                    <select id="released_to_user_id" name="released_to_user_id" class="form-select form-select-sm">
                        <option value="">Optional...</option>
                        @foreach($crewLeads as $crewLead)
                            <option value="{{ $crewLead->id }}" {{ $dErr && (string) old('released_to_user_id') === (string) $crewLead->id ? 'selected' : '' }}>
                                {{ $crewLead->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>

        <div class="asvi-line-builder" data-line-container="delivery">
            <div class="row g-2 small fw-semibold text-muted mb-1 d-none d-md-flex">
                <div class="col-md-5">ITEM <span class="text-danger">*</span></div>
                <div class="col-md-2">QTY <span class="text-danger">*</span></div>
                <div class="col-md-1 text-center">UNIT</div>
                <div class="col-md-3">UNIT COST (&#8369;)</div>
                <div class="col-md-1"></div>
            </div>

            <div class="line-rows" id="deliveryLineRows">
                @php
                    $oldLines = $dErr ? old('lines', [['item_id' => '', 'quantity' => '', 'unit_cost' => '']]) : [['item_id' => '', 'quantity' => '', 'unit_cost' => '']];
                @endphp
                @foreach($oldLines as $idx => $oldLine)
                    @php
                        $matchedItem = ! empty($oldLine['item_id']) ? $items->firstWhere('id', (int) $oldLine['item_id']) : null;
                    @endphp
                    <div class="row g-2 align-items-start mb-2 line-row">
                        <div class="col-12 col-md-5 position-relative">
                            <input type="hidden" name="lines[{{ $idx }}][item_id]" value="{{ $oldLine['item_id'] ?? '' }}" class="line-item-id">
                            <input type="text"
                                   class="form-control form-control-sm line-item-search {{ $dErr && $errors->has("lines.{$idx}.item_id") ? 'is-invalid' : '' }}"
                                   value="{{ $matchedItem ? "[{$matchedItem->sku}] {$matchedItem->name}" : '' }}"
                                   placeholder="Type item name or code..."
                                   autocomplete="off">
                            <div class="list-group position-absolute w-100 shadow-sm z-3 d-none line-autocomplete" style="max-height: 200px; overflow-y: auto;"></div>
                            @if($dErr) @error("lines.{$idx}.item_id") <div class="invalid-feedback d-block">{{ $message }}</div> @enderror @endif
                        </div>
                        <div class="col-5 col-md-2">
                            <input type="number"
                                   name="lines[{{ $idx }}][quantity]"
                                   value="{{ $oldLine['quantity'] ?? '' }}"
                                   min="0.01"
                                   step="{{ $matchedItem && \App\Models\Item::allowsDecimals($matchedItem->unit) ? '0.01' : '1' }}"
                                   class="form-control form-control-sm line-qty {{ $dErr && $errors->has("lines.{$idx}.quantity") ? 'is-invalid' : '' }}"
                                   placeholder="Qty"
                                   required>
                            @if($dErr) @error("lines.{$idx}.quantity") <div class="invalid-feedback d-block">{{ $message }}</div> @enderror @endif
                        </div>
                        <div class="col-3 col-md-1 pt-1 text-center small font-monospace line-unit">
                            {{ $matchedItem->unit ?? '—' }}
                        </div>
                        <div class="col-4 col-md-3">
                            <input type="number"
                                   name="lines[{{ $idx }}][unit_cost]"
                                   value="{{ $oldLine['unit_cost'] ?? '' }}"
                                   min="0"
                                   step="0.01"
                                   class="form-control form-control-sm"
                                   placeholder="Optional &#8369;">
                        </div>
                        <div class="col-12 col-md-1 text-end">
                            <button type="button" class="btn btn-sm btn-outline-secondary remove-line-btn" title="Remove row">
                                <i class="bi bi-x-lg"></i>
                            </button>
                        </div>
                    </div>
                @endforeach
            </div>

            <button type="button" class="btn btn-sm btn-outline-secondary mt-1 add-line-btn">
                <i class="bi bi-plus-lg me-1"></i>Add another item
            </button>
            <button type="button" class="btn btn-sm btn-outline-secondary mt-1 ms-1" id="drQrToggle" aria-expanded="false" aria-controls="drQrPanel">
                <i class="bi bi-qr-code-scan me-1"></i>Scan QR
            </button>
            @include('qr._line-scanner')
        </div>

                            <div class="mt-3">
                                <label for="remarks" class="form-label">Remarks</label>
                                <input type="text"
                                       id="remarks"
                                       name="remarks"
                                       value="{{ $dErr ? old('remarks') : '' }}"
                                       class="form-control form-control-sm"
                                       placeholder="Short or over delivery, damaged boxes...">
                            </div>
                        </div>

                        <div id="deliveryStepReview" class="d-none">
                            <div class="small fw-bold mb-2" style="color: var(--asvi-navy);">Review Direct Purchase Before Posting</div>
                            <div class="alert alert-info small py-2 mb-3">
                                Direct purchase posts both the <strong>Supplier Receipt</strong> (receive) and an automatic <strong>Delivery Receipt</strong> (issue to site) inside one atomic transaction with zero net store stock change.
                            </div>
                            <div class="row g-2 small mb-3 border rounded p-2" style="background-color: var(--asvi-surface-muted);">
                                <div class="col-12 col-md-4"><span class="text-muted">Supplier:</span> <strong id="revDelSupplier">—</strong></div>
                                <div class="col-6 col-md-4"><span class="text-muted">Supplier DR:</span> <strong id="revDelDr">—</strong></div>
                                <div class="col-6 col-md-4"><span class="text-muted">Date:</span> <strong id="revDelDate">—</strong></div>
                                <div class="col-12 col-md-6"><span class="text-muted">Project (Issued To):</span> <strong id="revDelProject">—</strong></div>
                                <div class="col-12 col-md-6"><span class="text-muted">Crew Lead:</span> <strong id="revDelCrew">—</strong></div>
                                <div class="col-12 text-muted" id="revDelRemarks"></div>
                            </div>
                            <div class="table-responsive">
                                <table class="table asvi-table table-bordered mb-0">
                                    <thead>
                                        <tr>
                                            <th>Item</th>
                                            <th class="asvi-num">Qty</th>
                                            <th>Unit</th>
                                            <th class="asvi-num">Unit Cost</th>
                                        </tr>
                                    </thead>
                                    <tbody id="revDelLinesBody"></tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <div class="modal-footer bg-white border-top px-4 py-2 d-flex justify-content-between align-items-center gap-2">
                        <span class="small text-muted">Decimals allowed only for m and kg.</span>
                        <div class="d-flex gap-2" id="deliveryFooterEdit">
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-sm btn-asvi-primary px-3 asvi-modal-submit" id="postReceiptDirectBtn">Post receipt</button>
                            <button type="button" class="btn btn-sm btn-asvi-primary px-3 d-none" id="openDirectReviewBtn">Review Direct Purchase</button>
                        </div>
                        <div class="d-flex gap-2 d-none" id="deliveryFooterReview">
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="backToDeliveryEditBtn">Back to Edit</button>
                            <button type="submit" class="btn btn-sm btn-asvi-primary px-3 asvi-modal-submit">Confirm &amp; Post Direct Purchase</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- Modal 2: Opening Balance --}}
    @php
        $openOpening = old('_form_context') === 'receive_opening' || ($tab === 'opening' && $errors->any() && ! old('_form_context'));
        $oErr = $openOpening;
    @endphp
    <x-form-modal id="openingBalanceModal"
                  title="Record Opening Balance"
                  hint="Initial stock without supplier DR"
                  :action="route('receive-stock.opening.store')"
                  method="POST"
                  size="xl"
                  :scrollable="true"
                  submitLabel="Post opening balance"
                  formId="openingBalanceForm"
                  :autoOpen="$openOpening"
                  footerNote="Decimals allowed only for m and kg.">
        <input type="hidden" name="_form_context" value="receive_opening">

        <div class="row g-3 mb-3">
            <div class="col-12 col-md-4">
                <label for="opening_received_date" class="form-label">As-of Date <span class="text-danger">*</span></label>
                <input type="date"
                       id="opening_received_date"
                       name="received_date"
                       max="{{ now()->toDateString() }}"
                       value="{{ $oErr ? old('received_date', now()->toDateString()) : now()->toDateString() }}"
                       class="form-control form-control-sm {{ $oErr && $errors->has('received_date') ? 'is-invalid' : '' }}"
                       required>
                @if($oErr) @error('received_date') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
            </div>
            <div class="col-12 col-md-8">
                <label for="opening_remarks" class="form-label">Remarks</label>
                <input type="text"
                       id="opening_remarks"
                       name="remarks"
                       value="{{ $oErr ? old('remarks') : '' }}"
                       class="form-control form-control-sm"
                       placeholder="e.g. Initial store count batch">
            </div>
        </div>

        <div class="asvi-line-builder" data-line-container="opening">
            <div class="row g-2 small fw-semibold text-muted mb-1 d-none d-md-flex">
                <div class="col-md-5">ITEM <span class="text-danger">*</span></div>
                <div class="col-md-2">QTY <span class="text-danger">*</span></div>
                <div class="col-md-1 text-center">UNIT</div>
                <div class="col-md-3">UNIT COST (&#8369;)</div>
                <div class="col-md-1"></div>
            </div>

            <div class="line-rows" id="openingLineRows">
                @php
                    $oldOpeningLines = $oErr ? old('lines', [['item_id' => '', 'quantity' => '', 'unit_cost' => '']]) : [['item_id' => '', 'quantity' => '', 'unit_cost' => '']];
                @endphp
                @foreach($oldOpeningLines as $idx => $oldLine)
                    @php
                        $matchedItem = ! empty($oldLine['item_id']) ? $items->firstWhere('id', (int) $oldLine['item_id']) : null;
                    @endphp
                    <div class="row g-2 align-items-start mb-2 line-row">
                        <div class="col-12 col-md-5 position-relative">
                            <input type="hidden" name="lines[{{ $idx }}][item_id]" value="{{ $oldLine['item_id'] ?? '' }}" class="line-item-id">
                            <input type="text"
                                   class="form-control form-control-sm line-item-search {{ $oErr && $errors->has("lines.{$idx}.item_id") ? 'is-invalid' : '' }}"
                                   value="{{ $matchedItem ? "[{$matchedItem->sku}] {$matchedItem->name}" : '' }}"
                                   placeholder="Type item name or code..."
                                   autocomplete="off">
                            <div class="list-group position-absolute w-100 shadow-sm z-3 d-none line-autocomplete" style="max-height: 200px; overflow-y: auto;"></div>
                            @if($oErr) @error("lines.{$idx}.item_id") <div class="invalid-feedback d-block">{{ $message }}</div> @enderror @endif
                        </div>
                        <div class="col-5 col-md-2">
                            <input type="number"
                                   name="lines[{{ $idx }}][quantity]"
                                   value="{{ $oldLine['quantity'] ?? '' }}"
                                   min="0.01"
                                   step="{{ $matchedItem && \App\Models\Item::allowsDecimals($matchedItem->unit) ? '0.01' : '1' }}"
                                   class="form-control form-control-sm line-qty {{ $oErr && $errors->has("lines.{$idx}.quantity") ? 'is-invalid' : '' }}"
                                   placeholder="Qty"
                                   required>
                            @if($oErr) @error("lines.{$idx}.quantity") <div class="invalid-feedback d-block">{{ $message }}</div> @enderror @endif
                        </div>
                        <div class="col-3 col-md-1 pt-1 text-center small font-monospace line-unit">
                            {{ $matchedItem->unit ?? '—' }}
                        </div>
                        <div class="col-4 col-md-3">
                            <input type="number"
                                   name="lines[{{ $idx }}][unit_cost]"
                                   value="{{ $oldLine['unit_cost'] ?? '' }}"
                                   min="0"
                                   step="0.01"
                                   class="form-control form-control-sm"
                                   placeholder="Optional &#8369;">
                        </div>
                        <div class="col-12 col-md-1 text-end">
                            <button type="button" class="btn btn-sm btn-outline-secondary remove-line-btn" title="Remove row">
                                <i class="bi bi-x-lg"></i>
                            </button>
                        </div>
                    </div>
                @endforeach
            </div>

            <button type="button" class="btn btn-sm btn-outline-secondary mt-1 add-line-btn">
                <i class="bi bi-plus-lg me-1"></i>Add another item
            </button>
        </div>
    </x-form-modal>

    {{-- Modal 3: View Receipt Details --}}
    <div class="modal fade" id="viewReceiptModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-fullscreen-sm-down">
            <div class="modal-content">
                <div class="modal-header bg-white border-bottom px-4 py-3">
                    <h5 class="modal-title fw-bold mb-0" id="vrTitle" style="color: var(--asvi-navy); font-size: 1rem;">Receipt Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body px-4 py-3">
                    <div class="row g-2 small mb-3">
                        <div class="col-6 col-md-3"><span class="text-muted">Date:</span> <strong id="vrDate">—</strong></div>
                        <div class="col-6 col-md-5"><span class="text-muted">Supplier:</span> <strong id="vrSupplier">—</strong></div>
                        <div class="col-12 col-md-4"><span class="text-muted">Recorded by:</span> <strong id="vrBy">—</strong></div>
                        <div class="col-12" id="vrProjectWrap"><span class="text-muted">Project (Direct):</span> <strong id="vrProject">—</strong></div>
                        <div class="col-12"><span class="text-muted">Remarks:</span> <span id="vrRemarks">—</span></div>
                    </div>
                    <div class="table-responsive">
                        <table class="table asvi-table table-bordered mb-0">
                            <thead>
                                <tr>
                                    <th>Code</th>
                                    <th>Item</th>
                                    <th class="text-end">Qty</th>
                                    <th>Unit</th>
                                    <th class="text-end">Unit Cost</th>
                                </tr>
                            </thead>
                            <tbody id="vrLines"></tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer bg-white border-top px-4 py-2">
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
@endsection

@php
    $receiveItemsJson = $items->map(fn ($i) => [
        'id' => $i->id,
        'sku' => $i->sku,
        'name' => $i->name,
        'unit' => $i->unit,
    ])->values();
@endphp

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const itemsData = @json($receiveItemsJson);
    const decimalUnits = @json(\App\Models\Item::DECIMAL_UNITS);

    document.querySelectorAll('.view-receipt-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
            const d = JSON.parse(btn.dataset.receipt || '{}');
            document.getElementById('vrTitle').textContent = `Receipt ${d.dr_number || ''}`;
            document.getElementById('vrDate').textContent = d.date || '—';
            document.getElementById('vrSupplier').textContent = d.supplier || '—';
            document.getElementById('vrBy').textContent = d.recorded_by || '—';
            document.getElementById('vrRemarks').textContent = d.remarks || '—';
            const projWrap = document.getElementById('vrProjectWrap');
            if (d.project) {
                projWrap.classList.remove('d-none');
                document.getElementById('vrProject').textContent = d.project;
            } else {
                projWrap.classList.add('d-none');
            }
            const tbody = document.getElementById('vrLines');
            tbody.innerHTML = (d.lines || []).map((line) =>
                `<tr>
                    <td class="font-monospace">${line.sku}</td>
                    <td>${line.name}</td>
                    <td class="asvi-num fw-semibold">+${line.qty}</td>
                    <td class="font-monospace">${line.unit}</td>
                    <td class="asvi-num">${line.unit_cost}</td>
                </tr>`
            ).join('');
        });
    });

    const directCheck = document.getElementById('is_direct_purchase');
    const directFields = document.getElementById('directPurchaseFields');
    const deliveryForm = document.getElementById('receiveDeliveryForm');
    const delStepEdit = document.getElementById('deliveryStepEdit');
    const delStepReview = document.getElementById('deliveryStepReview');
    const delFooterEdit = document.getElementById('deliveryFooterEdit');
    const delFooterReview = document.getElementById('deliveryFooterReview');
    const postReceiptBtn = document.getElementById('postReceiptDirectBtn');
    const openDirectReviewBtn = document.getElementById('openDirectReviewBtn');
    const backToDelEditBtn = document.getElementById('backToDeliveryEditBtn');

    const resetDeliverySteps = () => {
        if (!delStepEdit) return;
        delStepEdit.classList.remove('d-none');
        delStepReview.classList.add('d-none');
        delFooterEdit.classList.remove('d-none');
        delFooterReview.classList.add('d-none');
    };

    const syncDirect = () => {
        if (!directCheck || !directFields) return;
        const checked = directCheck.checked;
        directFields.classList.toggle('d-none', !checked);
        if (postReceiptBtn && openDirectReviewBtn) {
            postReceiptBtn.classList.toggle('d-none', checked);
            openDirectReviewBtn.classList.toggle('d-none', !checked);
        }
        if (!checked) resetDeliverySteps();
    };

    const showDirectReview = () => {
        if (!deliveryForm || !deliveryForm.reportValidity()) return;
        const supSel = document.getElementById('supplier_id');
        const projSel = document.getElementById('project_id');
        const crewSel = document.getElementById('released_to_user_id');

        document.getElementById('revDelSupplier').textContent = supSel.options[supSel.selectedIndex]?.text || '—';
        document.getElementById('revDelDr').textContent = document.getElementById('dr_number').value || '—';
        document.getElementById('revDelDate').textContent = document.getElementById('received_date').value || '—';
        document.getElementById('revDelProject').textContent = projSel.value ? (projSel.options[projSel.selectedIndex]?.text || '—') : '—';
        document.getElementById('revDelCrew').textContent = crewSel.value ? (crewSel.options[crewSel.selectedIndex]?.text || '—') : 'Optional';
        const rem = document.getElementById('remarks').value.trim();
        document.getElementById('revDelRemarks').textContent = rem ? `Remarks: ${rem}` : '';

        const rowsHtml = [];
        document.querySelectorAll('#deliveryLineRows .line-row').forEach((row) => {
            const itemId = row.querySelector('.line-item-id')?.value;
            const qty = row.querySelector('.line-qty')?.value;
            const unit = row.querySelector('.line-unit')?.textContent || '';
            const cost = row.querySelector('input[name*="[unit_cost]"]')?.value;
            const item = itemsData.find((i) => String(i.id) === String(itemId));
            if (!item || !qty) return;
            rowsHtml.push(`
                <tr>
                    <td><span class="font-monospace">${item.sku}</span> &mdash; ${item.name}</td>
                    <td class="asvi-num fw-semibold">${qty}</td>
                    <td class="font-monospace">${unit}</td>
                    <td class="asvi-num">${cost ? '₱' + parseFloat(cost).toFixed(2) : '—'}</td>
                </tr>
            `);
        });
        document.getElementById('revDelLinesBody').innerHTML = rowsHtml.join('') || '<tr><td colspan="4" class="text-danger small text-center">No valid item lines entered.</td></tr>';

        delStepEdit.classList.add('d-none');
        delStepReview.classList.remove('d-none');
        delFooterEdit.classList.add('d-none');
        delFooterReview.classList.remove('d-none');
    };

    if (directCheck && directFields) {
        directCheck.addEventListener('change', syncDirect);
        syncDirect();
    }
    if (openDirectReviewBtn) {
        openDirectReviewBtn.addEventListener('click', showDirectReview);
    }
    if (backToDelEditBtn) {
        backToDelEditBtn.addEventListener('click', resetDeliverySteps);
    }
    if (deliveryForm) {
        deliveryForm.addEventListener('submit', (e) => {
            if (directCheck && directCheck.checked && delStepReview.classList.contains('d-none')) {
                e.preventDefault();
                showDirectReview();
            }
        });
        document.getElementById('receiveDeliveryModal').addEventListener('hidden.bs.modal', resetDeliverySteps);
    }

    const bindLineRow = (row) => {
        const searchInput = row.querySelector('.line-item-search');
        const hiddenId = row.querySelector('.line-item-id');
        const dropdown = row.querySelector('.line-autocomplete');
        const unitEl = row.querySelector('.line-unit');
        const qtyInput = row.querySelector('.line-qty');

        const renderMatches = (term) => {
            const q = term.trim().toLowerCase();
            if (!q) {
                dropdown.classList.add('d-none');
                dropdown.innerHTML = '';
                return;
            }
            const matches = itemsData.filter((item) =>
                item.name.toLowerCase().includes(q) || item.sku.toLowerCase().includes(q)
            ).slice(0, 10);

            if (matches.length === 0) {
                dropdown.innerHTML = '<div class="list-group-item small text-muted">No matching active items</div>';
                dropdown.classList.remove('d-none');
                return;
            }

            dropdown.innerHTML = matches.map((item) =>
                `<button type="button" class="list-group-item list-group-item-action py-1 px-2 small" data-id="${item.id}">
                    <span class="font-monospace fw-semibold">${item.sku}</span> &mdash; ${item.name}
                    <span class="text-muted">(${item.unit})</span>
                </button>`
            ).join('');
            dropdown.classList.remove('d-none');

            dropdown.querySelectorAll('button[data-id]').forEach((btn) => {
                btn.addEventListener('mousedown', (e) => {
                    e.preventDefault();
                    const picked = itemsData.find((i) => String(i.id) === btn.dataset.id);
                    if (!picked) return;
                    hiddenId.value = picked.id;
                    searchInput.value = `[${picked.sku}] ${picked.name}`;
                    unitEl.textContent = picked.unit;
                    qtyInput.step = decimalUnits.includes(picked.unit) ? '0.01' : '1';
                    dropdown.classList.add('d-none');
                });
            });
        };

        searchInput.addEventListener('input', () => {
            hiddenId.value = '';
            unitEl.textContent = '—';
            renderMatches(searchInput.value);
        });
        searchInput.addEventListener('blur', () => setTimeout(() => dropdown.classList.add('d-none'), 150));
    };

    document.querySelectorAll('.asvi-line-builder').forEach((builder) => {
        const rowsContainer = builder.querySelector('.line-rows');
        const addBtn = builder.querySelector('.add-line-btn');

        const reindexRows = () => {
            rowsContainer.querySelectorAll('.line-row').forEach((row, idx) => {
                row.querySelector('.line-item-id').setAttribute('name', `lines[${idx}][item_id]`);
                row.querySelector('.line-qty').setAttribute('name', `lines[${idx}][quantity]`);
                const costInput = row.querySelector('input[placeholder*="Optional"]');
                if (costInput) costInput.setAttribute('name', `lines[${idx}][unit_cost]`);
            });
        };

        rowsContainer.querySelectorAll('.line-row').forEach(bindLineRow);

        rowsContainer.addEventListener('click', (e) => {
            const removeBtn = e.target.closest('.remove-line-btn');
            if (!removeBtn) return;
            if (rowsContainer.querySelectorAll('.line-row').length <= 1) return;
            removeBtn.closest('.line-row').remove();
            reindexRows();
        });

        addBtn.addEventListener('click', () => {
            const idx = rowsContainer.querySelectorAll('.line-row').length;
            const div = document.createElement('div');
            div.className = 'row g-2 align-items-start mb-2 line-row';
            div.innerHTML = `
                <div class="col-12 col-md-5 position-relative">
                    <input type="hidden" name="lines[${idx}][item_id]" value="" class="line-item-id">
                    <input type="text" class="form-control form-control-sm line-item-search" placeholder="Type item name or code..." autocomplete="off">
                    <div class="list-group position-absolute w-100 shadow-sm z-3 d-none line-autocomplete" style="max-height: 200px; overflow-y: auto;"></div>
                </div>
                <div class="col-5 col-md-2">
                    <input type="number" name="lines[${idx}][quantity]" min="0.01" step="1" class="form-control form-control-sm line-qty" placeholder="Qty" required>
                </div>
                <div class="col-3 col-md-1 pt-1 text-center small font-monospace line-unit">&mdash;</div>
                <div class="col-4 col-md-3">
                    <input type="number" name="lines[${idx}][unit_cost]" min="0" step="0.01" class="form-control form-control-sm" placeholder="Optional &#8369;">
                </div>
                <div class="col-12 col-md-1 text-end">
                    <button type="button" class="btn btn-sm btn-outline-secondary remove-line-btn" title="Remove row">
                        <i class="bi bi-x-lg"></i>
                    </button>
                </div>
            `;
            rowsContainer.appendChild(div);
            bindLineRow(div);
        });
    });
});
</script>
@endpush
