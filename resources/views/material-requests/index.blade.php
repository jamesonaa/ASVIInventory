@extends('layouts.app')

@section('title', 'Material Request')
@section('page-title', 'Material Request')
@section('page-subtitle', 'Site material requests and approvals')

@section('content')
    <div class="asvi-page-header">
        <div>
            <div class="asvi-page-context">Site Operations &rsaquo; Material Requests</div>
            <h2 class="h1 mb-0">Material Requests</h2>
        </div>

        @can('create', App\Models\MaterialRequest::class)
            <button type="button" class="btn btn-sm btn-asvi-primary" data-bs-toggle="modal" data-bs-target="#newMrModal">
                <i class="bi bi-plus-lg me-1"></i>New request
            </button>
        @endcan
    </div>

    {{-- Filter Tabs --}}
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('material-requests.index', ['tab' => 'open']) }}"
               class="btn btn-sm {{ $tab === 'open' ? 'btn-asvi-primary' : 'btn-outline-secondary bg-white' }}">
                Open ({{ $counts['open'] }})
            </a>
            <a href="{{ route('material-requests.index', ['tab' => 'finished']) }}"
               class="btn btn-sm {{ $tab === 'finished' ? 'btn-asvi-primary' : 'btn-outline-secondary bg-white' }}">
                Finished ({{ $counts['finished'] }})
            </a>
            <a href="{{ route('material-requests.index', ['tab' => 'all']) }}"
               class="btn btn-sm {{ $tab === 'all' ? 'btn-asvi-primary' : 'btn-outline-secondary bg-white' }}">
                All ({{ $counts['all'] }})
            </a>
        </div>

        <span class="small text-muted">
            {{ auth()->user()->hasRole(\App\Models\Role::SLUG_CREW_LEAD) ? 'Showing your requests' : 'All projects' }}
        </span>
    </div>

    {{-- Requests Table --}}
    <div class="asvi-card">
        @if($requests->isEmpty())
            <div class="p-4 text-center small text-muted">Nothing in this list.</div>
        @else
            <div class="table-responsive">
                <table class="table asvi-table align-middle">
                    <thead>
                        <tr>
                            <th>Request No.</th>
                            <th>Project</th>
                            <th>Requested By</th>
                            <th>Crew Lead</th>
                            <th>Needed By</th>
                            <th class="text-end">Items</th>
                            <th>Status</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($requests as $mr)
                            @php
                                $statusBadge = match ($mr->status) {
                                    \App\Models\MaterialRequest::STATUS_PENDING => 'text-bg-warning',
                                    \App\Models\MaterialRequest::STATUS_APPROVED => 'text-bg-primary',
                                    \App\Models\MaterialRequest::STATUS_PARTIALLY_ISSUED => 'text-bg-info',
                                    \App\Models\MaterialRequest::STATUS_ISSUED => 'text-bg-success',
                                    \App\Models\MaterialRequest::STATUS_REJECTED => 'text-bg-danger',
                                    default => 'text-bg-secondary',
                                };
                            @endphp
                            <tr>
                                <td class="font-monospace fw-semibold text-nowrap">{{ $mr->request_number }}</td>
                                <td class="fw-semibold">{{ $mr->project->name ?? $mr->project_site }}</td>
                                <td>{{ $mr->requester->name ?? '—' }}</td>
                                <td>{{ $mr->crewLead->name ?? 'Unassigned' }}</td>
                                <td class="text-nowrap">{{ $mr->needed_date?->format('M j, Y') ?? '—' }}</td>
                                <td class="asvi-num">{{ $mr->items_count }}</td>
                                <td>
                                    <span class="badge {{ $statusBadge }}">
                                        {{ ucwords(str_replace('_', ' ', $mr->status)) }}
                                    </span>
                                </td>
                                <td class="text-end">
                                    <a href="{{ route('material-requests.show', $mr) }}" class="btn btn-sm btn-outline-secondary py-0 px-2">
                                        View
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if($requests->hasPages())
                <div class="p-3 border-top">{{ $requests->links() }}</div>
            @endif
        @endif
    </div>

    {{-- New Material Request Modal (with inline Review & Submit step) --}}
    @can('create', App\Models\MaterialRequest::class)
        @php
            $openMrModal = old('_form_context') === 'create_mr';
        @endphp
        <div class="modal fade"
             id="newMrModal"
             tabindex="-1"
             aria-labelledby="newMrModalLabel"
             aria-hidden="true"
             @if($openMrModal) data-asvi-auto-open="true" @endif>
            <div class="modal-dialog modal-dialog-centered modal-fullscreen-sm-down modal-xl modal-dialog-scrollable">
                <div class="modal-content overflow-hidden">
                    <form method="POST" action="{{ route('material-requests.store') }}" id="materialRequestForm" class="d-flex flex-column" style="max-height: inherit;" novalidate>
                        @csrf
                        <input type="hidden" name="_form_context" value="create_mr">

                        <div class="modal-header bg-white border-bottom px-4 py-3">
                            <div class="d-flex flex-wrap align-items-baseline justify-content-between gap-2 w-100 pe-2">
                                <h5 class="modal-title fw-bold mb-0" id="newMrModalLabel" style="color: var(--asvi-navy); font-size: 1rem;">
                                    New Material Request
                                </h5>
                                <span class="small text-muted">
                                    Shortages allowed &middot; requires Admin approval
                                </span>
                            </div>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>

                        <div class="modal-body px-4 py-3" style="overflow-y: auto;">
                            {{-- Step 1: Edit Form --}}
                            <div id="mrStepEdit">
                                <div class="row g-3 mb-3">
                                    <div class="col-12 col-md-4">
                                        <label for="project_id" class="form-label">Project <span class="text-danger">*</span></label>
                                        <select id="project_id" name="project_id" class="form-select form-select-sm @error('project_id') is-invalid @enderror" required>
                                            <option value="">Choose project...</option>
                                            @foreach($projects as $project)
                                                <option value="{{ $project->id }}" {{ (string) old('project_id') === (string) $project->id ? 'selected' : '' }}>
                                                    {{ $project->name }} ({{ $project->code }})
                                                </option>
                                            @endforeach
                                        </select>
                                        @error('project_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                    </div>

                                    <div class="col-12 col-md-4">
                                        <label for="needed_date" class="form-label">Needed by <span class="text-danger">*</span></label>
                                        <input type="date"
                                               id="needed_date"
                                               name="needed_date"
                                               @unless(auth()->user()->isAdmin()) min="{{ now()->toDateString() }}" @endunless
                                               value="{{ old('needed_date', now()->toDateString()) }}"
                                               class="form-control form-control-sm @error('needed_date') is-invalid @enderror"
                                               required>
                                        @error('needed_date') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                    </div>

                                    <div class="col-12 col-md-4">
                                        <label for="crew_lead_id" class="form-label">Crew lead receiving</label>
                                        <select id="crew_lead_id" name="crew_lead_id" class="form-select form-select-sm @error('crew_lead_id') is-invalid @enderror">
                                            <option value="">Choose later</option>
                                            @foreach($crewLeads as $crewLead)
                                                <option value="{{ $crewLead->id }}" {{ (string) old('crew_lead_id') === (string) $crewLead->id ? 'selected' : '' }}>
                                                    {{ $crewLead->name }}
                                                </option>
                                            @endforeach
                                        </select>
                                        @error('crew_lead_id') <div class="invalid-feedback">{{ $message }}</div> @enderror
                                    </div>
                                </div>

                                <div class="row g-2 small fw-semibold text-muted mb-1 d-none d-md-flex">
                                    <div class="col-md-5">ITEM <span class="text-danger">*</span></div>
                                    <div class="col-md-2 text-end">AVAILABLE NOW</div>
                                    <div class="col-md-2">QTY NEEDED <span class="text-danger">*</span></div>
                                    <div class="col-md-2">STOCK CHECK</div>
                                    <div class="col-md-1"></div>
                                </div>

                                <div id="mrLineRows">
                                    @php
                                        $oldLines = old('lines', [['item_id' => '', 'quantity' => '']]);
                                    @endphp
                                    @foreach($oldLines as $idx => $oldLine)
                                        @php
                                            $matchedItem = ! empty($oldLine['item_id']) ? $items->firstWhere('id', (int) $oldLine['item_id']) : null;
                                        @endphp
                                        <div class="row g-2 align-items-start mb-2 mr-line-row">
                                            <div class="col-12 col-md-5 position-relative">
                                                <input type="hidden" name="lines[{{ $idx }}][item_id]" value="{{ $oldLine['item_id'] ?? '' }}" class="mr-item-id">
                                                <input type="text"
                                                       class="form-control form-control-sm mr-item-search @error("lines.{$idx}.item_id") is-invalid @enderror"
                                                       value="{{ $matchedItem ? "[{$matchedItem->sku}] {$matchedItem->name}" : '' }}"
                                                       placeholder="Type item name or code..."
                                                       autocomplete="off">
                                                <div class="list-group position-absolute w-100 shadow-sm z-3 d-none mr-autocomplete" style="max-height: 200px; overflow-y: auto;"></div>
                                                @error("lines.{$idx}.item_id") <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                            </div>
                                            <div class="col-4 col-md-2 pt-1 text-end small fw-semibold mr-avail">
                                                {{ $matchedItem ? \App\Models\Item::formatQuantity($matchedItem->available_stock, $matchedItem->unit).' '.$matchedItem->unit : '—' }}
                                            </div>
                                            <div class="col-4 col-md-2">
                                                <input type="number"
                                                       name="lines[{{ $idx }}][quantity]"
                                                       value="{{ $oldLine['quantity'] ?? '' }}"
                                                       min="0.01"
                                                       step="{{ $matchedItem && \App\Models\Item::allowsDecimals($matchedItem->unit) ? '0.01' : '1' }}"
                                                       class="form-control form-control-sm mr-qty @error("lines.{$idx}.quantity") is-invalid @enderror"
                                                       placeholder="Qty"
                                                       required>
                                                @error("lines.{$idx}.quantity") <div class="invalid-feedback d-block">{{ $message }}</div> @enderror
                                            </div>
                                            <div class="col-3 col-md-2 pt-1 small mr-stock-check">&mdash;</div>
                                            <div class="col-1 text-end">
                                                <button type="button" class="btn btn-sm btn-outline-secondary remove-mr-row" title="Remove row">
                                                    <i class="bi bi-x-lg"></i>
                                                </button>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>

                                <button type="button" class="btn btn-sm btn-outline-secondary mt-1 mb-3" id="addMrRowBtn">
                                    <i class="bi bi-plus-lg me-1"></i>Add another item
                                </button>

                                <div>
                                    <label for="notes" class="form-label">Remarks</label>
                                    <input type="text" id="notes" name="notes" value="{{ old('notes') }}" class="form-control form-control-sm" placeholder="Purpose, phase of work...">
                                </div>
                            </div>

                            {{-- Step 2: Review Summary --}}
                            <div id="mrStepReview" class="d-none">
                                <div class="small fw-bold mb-2" style="color: var(--asvi-navy);">Review Before Submit</div>
                                <div class="row g-2 small mb-3 border rounded p-2" style="background-color: var(--asvi-surface-muted);">
                                    <div class="col-12 col-md-5"><span class="text-muted">Project:</span> <strong id="revMrProject">—</strong></div>
                                    <div class="col-6 col-md-3"><span class="text-muted">Needed by:</span> <strong id="revMrDate">—</strong></div>
                                    <div class="col-6 col-md-4"><span class="text-muted">Crew Lead:</span> <strong id="revMrCrew">—</strong></div>
                                    <div class="col-12 text-muted" id="revMrNotes"></div>
                                </div>

                                <div class="table-responsive">
                                    <table class="table asvi-table table-bordered mb-0">
                                        <thead>
                                            <tr>
                                                <th>Item</th>
                                                <th class="text-end">Qty Needed</th>
                                                <th>Stock Check</th>
                                            </tr>
                                        </thead>
                                        <tbody id="revMrLinesBody"></tbody>
                                    </table>
                                </div>
                            </div>
                        </div>

                        <div class="modal-footer bg-white border-top px-4 py-2 d-flex justify-content-between align-items-center gap-2">
                            <span class="small text-muted">Shortages are allowed and flagged for the approver.</span>
                            <div class="d-flex gap-2" id="mrFooterStep1">
                                <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                                <button type="button" class="btn btn-sm btn-asvi-primary px-3" id="openMrReviewBtn">Review &amp; Submit</button>
                            </div>
                            <div class="d-flex gap-2 d-none" id="mrFooterStep2">
                                <button type="button" class="btn btn-sm btn-outline-secondary" id="backToMrEditBtn">Back to Edit</button>
                                <button type="submit" class="btn btn-sm btn-asvi-primary px-3" id="confirmMrSubmitBtn">Confirm &amp; Submit</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endcan
@endsection

@php
    $mrItemsJson = $items->map(fn ($i) => [
        'id' => $i->id,
        'sku' => $i->sku,
        'name' => $i->name,
        'unit' => $i->unit,
        'available' => $i->available_stock,
        'available_formatted' => \App\Models\Item::formatQuantity($i->available_stock, $i->unit),
    ])->values();
@endphp

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('materialRequestForm');
    if (!form) return;

    const itemsData = @json($mrItemsJson);
    const decimalUnits = @json(\App\Models\Item::DECIMAL_UNITS);

    const updateStockCheck = (row, item) => {
        const checkEl = row.querySelector('.mr-stock-check');
        const qtyVal = parseFloat(row.querySelector('.mr-qty').value);

        if (!item || Number.isNaN(qtyVal) || qtyVal <= 0) {
            checkEl.innerHTML = '&mdash;';
            return;
        }

        if (qtyVal <= item.available) {
            checkEl.innerHTML = '<span class="asvi-status text-success"><span class="asvi-dot asvi-dot-success"></span>OK</span>';
        } else {
            const diff = Math.round((qtyVal - item.available) * 100) / 100;
            checkEl.innerHTML = `<span class="asvi-status text-warning"><span class="asvi-dot asvi-dot-warning"></span>Short ${diff} ${item.unit}</span>`;
        }
    };

    const bindMrRow = (row) => {
        const searchInput = row.querySelector('.mr-item-search');
        const hiddenId = row.querySelector('.mr-item-id');
        const dropdown = row.querySelector('.mr-autocomplete');
        const availEl = row.querySelector('.mr-avail');
        const qtyInput = row.querySelector('.mr-qty');

        let selectedItem = hiddenId.value
            ? itemsData.find((i) => String(i.id) === String(hiddenId.value))
            : null;
        updateStockCheck(row, selectedItem);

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
                `<button type="button" class="list-group-item list-group-item-action py-1 px-2 small d-flex justify-content-between" data-id="${item.id}">
                    <span><span class="font-monospace fw-semibold">${item.sku}</span> &mdash; ${item.name}</span>
                    <span class="text-muted ms-2">${item.available_formatted} ${item.unit}</span>
                </button>`
            ).join('');
            dropdown.classList.remove('d-none');

            dropdown.querySelectorAll('button[data-id]').forEach((btn) => {
                btn.addEventListener('mousedown', (e) => {
                    e.preventDefault();
                    selectedItem = itemsData.find((i) => String(i.id) === btn.dataset.id);
                    if (!selectedItem) return;
                    hiddenId.value = selectedItem.id;
                    searchInput.value = `[${selectedItem.sku}] ${selectedItem.name}`;
                    availEl.textContent = `${selectedItem.available_formatted} ${selectedItem.unit}`;
                    qtyInput.step = decimalUnits.includes(selectedItem.unit) ? '0.01' : '1';
                    dropdown.classList.add('d-none');
                    updateStockCheck(row, selectedItem);
                });
            });
        };

        searchInput.addEventListener('input', () => {
            hiddenId.value = '';
            selectedItem = null;
            availEl.textContent = '—';
            updateStockCheck(row, null);
            render(searchInput.value);
        });
        searchInput.addEventListener('blur', () => setTimeout(() => dropdown.classList.add('d-none'), 150));
        qtyInput.addEventListener('input', () => updateStockCheck(row, selectedItem));
    };

    const rowsContainer = document.getElementById('mrLineRows');
    rowsContainer.querySelectorAll('.mr-line-row').forEach(bindMrRow);

    const reindex = () => {
        rowsContainer.querySelectorAll('.mr-line-row').forEach((row, idx) => {
            row.querySelector('.mr-item-id').setAttribute('name', `lines[${idx}][item_id]`);
            row.querySelector('.mr-qty').setAttribute('name', `lines[${idx}][quantity]`);
        });
    };

    rowsContainer.addEventListener('click', (e) => {
        const btn = e.target.closest('.remove-mr-row');
        if (!btn) return;
        if (rowsContainer.querySelectorAll('.mr-line-row').length <= 1) return;
        btn.closest('.mr-line-row').remove();
        reindex();
    });

    document.getElementById('addMrRowBtn').addEventListener('click', () => {
        const idx = rowsContainer.querySelectorAll('.mr-line-row').length;
        const div = document.createElement('div');
        div.className = 'row g-2 align-items-start mb-2 mr-line-row';
        div.innerHTML = `
            <div class="col-12 col-md-5 position-relative">
                <input type="hidden" name="lines[${idx}][item_id]" value="" class="mr-item-id">
                <input type="text" class="form-control form-control-sm mr-item-search" placeholder="Type item name or code..." autocomplete="off">
                <div class="list-group position-absolute w-100 shadow-sm z-3 d-none mr-autocomplete" style="max-height: 200px; overflow-y: auto;"></div>
            </div>
            <div class="col-4 col-md-2 pt-1 text-end small fw-semibold mr-avail">&mdash;</div>
            <div class="col-4 col-md-2">
                <input type="number" name="lines[${idx}][quantity]" min="0.01" step="1" class="form-control form-control-sm mr-qty" placeholder="Qty" required>
            </div>
            <div class="col-3 col-md-2 pt-1 small mr-stock-check">&mdash;</div>
            <div class="col-1 text-end">
                <button type="button" class="btn btn-sm btn-outline-secondary remove-mr-row" title="Remove row">
                    <i class="bi bi-x-lg"></i>
                </button>
            </div>
        `;
        rowsContainer.appendChild(div);
        bindMrRow(div);
    });

    const stepEdit = document.getElementById('mrStepEdit');
    const stepReview = document.getElementById('mrStepReview');
    const footer1 = document.getElementById('mrFooterStep1');
    const footer2 = document.getElementById('mrFooterStep2');

    const showStep = (step) => {
        const isReview = step === 2;
        stepEdit.classList.toggle('d-none', isReview);
        stepReview.classList.toggle('d-none', !isReview);
        footer1.classList.toggle('d-none', isReview);
        footer2.classList.toggle('d-none', !isReview);
    };

    document.getElementById('openMrReviewBtn').addEventListener('click', () => {
        const projSel = document.getElementById('project_id');
        const crewSel = document.getElementById('crew_lead_id');
        document.getElementById('revMrProject').textContent = projSel.selectedOptions[0]?.textContent?.trim() || 'Not selected';
        document.getElementById('revMrDate').textContent = document.getElementById('needed_date').value || '—';
        document.getElementById('revMrCrew').textContent = crewSel.selectedOptions[0]?.textContent?.trim() || 'Choose later';
        const notesVal = document.getElementById('notes').value.trim();
        document.getElementById('revMrNotes').textContent = notesVal ? `Remarks: ${notesVal}` : '';

        const body = document.getElementById('revMrLinesBody');
        body.innerHTML = '';
        rowsContainer.querySelectorAll('.mr-line-row').forEach((row) => {
            const itemLabel = row.querySelector('.mr-item-search').value.trim() || 'No item selected';
            const qty = row.querySelector('.mr-qty').value || '0';
            const check = row.querySelector('.mr-stock-check').innerHTML;
            const tr = document.createElement('tr');
            tr.innerHTML = `<td>${itemLabel}</td><td class="asvi-num fw-semibold">${qty}</td><td>${check}</td>`;
            body.appendChild(tr);
        });
        showStep(2);
    });

    document.getElementById('backToMrEditBtn').addEventListener('click', () => showStep(1));
    document.getElementById('newMrModal').addEventListener('hidden.bs.modal', () => showStep(1));

    form.addEventListener('submit', () => {
        const submitBtn = document.getElementById('confirmMrSubmitBtn');
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.textContent = 'Submitting...';
        }
    });
});
</script>
@endpush
