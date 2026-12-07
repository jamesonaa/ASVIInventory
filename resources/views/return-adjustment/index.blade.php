@extends('layouts.app')

@section('title', 'Return & Adjustment')
@section('page-title', 'Return & Adjustment')
@section('page-subtitle', 'Site material returns and stock correction requests')

@section('content')
    <div class="asvi-page-header">
        <div>
            <div class="asvi-page-context">Main Store &rsaquo; Returns &amp; Adjustments</div>
            <h2 class="h1 mb-0">Return &amp; Adjustment</h2>
        </div>

        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#stockCorrectionModal">
                Request correction
            </button>
            <button type="button" class="btn btn-sm btn-asvi-primary" data-bs-toggle="modal" data-bs-target="#siteReturnModal">
                <i class="bi bi-plus-lg me-1"></i>Return from site
            </button>
        </div>
    </div>

    {{-- Corrections Waiting for Approval --}}
    <div class="asvi-card mb-4">
        <div class="px-3 py-2 border-bottom d-flex justify-content-between align-items-center">
            <span class="fw-bold small">Corrections waiting for approval ({{ $pendingCorrections->count() }})</span>
            <span class="small text-muted">Stock updates only after Admin approval</span>
        </div>

        @if($pendingCorrections->isEmpty())
            <div class="p-3 small text-muted text-center">Nothing waiting.</div>
        @else
            <div class="table-responsive">
                <table class="table asvi-table align-middle">
                    <thead>
                        <tr>
                            <th>Requested</th>
                            <th>Item</th>
                            <th class="text-end">Change</th>
                            <th>Reason</th>
                            <th>Note</th>
                            <th>By</th>
                            @can('access-admin')
                                <th class="text-end">Review</th>
                            @endcan
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($pendingCorrections as $correction)
                            <tr>
                                <td class="text-nowrap">{{ $correction->created_at?->format('M j, H:i') }}</td>
                                <td>
                                    <span class="font-monospace small">{{ $correction->item->sku ?? '' }}</span>
                                    <span class="fw-semibold ms-1">{{ $correction->item->name ?? 'Item' }}</span>
                                </td>
                                <td class="asvi-num fw-bold {{ $correction->direction === 'add' ? 'text-success' : 'text-danger' }}">
                                    {{ $correction->direction === 'add' ? '+' : '-' }}{{ \App\Models\Item::formatQuantity($correction->quantity, $correction->item?->unit) }}
                                    <span class="fw-normal text-muted">{{ $correction->item?->unit }}</span>
                                </td>
                                <td>{{ $correction->reason }}</td>
                                <td class="text-muted">{{ $correction->notes }}</td>
                                <td>{{ $correction->requester->name ?? '—' }}</td>
                                @can('access-admin')
                                    <td class="text-end text-nowrap">
                                        <form method="POST" action="{{ route('return-adjustment.correction.approve', $correction) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-success py-0 px-2">Approve</button>
                                        </form>
                                        <button type="button"
                                                class="btn btn-sm btn-outline-danger py-0 px-2"
                                                data-bs-toggle="modal"
                                                data-bs-target="#rejectCorrectionModal"
                                                data-reject-action="{{ route('return-adjustment.correction.reject', $correction) }}"
                                                data-reject-label="{{ $correction->item->name ?? 'this item' }}">
                                            Reject
                                        </button>
                                    </td>
                                @endcan
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    {{-- Last Returns Compact List --}}
    <div class="asvi-card">
        <div class="px-3 py-2 border-bottom fw-bold small">Last returns</div>

        @if($recentReturns->isEmpty())
            <div class="p-3 small text-muted text-center">No site returns posted yet.</div>
        @else
            <div class="table-responsive">
                <table class="table asvi-table align-middle">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Item</th>
                            <th>Project</th>
                            <th>Condition</th>
                            <th class="text-end">Qty</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($recentReturns as $tx)
                            <tr>
                                <td class="text-nowrap">{{ ($tx->transaction_date ?? $tx->created_at)?->format('M j, Y') }}</td>
                                <td>
                                    <span class="font-monospace small">{{ $tx->item->sku ?? '' }}</span>
                                    <span class="fw-semibold ms-1">{{ $tx->item->name ?? 'Item' }}</span>
                                </td>
                                <td>{{ $tx->project->name ?? '—' }}</td>
                                <td>
                                    @if($tx->is_quarantine)
                                        <span class="asvi-status text-warning"><span class="asvi-dot asvi-dot-warning"></span>Defective (quarantine)</span>
                                    @else
                                        <span class="asvi-status text-success"><span class="asvi-dot asvi-dot-success"></span>Unused (usable)</span>
                                    @endif
                                </td>
                                <td class="asvi-num fw-bold {{ $tx->is_quarantine ? 'text-warning' : 'text-success' }}">
                                    +{{ \App\Models\Item::formatQuantity($tx->quantity, $tx->item?->unit) }}
                                    <span class="fw-normal text-muted">{{ $tx->item->unit ?? '' }}</span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    {{-- Modal 1: Return from site --}}
    @php
        $openReturn = old('_form_context') === 'site_return';
        $rErr = $openReturn;
    @endphp
    <x-form-modal id="siteReturnModal"
                  title="Return from Site"
                  hint="Unused returns to stock · Defective moves to quarantine"
                  :action="route('return-adjustment.return.store')"
                  method="POST"
                  size="xl"
                  :scrollable="true"
                  submitLabel="Post return"
                  formId="siteReturnForm"
                  :autoOpen="$openReturn">
        <input type="hidden" name="_form_context" value="site_return">

        <div class="row g-3 mb-3">
            <div class="col-12 col-md-6">
                <label for="ret_project_id" class="form-label">Project it came from <span class="text-danger">*</span></label>
                <select id="ret_project_id" name="project_id" class="form-select form-select-sm {{ $rErr && $errors->has('project_id') ? 'is-invalid' : '' }}" required>
                    <option value="">Choose project...</option>
                    @foreach($projects as $project)
                        <option value="{{ $project->id }}" {{ $rErr && (string) old('project_id') === (string) $project->id ? 'selected' : '' }}>
                            {{ $project->name }} ({{ $project->code }})
                        </option>
                    @endforeach
                </select>
                @if($rErr) @error('project_id') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
            </div>

            <div class="col-12 col-md-6">
                <label for="returned_date" class="form-label">Date returned <span class="text-danger">*</span></label>
                <input type="date"
                       id="returned_date"
                       name="returned_date"
                       max="{{ now()->toDateString() }}"
                       value="{{ $rErr ? old('returned_date', now()->toDateString()) : now()->toDateString() }}"
                       class="form-control form-control-sm {{ $rErr && $errors->has('returned_date') ? 'is-invalid' : '' }}"
                       required>
                @if($rErr) @error('returned_date') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
            </div>
        </div>

        <div class="row g-2 small fw-semibold text-muted mb-1 d-none d-md-flex">
            <div class="col-md-7">ITEM <span class="text-danger">*</span></div>
            <div class="col-md-3">QTY <span class="text-danger">*</span></div>
            <div class="col-md-2"></div>
        </div>

        <div id="returnLineRows">
            @php
                $oldRetLines = $rErr ? old('lines', [['item_id' => '', 'quantity' => '']]) : [['item_id' => '', 'quantity' => '']];
            @endphp
            @foreach($oldRetLines as $idx => $oldLine)
                @php
                    $matchedItem = ! empty($oldLine['item_id']) ? $items->firstWhere('id', (int) $oldLine['item_id']) : null;
                @endphp
                <div class="row g-2 align-items-start mb-2 ret-line-row">
                    <div class="col-12 col-md-7 position-relative">
                        <input type="hidden" name="lines[{{ $idx }}][item_id]" value="{{ $oldLine['item_id'] ?? '' }}" class="ret-item-id">
                        <input type="text"
                               class="form-control form-control-sm ret-item-search {{ $rErr && $errors->has("lines.{$idx}.item_id") ? 'is-invalid' : '' }}"
                               value="{{ $matchedItem ? "[{$matchedItem->sku}] {$matchedItem->name}" : '' }}"
                               placeholder="Type item name or code..."
                               autocomplete="off">
                        <div class="list-group position-absolute w-100 shadow-sm z-3 d-none ret-autocomplete" style="max-height: 200px; overflow-y: auto;"></div>
                        @if($rErr) @error("lines.{$idx}.item_id") <div class="invalid-feedback d-block">{{ $message }}</div> @enderror @endif
                    </div>
                    <div class="col-9 col-md-3">
                        <input type="number"
                               name="lines[{{ $idx }}][quantity]"
                               value="{{ $oldLine['quantity'] ?? '' }}"
                               min="0.01"
                               step="{{ $matchedItem && \App\Models\Item::allowsDecimals($matchedItem->unit) ? '0.01' : '1' }}"
                               class="form-control form-control-sm ret-qty {{ $rErr && $errors->has("lines.{$idx}.quantity") ? 'is-invalid' : '' }}"
                               placeholder="Qty"
                               required>
                        @if($rErr) @error("lines.{$idx}.quantity") <div class="invalid-feedback d-block">{{ $message }}</div> @enderror @endif
                    </div>
                    <div class="col-3 col-md-2 text-end">
                        <button type="button" class="btn btn-sm btn-outline-secondary remove-ret-row" title="Remove row">
                            <i class="bi bi-x-lg"></i>
                        </button>
                    </div>
                </div>
            @endforeach
        </div>

        <button type="button" class="btn btn-sm btn-outline-secondary mt-1 mb-3" id="addRetRowBtn">
            <i class="bi bi-plus-lg me-1"></i>Add another item
        </button>

        <div class="row g-3">
            <div class="col-12 col-md-6">
                <label class="form-label">Condition <span class="text-danger">*</span></label>
                @php $cond = $rErr ? old('condition', 'unused') : 'unused'; @endphp
                <div class="d-flex flex-column gap-2">
                    <div class="form-check border rounded p-2">
                        <input class="form-check-input ms-0 me-2" type="radio" name="condition" id="cond_unused" value="unused" {{ $cond === 'unused' ? 'checked' : '' }}>
                        <label class="form-check-label small" for="cond_unused">
                            <strong>Unused</strong> — goes back to main store stock
                        </label>
                    </div>
                    <div class="form-check border rounded p-2">
                        <input class="form-check-input ms-0 me-2" type="radio" name="condition" id="cond_defective" value="defective" {{ $cond === 'defective' ? 'checked' : '' }}>
                        <label class="form-check-label small" for="cond_defective">
                            <strong>Defective</strong> — kept in quarantine, not usable stock
                        </label>
                    </div>
                </div>
            </div>

            <div class="col-12 col-md-6">
                <label for="ret_remarks" class="form-label">Remarks</label>
                <textarea id="ret_remarks" name="remarks" rows="3" class="form-control form-control-sm" placeholder="Leftover after installation, damaged on site...">{{ $rErr ? old('remarks') : '' }}</textarea>
            </div>
        </div>
    </x-form-modal>

    {{-- Modal 2: Stock Correction Request --}}
    @php
        $openCorr = old('_form_context') === 'stock_correction';
        $cErr = $openCorr;
        $corrItem = $cErr && old('item_id') ? $items->firstWhere('id', (int) old('item_id')) : null;
        $dir = $cErr ? old('direction', 'remove') : 'remove';
    @endphp
    <x-form-modal id="stockCorrectionModal"
                  title="Request Stock Correction"
                  hint="Requires Admin approval"
                  :action="route('return-adjustment.correction.store')"
                  method="POST"
                  size="lg"
                  submitLabel="Send for approval"
                  formId="stockCorrectionForm"
                  :autoOpen="$openCorr">
        <input type="hidden" name="_form_context" value="stock_correction">

        <div class="row g-3">
            <div class="col-12 col-md-6 position-relative">
                <label for="corr_item_search" class="form-label">Item <span class="text-danger">*</span></label>
                <input type="hidden" name="item_id" id="corr_item_id" value="{{ $cErr ? old('item_id') : '' }}">
                <input type="text"
                       id="corr_item_search"
                       class="form-control form-control-sm {{ $cErr && $errors->has('item_id') ? 'is-invalid' : '' }}"
                       value="{{ $corrItem ? "[{$corrItem->sku}] {$corrItem->name}" : '' }}"
                       placeholder="Type item name or code..."
                       autocomplete="off">
                <div class="list-group position-absolute w-100 shadow-sm z-3 d-none" id="corr_autocomplete" style="max-height: 200px; overflow-y: auto;"></div>
                <div class="form-text" id="corr_onhand_hint">
                    {{ $corrItem ? 'Current on hand: '.\App\Models\Item::formatQuantity($corrItem->current_stock, $corrItem->unit).' '.$corrItem->unit : 'Select an item to check current stock.' }}
                </div>
                @if($cErr) @error('item_id') <div class="invalid-feedback d-block">{{ $message }}</div> @enderror @endif
            </div>

            <div class="col-6 col-md-3">
                <label class="form-label">Change <span class="text-danger">*</span></label>
                <div class="btn-group w-100" role="group">
                    <input type="radio" class="btn-check" name="direction" id="dir_remove" value="remove" {{ $dir === 'remove' ? 'checked' : '' }}>
                    <label class="btn btn-outline-secondary btn-sm" for="dir_remove">&minus; Remove</label>
                    <input type="radio" class="btn-check" name="direction" id="dir_add" value="add" {{ $dir === 'add' ? 'checked' : '' }}>
                    <label class="btn btn-outline-secondary btn-sm" for="dir_add">+ Add</label>
                </div>
            </div>

            <div class="col-6 col-md-3">
                <label for="corr_qty" class="form-label">Quantity <span class="text-danger">*</span></label>
                <input type="number"
                       id="corr_qty"
                       name="quantity"
                       value="{{ $cErr ? old('quantity') : '' }}"
                       min="0.01"
                       step="{{ $corrItem && \App\Models\Item::allowsDecimals($corrItem->unit) ? '0.01' : '1' }}"
                       class="form-control form-control-sm {{ $cErr && $errors->has('quantity') ? 'is-invalid' : '' }}"
                       required>
                @if($cErr) @error('quantity') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
            </div>

            <div class="col-12 col-md-5">
                <label for="corr_reason" class="form-label">Reason <span class="text-danger">*</span></label>
                <select id="corr_reason" name="reason" class="form-select form-select-sm {{ $cErr && $errors->has('reason') ? 'is-invalid' : '' }}" required>
                    <option value="">Choose reason...</option>
                    @foreach($correctionReasons as $reasonOption)
                        <option value="{{ $reasonOption }}" {{ $cErr && old('reason') === $reasonOption ? 'selected' : '' }}>
                            {{ $reasonOption }}
                        </option>
                    @endforeach
                </select>
                @if($cErr) @error('reason') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
            </div>

            <div class="col-12 col-md-7">
                <label for="corr_notes" class="form-label">What happened? <span class="text-danger">*</span></label>
                <input type="text"
                       id="corr_notes"
                       name="notes"
                       value="{{ $cErr ? old('notes') : '' }}"
                       class="form-control form-control-sm {{ $cErr && $errors->has('notes') ? 'is-invalid' : '' }}"
                       placeholder="e.g. 2 pcs dropped during unloading"
                       required>
                @if($cErr) @error('notes') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
            </div>
        </div>
    </x-form-modal>

    @can('access-admin')
        @php
            $openRejectCorr = old('_form_context') === 'reject_correction';
            $rejectCorrAction = $openRejectCorr && old('_corr_id') ? route('return-adjustment.correction.reject', old('_corr_id')) : '#';
        @endphp
        <x-form-modal id="rejectCorrectionModal"
                      title="Reject Stock Correction"
                      :action="$rejectCorrAction"
                      method="POST"
                      size="lg"
                      submitLabel="Confirm Reject"
                      :autoOpen="$openRejectCorr">
            <input type="hidden" name="_form_context" value="reject_correction">
            <input type="hidden" name="_corr_id" id="rejectCorrId" value="{{ $openRejectCorr ? old('_corr_id') : '' }}">
            <p class="small text-muted mb-2">Rejecting correction for <strong id="rejectCorrectionLabel">item</strong> leaves stock unchanged.</p>
            <label for="review_notes" class="form-label">Rejection Note <span class="text-danger">*</span></label>
            <textarea id="review_notes" name="review_notes" rows="2" class="form-control form-control-sm {{ $openRejectCorr && $errors->has('review_notes') ? 'is-invalid' : '' }}" required>{{ $openRejectCorr ? old('review_notes') : '' }}</textarea>
            @if($openRejectCorr) @error('review_notes') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
        </x-form-modal>
    @endcan
@endsection

@php
    $returnItemsJson = $items->map(fn ($i) => [
        'id' => $i->id,
        'sku' => $i->sku,
        'name' => $i->name,
        'unit' => $i->unit,
        'on_hand_formatted' => \App\Models\Item::formatQuantity($i->current_stock, $i->unit),
    ])->values();
@endphp

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const itemsData = @json($returnItemsJson);
    const decimalUnits = @json(\App\Models\Item::DECIMAL_UNITS);

    const rejectModal = document.getElementById('rejectCorrectionModal');
    if (rejectModal) {
        const rejectForm = rejectModal.querySelector('form');
        document.querySelectorAll('[data-bs-target="#rejectCorrectionModal"]').forEach((btn) => {
            btn.addEventListener('click', () => {
                rejectForm.setAttribute('action', btn.dataset.rejectAction || '#');
                document.getElementById('rejectCorrectionLabel').textContent = btn.dataset.rejectLabel || '';
                document.getElementById('review_notes').value = '';
            });
        });
    }

    const setupAutocomplete = (searchInput, hiddenId, dropdown, onPick) => {
        const render = (term) => {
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
                    dropdown.classList.add('d-none');
                    onPick(picked);
                });
            });
        };

        searchInput.addEventListener('input', () => {
            hiddenId.value = '';
            render(searchInput.value);
        });
        searchInput.addEventListener('blur', () => setTimeout(() => dropdown.classList.add('d-none'), 150));
    };

    const retContainer = document.getElementById('returnLineRows');
    const bindRetRow = (row) => {
        setupAutocomplete(
            row.querySelector('.ret-item-search'),
            row.querySelector('.ret-item-id'),
            row.querySelector('.ret-autocomplete'),
            (picked) => {
                row.querySelector('.ret-qty').step = decimalUnits.includes(picked.unit) ? '0.01' : '1';
            }
        );
    };
    retContainer.querySelectorAll('.ret-line-row').forEach(bindRetRow);

    const reindexRet = () => {
        retContainer.querySelectorAll('.ret-line-row').forEach((row, idx) => {
            row.querySelector('.ret-item-id').setAttribute('name', `lines[${idx}][item_id]`);
            row.querySelector('.ret-qty').setAttribute('name', `lines[${idx}][quantity]`);
        });
    };

    retContainer.addEventListener('click', (e) => {
        const btn = e.target.closest('.remove-ret-row');
        if (!btn) return;
        if (retContainer.querySelectorAll('.ret-line-row').length <= 1) return;
        btn.closest('.ret-line-row').remove();
        reindexRet();
    });

    document.getElementById('addRetRowBtn').addEventListener('click', () => {
        const idx = retContainer.querySelectorAll('.ret-line-row').length;
        const div = document.createElement('div');
        div.className = 'row g-2 align-items-start mb-2 ret-line-row';
        div.innerHTML = `
            <div class="col-12 col-md-7 position-relative">
                <input type="hidden" name="lines[${idx}][item_id]" value="" class="ret-item-id">
                <input type="text" class="form-control form-control-sm ret-item-search" placeholder="Type item name or code..." autocomplete="off">
                <div class="list-group position-absolute w-100 shadow-sm z-3 d-none ret-autocomplete" style="max-height: 200px; overflow-y: auto;"></div>
            </div>
            <div class="col-9 col-md-3">
                <input type="number" name="lines[${idx}][quantity]" min="0.01" step="1" class="form-control form-control-sm ret-qty" placeholder="Qty" required>
            </div>
            <div class="col-3 col-md-2 text-end">
                <button type="button" class="btn btn-sm btn-outline-secondary remove-ret-row" title="Remove row">
                    <i class="bi bi-x-lg"></i>
                </button>
            </div>
        `;
        retContainer.appendChild(div);
        bindRetRow(div);
    });

    const corrSearch = document.getElementById('corr_item_search');
    const corrId = document.getElementById('corr_item_id');
    const corrDropdown = document.getElementById('corr_autocomplete');
    const corrHint = document.getElementById('corr_onhand_hint');
    const corrQty = document.getElementById('corr_qty');

    if (corrSearch && corrId && corrDropdown) {
        setupAutocomplete(corrSearch, corrId, corrDropdown, (picked) => {
            corrHint.textContent = `Current on hand: ${picked.on_hand_formatted} ${picked.unit}`;
            corrQty.step = decimalUnits.includes(picked.unit) ? '0.01' : '1';
        });
    }
});
</script>
@endpush
