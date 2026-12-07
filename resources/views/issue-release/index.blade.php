@extends('layouts.app')

@section('title', 'Issue / Release')
@section('page-title', 'Issue / Release')
@section('page-subtitle', 'Pending issue approvals, ready material requests, and delivery receipts')

@php
    $pendingDraftPayloads = $pendingIssues->mapWithKeys(function (\App\Models\IssueDraft $draft): array {
        $hasShortage = false;
        $lines = $draft->items->map(function (\App\Models\IssueDraftItem $line) use ($draft, &$hasShortage): array {
            $item = $line->item;
            $qty = (float) $line->quantity;
            $mrItem = $line->materialRequestItem;

            if ($draft->material_request_id !== null && $mrItem) {
                $remaining = max(0, round((float) $mrItem->quantity_requested - (float) $mrItem->quantity_issued, 2));
                $avail = min(
                    (float) ($item->current_stock ?? 0),
                    round(($item ? $item->available_stock : 0) + (float) $mrItem->quantity_reserved, 2)
                );
                $maxAllowed = min($remaining, $avail);
            } else {
                $avail = $item ? $item->available_stock : 0;
                $maxAllowed = $avail;
            }

            $exceeds = $qty > $maxAllowed;
            if ($exceeds) {
                $hasShortage = true;
            }

            return [
                'sku' => $item?->sku ?? '—',
                'name' => $item?->name ?? 'Item',
                'unit' => $item?->unit ?? '',
                'qty_fmt' => \App\Models\Item::formatQuantity($qty, $item?->unit),
                'avail_fmt' => \App\Models\Item::formatQuantity($avail, $item?->unit),
                'exceeds' => $exceeds,
            ];
        })->values()->all();

        return [
            $draft->id => [
                'id' => $draft->id,
                'project' => $draft->project?->name ?? '—',
                'released_date' => $draft->released_date?->format('M j, Y') ?? '—',
                'source' => $draft->materialRequest ? $draft->materialRequest->request_number : 'Manual issue',
                'created_by' => $draft->creator?->name ?? '—',
                'created_by_id' => $draft->created_by,
                'released_to' => $draft->released_to_name ?? $draft->releasedToUser?->name ?? '—',
                'notes' => $draft->notes ?? '',
                'has_shortage' => $hasShortage,
                'approve_action' => route('issue-release.pending.approve', $draft),
                'reject_action' => route('issue-release.pending.reject', $draft),
                'cancel_action' => route('issue-release.pending.cancel', $draft),
                'lines' => $lines,
            ],
        ];
    });

    $issueItemsJson = $items->map(fn ($i) => [
        'id' => $i->id,
        'sku' => $i->sku,
        'name' => $i->name,
        'unit' => $i->unit,
        'available' => $i->available_stock,
        'available_formatted' => \App\Models\Item::formatQuantity($i->available_stock, $i->unit),
    ])->values();
@endphp

@section('content')
    <div class="asvi-page-header">
        <div>
            <div class="asvi-page-context">Main Store &rsaquo; Dispatch</div>
            <h2 class="h1 mb-0">Issue / Release</h2>
        </div>

        <button type="button" class="btn btn-sm btn-asvi-primary" data-bs-toggle="modal" data-bs-target="#manualIssueModal">
            <i class="bi bi-plus-lg me-1"></i>Issue to project
        </button>
    </div>

    {{-- Waiting for Approval Queue --}}
    <div class="asvi-card mb-4">
        <div class="px-3 py-2 border-bottom d-flex justify-content-between align-items-center">
            <span class="fw-bold small">
                Waiting for approval ({{ $pendingIssues->count() }})
            </span>
            <span class="small text-muted">No stock change or DR number until Admin approves</span>
        </div>

        @if($pendingIssues->isEmpty())
            <div class="p-3 small text-muted">
                No pending issue drafts right now.
            </div>
        @else
            <div class="table-responsive">
                <table class="table asvi-table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Draft</th>
                            <th>Release Date</th>
                            <th>Project</th>
                            <th>Source</th>
                            <th>Prepared By</th>
                            <th>Released To</th>
                            <th class="asvi-num">Items</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($pendingIssues as $draft)
                            @php
                                $draftPayload = $pendingDraftPayloads[$draft->id];
                            @endphp
                            <tr>
                                <td class="asvi-code fw-semibold">#{{ $draft->id }}</td>
                                <td class="text-nowrap">{{ $draft->released_date?->format('M j, Y') }}</td>
                                <td class="fw-semibold">{{ $draft->project->name ?? '—' }}</td>
                                <td>
                                    @if($draft->materialRequest)
                                        <span class="asvi-code">{{ $draft->materialRequest->request_number }}</span>
                                    @else
                                        <span class="text-muted">Manual issue</span>
                                    @endif
                                </td>
                                <td>{{ $draft->creator->name ?? '—' }}</td>
                                <td>{{ $draft->released_to_name ?? $draft->releasedToUser->name ?? '—' }}</td>
                                <td class="asvi-num">{{ $draft->items->count() }}</td>
                                <td>
                                    <span class="asvi-status">
                                        <span class="asvi-dot asvi-dot-warning"></span>Pending approval
                                    </span>
                                </td>
                                <td class="text-end text-nowrap">
                                    <button type="button"
                                            class="btn btn-sm {{ auth()->user()->isAdmin() ? 'btn-asvi-primary' : 'btn-outline-secondary' }} py-0 px-2 review-draft-btn"
                                            data-bs-toggle="modal"
                                            data-bs-target="#reviewIssueModal"
                                            data-draft='@json($draftPayload)'>
                                        {{ auth()->user()->isAdmin() ? 'Review & Approve' : 'Review' }}
                                    </button>

                                    @can('access-admin')
                                        <button type="button"
                                                class="btn btn-sm btn-outline-danger py-0 px-2 reject-draft-btn"
                                                data-bs-toggle="modal"
                                                data-bs-target="#rejectIssueModal"
                                                data-draft-id="{{ $draft->id }}"
                                                data-reject-action="{{ route('issue-release.pending.reject', $draft) }}">
                                            Reject
                                        </button>
                                    @endcan

                                    @if(auth()->user()->isAdmin() || $draft->created_by === auth()->id())
                                        <form method="POST" action="{{ route('issue-release.pending.cancel', $draft) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-outline-secondary py-0 px-2">Cancel</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    {{-- Ready to Release Queue --}}
    <div class="asvi-card mb-4">
        <div class="px-3 py-2 border-bottom d-flex justify-content-between align-items-center">
            <span class="fw-bold small">Ready to release ({{ $readyRequests->count() }})</span>
            <span class="small text-muted">Approved requests waiting for dispatch</span>
        </div>

        @if($readyRequests->isEmpty())
            <div class="p-3 small text-muted">
                No approved requests waiting. Use <strong>Issue to project</strong> above for manual releases.
            </div>
        @else
            <div class="table-responsive">
                <table class="table asvi-table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Request No.</th>
                            <th>Project</th>
                            <th>Crew Lead</th>
                            <th>Needed By</th>
                            <th class="asvi-num">Items</th>
                            <th>Status</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($readyRequests as $mr)
                            @php
                                $mrPayload = [
                                    'id' => $mr->id,
                                    'request_number' => $mr->request_number,
                                    'project_name' => $mr->project->name ?? $mr->project_site,
                                    'crew_lead_id' => $mr->crew_lead_id,
                                    'lines' => $mr->items->map(function ($mrItem) {
                                        $item = $mrItem->item;
                                        $remaining = max(0, round((float) $mrItem->quantity_requested - (float) $mrItem->quantity_issued, 2));
                                        $effectiveAvail = min(
                                            (float) ($item->current_stock ?? 0),
                                            round(($item ? $item->available_stock : 0) + (float) $mrItem->quantity_reserved, 2)
                                        );
                                        $suggested = min($remaining, $effectiveAvail);
                                        $allowDecimals = $item && \App\Models\Item::allowsDecimals($item->unit);

                                        return [
                                            'mr_item_id' => $mrItem->id,
                                            'item_id' => $item->id,
                                            'sku' => $item->sku,
                                            'name' => $item->name,
                                            'unit' => $item->unit,
                                            'remaining_num' => $remaining,
                                            'remaining_fmt' => \App\Models\Item::formatQuantity($remaining, $item->unit),
                                            'avail_num' => $effectiveAvail,
                                            'avail_fmt' => \App\Models\Item::formatQuantity($effectiveAvail, $item->unit),
                                            'short' => $effectiveAvail < $remaining,
                                            'step' => $allowDecimals ? '0.01' : '1',
                                            'max' => $suggested,
                                            'default_qty' => $allowDecimals ? $suggested : (int) floor($suggested),
                                        ];
                                    })->values()->all(),
                                ];
                            @endphp
                            <tr>
                                <td class="asvi-code fw-semibold">{{ $mr->request_number }}</td>
                                <td class="fw-semibold">{{ $mr->project->name ?? $mr->project_site }}</td>
                                <td>{{ $mr->crewLead->name ?? 'Unassigned' }}</td>
                                <td class="text-nowrap">{{ $mr->needed_date?->format('M j, Y') ?? '—' }}</td>
                                <td class="asvi-num">{{ $mr->items->count() }}</td>
                                <td>
                                    <span class="badge {{ $mr->status === \App\Models\MaterialRequest::STATUS_APPROVED ? 'text-bg-primary' : 'text-bg-info' }}">
                                        {{ ucwords(str_replace('_', ' ', $mr->status)) }}
                                    </span>
                                </td>
                                <td class="text-end">
                                    <button type="button"
                                            class="btn btn-sm btn-outline-secondary py-0 px-2 release-mr-btn"
                                            data-bs-toggle="modal"
                                            data-bs-target="#releaseRequestModal"
                                            data-request='@json($mrPayload)'>
                                        Draft Release
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    {{-- Approved & Voided Delivery Receipts List --}}
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        <div class="small fw-bold">Delivery receipts ({{ $receipts->total() }})</div>

        <form method="GET" action="{{ route('issue-release.index') }}" class="row g-2 align-items-center">
            <div class="col-12 col-sm-auto">
                <select name="project_id" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="">All projects</option>
                    @foreach($projects as $project)
                        <option value="{{ $project->id }}" {{ $projectId === $project->id ? 'selected' : '' }}>
                            {{ $project->name }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-sm-auto">
                <input type="text" name="q" value="{{ $search }}" class="form-control form-control-sm" placeholder="DR no., MR no., person...">
            </div>
            <div class="col-6 col-sm-auto">
                <select name="per_page" class="form-select form-select-sm" onchange="this.form.submit()">
                    @foreach([10, 25, 50, 100] as $size)
                        <option value="{{ $size }}" {{ $perPage === $size ? 'selected' : '' }}>{{ $size }} / page</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-sm-auto d-flex gap-1">
                <button type="submit" class="btn btn-sm btn-outline-secondary">Filter</button>
                @if($projectId > 0 || $search !== '')
                    <a href="{{ route('issue-release.index') }}" class="btn btn-sm btn-outline-secondary" title="Reset">
                        <i class="bi bi-x-lg"></i>
                    </a>
                @endif
            </div>
        </form>
    </div>

    <div class="asvi-card">
        @if($receipts->isEmpty())
            <div class="p-4 text-center small text-muted">No delivery receipts match your filters.</div>
        @else
            <div class="table-responsive">
                <table class="table asvi-table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>DR No.</th>
                            <th>Date</th>
                            <th>Project</th>
                            <th>Released To</th>
                            <th class="asvi-num">Items</th>
                            <th>Source</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($receipts as $dr)
                            <tr class="{{ $dr->status === \App\Models\DeliveryReceipt::STATUS_VOIDED ? 'opacity-75' : '' }}">
                                <td class="asvi-code fw-semibold text-nowrap">{{ $dr->dr_number }}</td>
                                <td class="text-nowrap">{{ $dr->released_date?->format('M j, Y') }}</td>
                                <td>{{ $dr->project->name ?? '—' }}</td>
                                <td>{{ $dr->released_to_name ?? $dr->releasedToUser->name ?? '—' }}</td>
                                <td class="asvi-num">{{ $dr->items_count }}</td>
                                <td>
                                    @if($dr->is_direct_purchase)
                                        <span class="asvi-status text-primary"><span class="asvi-dot asvi-dot-info"></span>Direct purchase</span>
                                    @elseif($dr->materialRequest)
                                        <span class="asvi-code">{{ $dr->materialRequest->request_number }}</span>
                                    @else
                                        <span class="text-muted">Manual issue</span>
                                    @endif
                                </td>
                                <td>
                                    @if($dr->status === \App\Models\DeliveryReceipt::STATUS_VOIDED)
                                        <span class="asvi-status text-danger"><span class="asvi-dot asvi-dot-danger"></span>Voided</span>
                                    @else
                                        <span class="asvi-status text-success"><span class="asvi-dot asvi-dot-success"></span>Issued</span>
                                    @endif
                                </td>
                                <td class="text-end text-nowrap">
                                    <a href="{{ route('issue-release.show', $dr) }}" class="btn btn-sm btn-outline-secondary py-0 px-2">
                                        View / Print
                                    </a>

                                    @can('access-admin')
                                        @if($dr->status === \App\Models\DeliveryReceipt::STATUS_ISSUED)
                                            <button type="button"
                                                    class="btn btn-sm btn-outline-danger py-0 px-2"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#voidDrModal"
                                                    data-void-action="{{ route('issue-release.void', $dr) }}"
                                                    data-void-number="{{ $dr->dr_number }}">
                                                Void
                                            </button>
                                        @endif
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if($receipts->hasPages())
                <div class="p-3 border-top">{{ $receipts->links() }}</div>
            @endif
        @endif
    </div>

    {{-- Modal 1: Manual Issue Draft (2-step: Draft -> Review Summary) --}}
    @php
        $openManualIssue = old('_form_context') === 'manual_issue';
        $mErr = $openManualIssue;
    @endphp
    <div class="modal fade"
         id="manualIssueModal"
         tabindex="-1"
         aria-labelledby="manualIssueModalLabel"
         aria-hidden="true"
         @if($openManualIssue) data-asvi-auto-open="true" @endif>
        <div class="modal-dialog modal-dialog-centered modal-fullscreen-sm-down modal-xl modal-dialog-scrollable">
            <div class="modal-content overflow-hidden">
                <form method="POST" action="{{ route('issue-release.store') }}" id="manualIssueForm" class="d-flex flex-column" style="max-height: inherit;" novalidate>
                    @csrf
                    <input type="hidden" name="_form_context" value="manual_issue">

                    <div class="modal-header bg-white border-bottom px-4 py-3">
                        <div class="d-flex flex-wrap align-items-baseline justify-content-between gap-2 w-100 pe-2">
                            <h5 class="modal-title fw-bold mb-0" id="manualIssueModalLabel" style="color: var(--asvi-navy); font-size: 1rem;">
                                Issue to Project
                            </h5>
                            <span class="small text-muted">Saves as draft pending Admin approval</span>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>

                    <div class="modal-body px-4 py-3" style="overflow-y: auto;">
                        <div id="manualIssueStepEdit">
                            <div class="row g-3 mb-3">
                                <div class="col-12 col-md-4">
                                    <label for="project_id" class="form-label">Project <span class="text-danger">*</span></label>
                                    <select id="project_id" name="project_id" class="form-select form-select-sm {{ $mErr && $errors->has('project_id') ? 'is-invalid' : '' }}" required>
                                        <option value="">Choose project...</option>
                                        @foreach($activeProjects as $project)
                                            <option value="{{ $project->id }}" {{ $mErr && (string) old('project_id') === (string) $project->id ? 'selected' : '' }}>
                                                {{ $project->name }} ({{ $project->code }})
                                            </option>
                                        @endforeach
                                    </select>
                                    @if($mErr) @error('project_id') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
                                </div>

                                <div class="col-12 col-md-4">
                                    <label for="released_date" class="form-label">Release Date <span class="text-danger">*</span></label>
                                    <input type="date"
                                           id="released_date"
                                           name="released_date"
                                           @unless(auth()->user()->isAdmin()) min="{{ now()->toDateString() }}" readonly @endunless
                                           max="{{ now()->toDateString() }}"
                                           value="{{ $mErr ? old('released_date', now()->toDateString()) : now()->toDateString() }}"
                                           class="form-control form-control-sm {{ $mErr && $errors->has('released_date') ? 'is-invalid' : '' }}"
                                           required>
                                    @if($mErr) @error('released_date') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
                                </div>

                                <div class="col-12 col-md-4">
                                    <label for="released_to_user_id" class="form-label">Released To (Crew Lead)</label>
                                    <select id="released_to_user_id" name="released_to_user_id" class="form-select form-select-sm">
                                        <option value="">Optional / enter name...</option>
                                        @foreach($crewLeads as $crewLead)
                                            <option value="{{ $crewLead->id }}" {{ $mErr && (string) old('released_to_user_id') === (string) $crewLead->id ? 'selected' : '' }}>
                                                {{ $crewLead->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <div class="col-12 col-md-6">
                                    <label for="released_to_name" class="form-label">Receiver Name</label>
                                    <input type="text" id="released_to_name" name="released_to_name" value="{{ $mErr ? old('released_to_name') : '' }}" class="form-control form-control-sm" placeholder="If not listed above">
                                </div>
                                <div class="col-12 col-md-6">
                                    <label for="issue_notes" class="form-label">Remarks</label>
                                    <input type="text" id="issue_notes" name="notes" value="{{ $mErr ? old('notes') : '' }}" class="form-control form-control-sm" placeholder="Vehicle, gate pass, remarks...">
                                </div>
                            </div>

                            <div id="manualIssueLines">
                                <div class="row g-2 small fw-semibold text-muted mb-1 d-none d-md-flex">
                                    <div class="col-md-6">ITEM <span class="text-danger">*</span></div>
                                    <div class="col-md-2 text-end">AVAILABLE</div>
                                    <div class="col-md-3">QTY TO ISSUE <span class="text-danger">*</span></div>
                                    <div class="col-md-1"></div>
                                </div>

                                <div class="issue-rows">
                                    @php
                                        $oldIssueLines = $mErr ? old('lines', [['item_id' => '', 'quantity' => '']]) : [['item_id' => '', 'quantity' => '']];
                                    @endphp
                                    @foreach($oldIssueLines as $idx => $oldLine)
                                        @php
                                            $matchedItem = ! empty($oldLine['item_id']) ? $items->firstWhere('id', (int) $oldLine['item_id']) : null;
                                        @endphp
                                        <div class="row g-2 align-items-start mb-2 issue-row">
                                            <div class="col-12 col-md-6 position-relative">
                                                <input type="hidden" name="lines[{{ $idx }}][item_id]" value="{{ $oldLine['item_id'] ?? '' }}" class="issue-item-id">
                                                <input type="text"
                                                       class="form-control form-control-sm issue-item-search {{ $mErr && $errors->has("lines.{$idx}.item_id") ? 'is-invalid' : '' }}"
                                                       value="{{ $matchedItem ? "[{$matchedItem->sku}] {$matchedItem->name}" : '' }}"
                                                       placeholder="Type item name or code..."
                                                       autocomplete="off">
                                                <div class="list-group position-absolute w-100 shadow-sm z-3 d-none issue-autocomplete" style="max-height: 200px; overflow-y: auto;"></div>
                                                @if($mErr) @error("lines.{$idx}.item_id") <div class="invalid-feedback d-block">{{ $message }}</div> @enderror @endif
                                            </div>
                                            <div class="col-4 col-md-2 pt-1 text-end small fw-semibold issue-avail">
                                                {{ $matchedItem ? \App\Models\Item::formatQuantity($matchedItem->available_stock, $matchedItem->unit).' '.$matchedItem->unit : '—' }}
                                            </div>
                                            <div class="col-6 col-md-3">
                                                <input type="number"
                                                       name="lines[{{ $idx }}][quantity]"
                                                       value="{{ $oldLine['quantity'] ?? '' }}"
                                                       min="0.01"
                                                       step="{{ $matchedItem && \App\Models\Item::allowsDecimals($matchedItem->unit) ? '0.01' : '1' }}"
                                                       class="form-control form-control-sm issue-qty {{ $mErr && $errors->has("lines.{$idx}.quantity") ? 'is-invalid' : '' }}"
                                                       placeholder="Qty"
                                                       required>
                                                @if($mErr) @error("lines.{$idx}.quantity") <div class="invalid-feedback d-block">{{ $message }}</div> @enderror @endif
                                            </div>
                                            <div class="col-2 col-md-1 text-end">
                                                <button type="button" class="btn btn-sm btn-outline-secondary remove-issue-row" title="Remove row">
                                                    <i class="bi bi-x-lg"></i>
                                                </button>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>

                                <button type="button" class="btn btn-sm btn-outline-secondary mt-1" id="addIssueRowBtn">
                                    <i class="bi bi-plus-lg me-1"></i>Add another item
                                </button>
                            </div>
                        </div>

                        <div id="manualIssueStepReview" class="d-none">
                            <div class="small fw-bold mb-2" style="color: var(--asvi-navy);">Review Issue Draft</div>
                            <div class="row g-2 small mb-3 border rounded p-2" style="background-color: var(--asvi-surface-muted);">
                                <div class="col-12 col-md-5"><span class="text-muted">Project:</span> <strong id="revManualProject">—</strong></div>
                                <div class="col-6 col-md-3"><span class="text-muted">Release date:</span> <strong id="revManualDate">—</strong></div>
                                <div class="col-6 col-md-4"><span class="text-muted">Receiver:</span> <strong id="revManualReceiver">—</strong></div>
                                <div class="col-12 text-muted" id="revManualNotes"></div>
                            </div>
                            <div class="alert alert-danger small py-2 d-none" id="revManualShortageAlert">
                                One or more items exceed available stock. Adjust quantities before saving.
                            </div>
                            <div class="table-responsive">
                                <table class="table asvi-table table-bordered mb-0">
                                    <thead>
                                        <tr>
                                            <th>Item</th>
                                            <th class="asvi-num">Qty</th>
                                            <th class="asvi-num">Available</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody id="revManualLinesBody"></tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <div class="modal-footer bg-white border-top px-4 py-2 d-flex justify-content-between align-items-center gap-2">
                        <span class="small text-muted">Admin approval is required before DR creation or stock deduction.</span>
                        <div class="d-flex gap-2" id="manualFooterStep1">
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="button" class="btn btn-sm btn-asvi-primary px-3" id="openManualReviewBtn">Review Draft</button>
                        </div>
                        <div class="d-flex gap-2 d-none" id="manualFooterStep2">
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="backToManualEditBtn">Back to Edit</button>
                            <button type="submit" class="btn btn-sm btn-asvi-primary px-3 asvi-modal-submit" id="confirmManualSaveBtn">Save Draft for Approval</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- Modal 2: Release Approved Material Request (2-step: Draft -> Review Summary) --}}
    @php
        $openMrRelease = old('_form_context') === 'release_request' || ($selectedRequest !== null);
        $rErr = old('_form_context') === 'release_request';
        $activeReleaseReq = $selectedRequest ?? ($rErr && old('material_request_id') ? $readyRequests->firstWhere('id', (int) old('material_request_id')) : null);
    @endphp
    <div class="modal fade"
         id="releaseRequestModal"
         tabindex="-1"
         aria-labelledby="releaseRequestModalLabel"
         aria-hidden="true"
         @if($openMrRelease && $activeReleaseReq !== null) data-asvi-auto-open="true" @endif>
        <div class="modal-dialog modal-dialog-centered modal-fullscreen-sm-down modal-xl modal-dialog-scrollable">
            <div class="modal-content overflow-hidden">
                <form method="POST" action="{{ route('issue-release.store') }}" id="releaseRequestForm" class="d-flex flex-column" style="max-height: inherit;" novalidate>
                    @csrf
                    <input type="hidden" name="_form_context" value="release_request">
                    <input type="hidden" name="material_request_id" id="rel_mr_id" value="{{ $activeReleaseReq?->id ?? old('material_request_id') }}">

                    <div class="modal-header bg-white border-bottom px-4 py-3">
                        <div class="d-flex flex-wrap align-items-baseline justify-content-between gap-2 w-100 pe-2">
                            <h5 class="modal-title fw-bold mb-0" id="releaseRequestModalLabel" style="color: var(--asvi-navy); font-size: 1rem;">
                                Draft Material Request Release
                            </h5>
                            <span class="small text-muted">Requires Admin approval before stock deduction</span>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>

                    <div class="modal-body px-4 py-3" style="overflow-y: auto;">
                        <div id="relMrStepEdit">
                            <div class="small mb-3">
                                <span class="text-muted">Request:</span> <strong id="rel_mr_number">{{ $activeReleaseReq?->request_number ?? '—' }}</strong>
                                &middot;
                                <span class="text-muted">Project:</span> <strong id="rel_mr_project">{{ $activeReleaseReq?->project?->name ?? $activeReleaseReq?->project_site ?? '—' }}</strong>
                            </div>

                            <div class="row g-3 mb-3">
                                <div class="col-12 col-md-4">
                                    <label for="mr_released_date" class="form-label">Release Date <span class="text-danger">*</span></label>
                                    <input type="date"
                                           id="mr_released_date"
                                           name="released_date"
                                           @unless(auth()->user()->isAdmin()) min="{{ now()->toDateString() }}" readonly @endunless
                                           max="{{ now()->toDateString() }}"
                                           value="{{ $rErr ? old('released_date', now()->toDateString()) : now()->toDateString() }}"
                                           class="form-control form-control-sm {{ $rErr && $errors->has('released_date') ? 'is-invalid' : '' }}"
                                           required>
                                    @if($rErr) @error('released_date') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
                                </div>
                                <div class="col-12 col-md-4">
                                    <label for="mr_released_to_user_id" class="form-label">Crew Lead Receiving</label>
                                    <select id="mr_released_to_user_id" name="released_to_user_id" class="form-select form-select-sm">
                                        <option value="">Optional...</option>
                                        @foreach($crewLeads as $crewLead)
                                            <option value="{{ $crewLead->id }}"
                                                    {{ (string) ($rErr ? old('released_to_user_id') : $activeReleaseReq?->crew_lead_id) === (string) $crewLead->id ? 'selected' : '' }}>
                                                {{ $crewLead->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-12 col-md-4">
                                    <label for="mr_released_to_name" class="form-label">Or Receiver Name</label>
                                    <input type="text" id="mr_released_to_name" name="released_to_name" value="{{ $rErr ? old('released_to_name') : '' }}" class="form-control form-control-sm" placeholder="If not listed">
                                </div>
                            </div>

                            <div class="table-responsive mb-3">
                                <table class="table asvi-table align-middle mb-0">
                                    <thead>
                                        <tr>
                                            <th>Item</th>
                                            <th class="asvi-num">Remaining</th>
                                            <th class="asvi-num">Available</th>
                                            <th class="asvi-num" style="width: 140px;">Release Qty</th>
                                        </tr>
                                    </thead>
                                    <tbody id="rel_mr_lines_body">
                                        @if($activeReleaseReq)
                                            @foreach($activeReleaseReq->items as $idx => $mrItem)
                                                @php
                                                    $item = $mrItem->item;
                                                    $remaining = max(0, round((float) $mrItem->quantity_requested - (float) $mrItem->quantity_issued, 2));
                                                    $effectiveAvail = min(
                                                        (float) ($item->current_stock ?? 0),
                                                        round(($item ? $item->available_stock : 0) + (float) $mrItem->quantity_reserved, 2)
                                                    );
                                                    $suggested = min($remaining, $effectiveAvail);
                                                    $allowDecimals = $item && \App\Models\Item::allowsDecimals($item->unit);
                                                @endphp
                                                <tr data-name="{{ $item->name }}" data-sku="{{ $item->sku }}" data-unit="{{ $item->unit }}" data-avail="{{ $effectiveAvail }}" data-avail-fmt="{{ \App\Models\Item::formatQuantity($effectiveAvail, $item->unit) }}" data-remaining="{{ $remaining }}">
                                                    <td>
                                                        <input type="hidden" name="lines[{{ $idx }}][item_id]" value="{{ $item->id }}">
                                                        <input type="hidden" name="lines[{{ $idx }}][material_request_item_id]" value="{{ $mrItem->id }}">
                                                        <div class="fw-semibold">{{ $item->name }}</div>
                                                        <div class="font-monospace text-muted small">{{ $item->sku }} ({{ $item->unit }})</div>
                                                    </td>
                                                    <td class="asvi-num">{{ \App\Models\Item::formatQuantity($remaining, $item->unit) }}</td>
                                                    <td class="asvi-num {{ $effectiveAvail < $remaining ? 'text-warning fw-semibold' : '' }}">
                                                        {{ \App\Models\Item::formatQuantity($effectiveAvail, $item->unit) }}
                                                    </td>
                                                    <td class="text-end">
                                                        <input type="number"
                                                               name="lines[{{ $idx }}][quantity]"
                                                               min="0"
                                                               max="{{ $suggested }}"
                                                               step="{{ $allowDecimals ? '0.01' : '1' }}"
                                                               value="{{ $rErr ? old("lines.{$idx}.quantity") : ($allowDecimals ? $suggested : (int) floor($suggested)) }}"
                                                               class="form-control form-control-sm text-end rel-mr-qty {{ $rErr && $errors->has("lines.{$idx}.quantity") ? 'is-invalid' : '' }}">
                                                        @if($rErr) @error("lines.{$idx}.quantity") <div class="invalid-feedback d-block text-start">{{ $message }}</div> @enderror @endif
                                                    </td>
                                                </tr>
                                            @endforeach
                                        @endif
                                    </tbody>
                                </table>
                            </div>

                            <div>
                                <label for="rel_mr_notes" class="form-label">Remarks</label>
                                <input type="text" id="rel_mr_notes" name="notes" value="{{ $rErr ? old('notes') : '' }}" class="form-control form-control-sm" placeholder="Release notes / vehicle / remarks...">
                            </div>
                        </div>

                        <div id="relMrStepReview" class="d-none">
                            <div class="small fw-bold mb-2" style="color: var(--asvi-navy);">Review Release Draft</div>
                            <div class="row g-2 small mb-3 border rounded p-2" style="background-color: var(--asvi-surface-muted);">
                                <div class="col-12 col-md-4"><span class="text-muted">Request:</span> <strong id="revRelReq">—</strong></div>
                                <div class="col-12 col-md-4"><span class="text-muted">Project:</span> <strong id="revRelProject">—</strong></div>
                                <div class="col-6 col-md-4"><span class="text-muted">Release date:</span> <strong id="revRelDate">—</strong></div>
                            </div>
                            <div class="alert alert-danger small py-2 d-none" id="revRelShortageAlert">
                                Release quantities exceed available stock or remaining requested amount. Adjust quantities before saving.
                            </div>
                            <div class="table-responsive">
                                <table class="table asvi-table table-bordered mb-0">
                                    <thead>
                                        <tr>
                                            <th>Item</th>
                                            <th class="asvi-num">Release Qty</th>
                                            <th class="asvi-num">Available</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody id="revRelLinesBody"></tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <div class="modal-footer bg-white border-top px-4 py-2 d-flex justify-content-between align-items-center gap-2">
                        <span class="small text-muted">Reservations clear only after Admin approves the issue draft.</span>
                        <div class="d-flex gap-2" id="relFooterStep1">
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="button" class="btn btn-sm btn-asvi-primary px-3" id="openRelReviewBtn">Review Draft</button>
                        </div>
                        <div class="d-flex gap-2 d-none" id="relFooterStep2">
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="backToRelEditBtn">Back to Edit</button>
                            <button type="submit" class="btn btn-sm btn-asvi-primary px-3 asvi-modal-submit" id="confirmRelSaveBtn">Save Draft for Approval</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- Modal 3: Single "Review & Approve" Modal for Pending Issue Drafts --}}
    @php
        $autoOpenReviewDraft = $selectedReviewIssue !== null && isset($pendingDraftPayloads[$selectedReviewIssue->id]);
        $revPayload = $autoOpenReviewDraft ? $pendingDraftPayloads[$selectedReviewIssue->id] : null;
    @endphp
    <div class="modal fade"
         id="reviewIssueModal"
         tabindex="-1"
         aria-labelledby="reviewIssueModalLabel"
         aria-hidden="true"
         @if($autoOpenReviewDraft) data-asvi-auto-open="true" @endif>
        <div class="modal-dialog modal-dialog-centered modal-fullscreen-sm-down modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header bg-white border-bottom px-4 py-3">
                    <h5 class="modal-title fw-bold mb-0" id="reviewIssueModalLabel" style="color: var(--asvi-navy); font-size: 1rem;">
                        {{ auth()->user()->isAdmin() ? 'Review & Approve Issue' : 'Review Pending Issue' }}
                        <span class="font-monospace" id="revDraftId">{{ $revPayload ? '#'.$revPayload['id'] : '' }}</span>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body px-4 py-3">
                    <div class="row g-2 small mb-3 border rounded p-2" style="background-color: var(--asvi-surface-muted);">
                        <div class="col-12 col-md-6"><span class="text-muted">Project:</span> <strong id="revDraftProject">{{ $revPayload['project'] ?? '—' }}</strong></div>
                        <div class="col-6 col-md-3"><span class="text-muted">Release date:</span> <strong id="revDraftDate">{{ $revPayload['released_date'] ?? '—' }}</strong></div>
                        <div class="col-6 col-md-3"><span class="text-muted">Source:</span> <strong id="revDraftSource">{{ $revPayload['source'] ?? '—' }}</strong></div>
                        <div class="col-6 col-md-4"><span class="text-muted">Prepared by:</span> <strong id="revDraftCreator">{{ $revPayload['created_by'] ?? '—' }}</strong></div>
                        <div class="col-6 col-md-8"><span class="text-muted">Released to:</span> <strong id="revDraftReceiver">{{ $revPayload['released_to'] ?? '—' }}</strong></div>
                        <div class="col-12 text-muted" id="revDraftNotes">{{ $revPayload && $revPayload['notes'] ? 'Remarks: '.$revPayload['notes'] : '' }}</div>
                    </div>

                    <div class="alert alert-danger small py-2 {{ $revPayload && $revPayload['has_shortage'] ? '' : 'd-none' }}" id="revDraftShortageAlert">
                        Stock changed since this draft was saved: one or more lines exceed live available stock and cannot be approved.
                    </div>

                    <div class="table-responsive">
                        <table class="table asvi-table table-bordered mb-0">
                            <thead>
                                <tr>
                                    <th>Code</th>
                                    <th>Item</th>
                                    <th class="asvi-num">Draft Qty</th>
                                    <th class="asvi-num">Available Now</th>
                                    <th>Check</th>
                                </tr>
                            </thead>
                            <tbody id="revDraftLinesBody">
                                @if($revPayload)
                                    @foreach($revPayload['lines'] as $l)
                                        <tr>
                                            <td class="asvi-code">{{ $l['sku'] }}</td>
                                            <td class="fw-semibold">{{ $l['name'] }}</td>
                                            <td class="asvi-num fw-semibold">{{ $l['qty_fmt'] }} {{ $l['unit'] }}</td>
                                            <td class="asvi-num">{{ $l['avail_fmt'] }} {{ $l['unit'] }}</td>
                                            <td>
                                                @if($l['exceeds'])
                                                    <span class="asvi-status text-danger"><span class="asvi-dot asvi-dot-danger"></span>Exceeds available</span>
                                                @else
                                                    <span class="asvi-status text-success"><span class="asvi-dot asvi-dot-success"></span>OK</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                @endif
                            </tbody>
                        </table>
                    </div>
                </div>
                <div class="modal-footer bg-white border-top px-4 py-2 d-flex justify-content-between align-items-center gap-2">
                    <form method="POST" action="{{ $revPayload['cancel_action'] ?? '#' }}" id="revDraftCancelForm" class="{{ $revPayload && (auth()->user()->isAdmin() || $revPayload['created_by_id'] === auth()->id()) ? '' : 'd-none' }}">
                        @csrf
                        <button type="submit" class="btn btn-sm btn-outline-secondary">Cancel Draft</button>
                    </form>

                    <div class="d-flex gap-2 ms-auto">
                        @can('access-admin')
                            <button type="button"
                                    class="btn btn-sm btn-outline-danger"
                                    id="revOpenRejectBtn"
                                    data-bs-toggle="modal"
                                    data-bs-target="#rejectIssueModal"
                                    data-draft-id="{{ $revPayload['id'] ?? '' }}"
                                    data-reject-action="{{ $revPayload['reject_action'] ?? '#' }}">
                                Reject
                            </button>
                            <form method="POST" action="{{ $revPayload['approve_action'] ?? '#' }}" id="revDraftApproveForm">
                                @csrf
                                <button type="submit"
                                        class="btn btn-sm btn-asvi-primary asvi-modal-submit"
                                        id="revApproveSubmitBtn"
                                        @if($revPayload && $revPayload['has_shortage']) disabled @endif>
                                    Approve &amp; Create DR
                                </button>
                            </form>
                        @else
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                        @endcan
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Admin-only Reject Pending Issue Modal --}}
    @can('access-admin')
        @php
            $openRejectDraft = old('_form_context') === 'reject_issue';
            $rejectDraftAction = $openRejectDraft && old('_reject_draft_id') ? route('issue-release.pending.reject', old('_reject_draft_id')) : '#';
        @endphp
        <x-form-modal id="rejectIssueModal"
                      title="Reject Issue Draft"
                      :action="$rejectDraftAction"
                      method="POST"
                      size="lg"
                      submitLabel="Confirm Reject"
                      :autoOpen="$openRejectDraft">
            <input type="hidden" name="_form_context" value="reject_issue">
            <input type="hidden" name="_reject_draft_id" id="rejectDraftId" value="{{ $openRejectDraft ? old('_reject_draft_id') : '' }}">
            <p class="small mb-3">
                Rejecting draft <strong id="rejectDraftLabel">#{{ $openRejectDraft ? old('_reject_draft_id') : '' }}</strong> leaves stock, reservations, and DR numbering untouched.
            </p>
            <label for="issue_rejection_reason" class="form-label">Rejection Reason <span class="text-danger">*</span></label>
            <textarea id="issue_rejection_reason" name="rejection_reason" rows="2" class="form-control form-control-sm {{ $openRejectDraft && $errors->has('rejection_reason') ? 'is-invalid' : '' }}" required>{{ $openRejectDraft ? old('rejection_reason') : '' }}</textarea>
            @if($openRejectDraft) @error('rejection_reason') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
        </x-form-modal>

        {{-- Admin-only Void Delivery Receipt Modal --}}
        @php
            $openVoid = old('_form_context') === 'void_dr';
            $voidAction = $openVoid && old('_void_dr_id') ? route('issue-release.void', old('_void_dr_id')) : '#';
        @endphp
        <x-form-modal id="voidDrModal"
                      title="Void Delivery Receipt"
                      :action="$voidAction"
                      method="POST"
                      size="lg"
                      submitLabel="Confirm Void"
                      :autoOpen="$openVoid">
            <input type="hidden" name="_form_context" value="void_dr">
            <input type="hidden" name="_void_dr_id" id="voidDrId" value="{{ $openVoid ? old('_void_dr_id') : '' }}">
            <p class="small mb-3">
                Voiding <strong id="voidDrNumber">this delivery receipt</strong> creates opposite adjustment transactions to restore issued stock. The receipt remains visible as Voided.
            </p>
            <label for="void_reason" class="form-label">Reason for voiding <span class="text-danger">*</span></label>
            <textarea id="void_reason" name="void_reason" rows="2" class="form-control form-control-sm {{ $openVoid && $errors->has('void_reason') ? 'is-invalid' : '' }}" required>{{ $openVoid ? old('void_reason') : '' }}</textarea>
            @if($openVoid) @error('void_reason') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
        </x-form-modal>
    @endcan
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const itemsData = @json($issueItemsJson);
    const decimalUnits = @json(\App\Models\Item::DECIMAL_UNITS);
    const currentUserId = @json(auth()->id());
    const isAdminUser = @json(auth()->user()->isAdmin());

    const voidModal = document.getElementById('voidDrModal');
    if (voidModal) {
        const voidForm = voidModal.querySelector('form');
        document.querySelectorAll('[data-bs-target="#voidDrModal"]').forEach((btn) => {
            btn.addEventListener('click', () => {
                voidForm.setAttribute('action', btn.dataset.voidAction || '#');
                document.getElementById('voidDrId').value = '';
                document.getElementById('voidDrNumber').textContent = btn.dataset.voidNumber || 'this DR';
                document.getElementById('void_reason').value = '';
            });
        });
    }

    // Reject pending issue modal binding
    const rejectModal = document.getElementById('rejectIssueModal');
    const bindRejectTrigger = (btn) => {
        if (!rejectModal) return;
        btn.addEventListener('click', () => {
            rejectModal.querySelector('form').setAttribute('action', btn.dataset.rejectAction || '#');
            document.getElementById('rejectDraftId').value = btn.dataset.draftId || '';
            document.getElementById('rejectDraftLabel').textContent = btn.dataset.draftId ? `#${btn.dataset.draftId}` : '';
            document.getElementById('issue_rejection_reason').value = '';
        });
    };
    document.querySelectorAll('.reject-draft-btn').forEach(bindRejectTrigger);
    const revOpenRejectBtn = document.getElementById('revOpenRejectBtn');
    if (revOpenRejectBtn) bindRejectTrigger(revOpenRejectBtn);

    // Populate Review & Approve pending draft modal
    document.querySelectorAll('.review-draft-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
            const d = JSON.parse(btn.dataset.draft || '{}');
            document.getElementById('revDraftId').textContent = d.id ? `#${d.id}` : '';
            document.getElementById('revDraftProject').textContent = d.project || '—';
            document.getElementById('revDraftDate').textContent = d.released_date || '—';
            document.getElementById('revDraftSource').textContent = d.source || '—';
            document.getElementById('revDraftCreator').textContent = d.created_by || '—';
            document.getElementById('revDraftReceiver').textContent = d.released_to || '—';
            document.getElementById('revDraftNotes').textContent = d.notes ? `Remarks: ${d.notes}` : '';

            document.getElementById('revDraftShortageAlert').classList.toggle('d-none', !d.has_shortage);

            document.getElementById('revDraftLinesBody').innerHTML = (d.lines || []).map((l) => `
                <tr>
                    <td class="asvi-code">${l.sku}</td>
                    <td class="fw-semibold">${l.name}</td>
                    <td class="asvi-num fw-semibold">${l.qty_fmt} ${l.unit}</td>
                    <td class="asvi-num">${l.avail_fmt} ${l.unit}</td>
                    <td>${l.exceeds
                        ? '<span class="asvi-status text-danger"><span class="asvi-dot asvi-dot-danger"></span>Exceeds available</span>'
                        : '<span class="asvi-status text-success"><span class="asvi-dot asvi-dot-success"></span>OK</span>'}
                    </td>
                </tr>
            `).join('');

            const cancelForm = document.getElementById('revDraftCancelForm');
            if (cancelForm) {
                cancelForm.setAttribute('action', d.cancel_action || '#');
                cancelForm.classList.toggle('d-none', !(isAdminUser || d.created_by_id === currentUserId));
            }

            const approveForm = document.getElementById('revDraftApproveForm');
            const approveBtn = document.getElementById('revApproveSubmitBtn');
            if (approveForm && approveBtn) {
                approveForm.setAttribute('action', d.approve_action || '#');
                approveBtn.disabled = Boolean(d.has_shortage);
            }
            if (revOpenRejectBtn) {
                revOpenRejectBtn.dataset.draftId = d.id || '';
                revOpenRejectBtn.dataset.rejectAction = d.reject_action || '#';
            }
        });
    });

    // Release Material Request modal + 2-step Review
    const releaseForm = document.getElementById('releaseRequestForm');
    const releaseBody = document.getElementById('rel_mr_lines_body');
    const relStepEdit = document.getElementById('relMrStepEdit');
    const relStepReview = document.getElementById('relMrStepReview');
    const relFooter1 = document.getElementById('relFooterStep1');
    const relFooter2 = document.getElementById('relFooterStep2');

    const resetRelSteps = () => {
        if (!relStepEdit) return;
        relStepEdit.classList.remove('d-none');
        relStepReview.classList.add('d-none');
        relFooter1.classList.remove('d-none');
        relFooter2.classList.add('d-none');
    };

    document.querySelectorAll('.release-mr-btn').forEach((btn) => {
        btn.addEventListener('click', () => {
            resetRelSteps();
            const d = JSON.parse(btn.dataset.request || '{}');
            document.getElementById('rel_mr_id').value = d.id || '';
            document.getElementById('rel_mr_number').textContent = d.request_number || '—';
            document.getElementById('rel_mr_project').textContent = d.project_name || '—';
            document.getElementById('mr_released_to_user_id').value = d.crew_lead_id || '';
            releaseBody.innerHTML = (d.lines || []).map((line, idx) => `
                <tr data-name="${line.name}" data-sku="${line.sku}" data-unit="${line.unit}" data-avail="${line.avail_num}" data-avail-fmt="${line.avail_fmt}" data-remaining="${line.remaining_num}">
                    <td>
                        <input type="hidden" name="lines[${idx}][item_id]" value="${line.item_id}">
                        <input type="hidden" name="lines[${idx}][material_request_item_id]" value="${line.mr_item_id}">
                        <div class="fw-semibold">${line.name}</div>
                        <div class="font-monospace text-muted small">${line.sku} (${line.unit})</div>
                    </td>
                    <td class="asvi-num">${line.remaining_fmt}</td>
                    <td class="asvi-num ${line.short ? 'text-warning fw-semibold' : ''}">${line.avail_fmt}</td>
                    <td class="text-end">
                        <input type="number" name="lines[${idx}][quantity]" min="0" max="${line.max}" step="${line.step}" value="${line.default_qty}" class="form-control form-control-sm text-end rel-mr-qty">
                    </td>
                </tr>
            `).join('');
        });
    });

    const openRelReviewBtn = document.getElementById('openRelReviewBtn');
    const backToRelEditBtn = document.getElementById('backToRelEditBtn');
    if (openRelReviewBtn && releaseForm) {
        openRelReviewBtn.addEventListener('click', () => {
            document.getElementById('revRelReq').textContent = document.getElementById('rel_mr_number').textContent;
            document.getElementById('revRelProject').textContent = document.getElementById('rel_mr_project').textContent;
            document.getElementById('revRelDate').textContent = document.getElementById('mr_released_date').value || '—';

            let hasInvalid = false;
            let countPos = 0;
            const rowsHtml = [];
            releaseBody.querySelectorAll('tr').forEach((tr) => {
                const qty = parseFloat(tr.querySelector('.rel-mr-qty')?.value || '0');
                if (!(qty > 0)) return;
                countPos++;
                const avail = parseFloat(tr.dataset.avail || '0');
                const remaining = parseFloat(tr.dataset.remaining || '0');
                const exceeds = qty > avail || qty > remaining;
                if (exceeds) hasInvalid = true;
                rowsHtml.push(`
                    <tr>
                        <td><span class="font-monospace">${tr.dataset.sku}</span> &mdash; ${tr.dataset.name}</td>
                        <td class="asvi-num fw-semibold">${qty} ${tr.dataset.unit}</td>
                        <td class="asvi-num">${tr.dataset.availFmt} ${tr.dataset.unit}</td>
                        <td>${exceeds
                            ? '<span class="asvi-status text-danger"><span class="asvi-dot asvi-dot-danger"></span>Exceeds limit</span>'
                            : '<span class="asvi-status text-success"><span class="asvi-dot asvi-dot-success"></span>OK</span>'}
                        </td>
                    </tr>
                `);
            });
            if (countPos === 0) {
                hasInvalid = true;
                rowsHtml.push('<tr><td colspan="4" class="text-danger small text-center">Enter a quantity greater than 0 for at least one item.</td></tr>');
            }
            document.getElementById('revRelLinesBody').innerHTML = rowsHtml.join('');
            document.getElementById('revRelShortageAlert').classList.toggle('d-none', !hasInvalid);
            document.getElementById('confirmRelSaveBtn').disabled = hasInvalid;

            relStepEdit.classList.add('d-none');
            relStepReview.classList.remove('d-none');
            relFooter1.classList.add('d-none');
            relFooter2.classList.remove('d-none');
        });
        backToRelEditBtn.addEventListener('click', resetRelSteps);
        document.getElementById('releaseRequestModal').addEventListener('hidden.bs.modal', resetRelSteps);
    }

    // Manual Issue modal + 2-step Review
    const manualForm = document.getElementById('manualIssueForm');
    if (!manualForm) return;

    const manualStepEdit = document.getElementById('manualIssueStepEdit');
    const manualStepReview = document.getElementById('manualIssueStepReview');
    const manualFooter1 = document.getElementById('manualFooterStep1');
    const manualFooter2 = document.getElementById('manualFooterStep2');

    const resetManualSteps = () => {
        manualStepEdit.classList.remove('d-none');
        manualStepReview.classList.add('d-none');
        manualFooter1.classList.remove('d-none');
        manualFooter2.classList.add('d-none');
    };

    document.getElementById('openManualReviewBtn').addEventListener('click', () => {
        if (!manualForm.reportValidity()) return;

        const projSel = document.getElementById('project_id');
        document.getElementById('revManualProject').textContent = projSel.options[projSel.selectedIndex]?.text || '—';
        document.getElementById('revManualDate').textContent = document.getElementById('released_date').value || '—';
        const crewSel = document.getElementById('released_to_user_id');
        const crewText = crewSel.value ? crewSel.options[crewSel.selectedIndex]?.text : '';
        const nameText = document.getElementById('released_to_name').value.trim();
        document.getElementById('revManualReceiver').textContent = nameText || crewText || '—';
        const notesText = document.getElementById('issue_notes').value.trim();
        document.getElementById('revManualNotes').textContent = notesText ? `Remarks: ${notesText}` : '';

        let hasInvalid = false;
        const rowsHtml = [];
        manualForm.querySelectorAll('.issue-row').forEach((row) => {
            const itemId = row.querySelector('.issue-item-id').value;
            const qty = parseFloat(row.querySelector('.issue-qty').value || '0');
            const item = itemsData.find((i) => String(i.id) === String(itemId));
            if (!item || !(qty > 0)) {
                hasInvalid = true;
                rowsHtml.push('<tr><td colspan="4" class="text-danger small">Incomplete item line</td></tr>');
                return;
            }
            const exceeds = qty > item.available;
            if (exceeds) hasInvalid = true;
            rowsHtml.push(`
                <tr>
                    <td><span class="font-monospace">${item.sku}</span> &mdash; ${item.name}</td>
                    <td class="asvi-num fw-semibold">${qty} ${item.unit}</td>
                    <td class="asvi-num">${item.available_formatted} ${item.unit}</td>
                    <td>${exceeds
                        ? '<span class="asvi-status text-danger"><span class="asvi-dot asvi-dot-danger"></span>Exceeds available</span>'
                        : '<span class="asvi-status text-success"><span class="asvi-dot asvi-dot-success"></span>OK</span>'}
                    </td>
                </tr>
            `);
        });

        document.getElementById('revManualLinesBody').innerHTML = rowsHtml.join('');
        document.getElementById('revManualShortageAlert').classList.toggle('d-none', !hasInvalid);
        document.getElementById('confirmManualSaveBtn').disabled = hasInvalid;

        manualStepEdit.classList.add('d-none');
        manualStepReview.classList.remove('d-none');
        manualFooter1.classList.add('d-none');
        manualFooter2.classList.remove('d-none');
    });

    document.getElementById('backToManualEditBtn').addEventListener('click', resetManualSteps);
    document.getElementById('manualIssueModal').addEventListener('hidden.bs.modal', resetManualSteps);

    const bindIssueRow = (row) => {
        const searchInput = row.querySelector('.issue-item-search');
        const hiddenId = row.querySelector('.issue-item-id');
        const dropdown = row.querySelector('.issue-autocomplete');
        const availEl = row.querySelector('.issue-avail');
        const qtyInput = row.querySelector('.issue-qty');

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
                    const picked = itemsData.find((i) => String(i.id) === btn.dataset.id);
                    if (!picked) return;
                    hiddenId.value = picked.id;
                    searchInput.value = `[${picked.sku}] ${picked.name}`;
                    availEl.textContent = `${picked.available_formatted} ${picked.unit}`;
                    qtyInput.step = decimalUnits.includes(picked.unit) ? '0.01' : '1';
                    qtyInput.max = picked.available;
                    dropdown.classList.add('d-none');
                });
            });
        };

        searchInput.addEventListener('input', () => {
            hiddenId.value = '';
            availEl.textContent = '—';
            render(searchInput.value);
        });
        searchInput.addEventListener('blur', () => setTimeout(() => dropdown.classList.add('d-none'), 150));
    };

    const rowsContainer = manualForm.querySelector('.issue-rows');
    rowsContainer.querySelectorAll('.issue-row').forEach(bindIssueRow);

    const reindex = () => {
        rowsContainer.querySelectorAll('.issue-row').forEach((row, idx) => {
            row.querySelector('.issue-item-id').setAttribute('name', `lines[${idx}][item_id]`);
            row.querySelector('.issue-qty').setAttribute('name', `lines[${idx}][quantity]`);
        });
    };

    rowsContainer.addEventListener('click', (e) => {
        const btn = e.target.closest('.remove-issue-row');
        if (!btn) return;
        if (rowsContainer.querySelectorAll('.issue-row').length <= 1) return;
        btn.closest('.issue-row').remove();
        reindex();
    });

    document.getElementById('addIssueRowBtn').addEventListener('click', () => {
        const idx = rowsContainer.querySelectorAll('.issue-row').length;
        const div = document.createElement('div');
        div.className = 'row g-2 align-items-start mb-2 issue-row';
        div.innerHTML = `
            <div class="col-12 col-md-6 position-relative">
                <input type="hidden" name="lines[${idx}][item_id]" value="" class="issue-item-id">
                <input type="text" class="form-control form-control-sm issue-item-search" placeholder="Type item name or code..." autocomplete="off">
                <div class="list-group position-absolute w-100 shadow-sm z-3 d-none issue-autocomplete" style="max-height: 200px; overflow-y: auto;"></div>
            </div>
            <div class="col-4 col-md-2 pt-1 text-end small fw-semibold issue-avail">&mdash;</div>
            <div class="col-6 col-md-3">
                <input type="number" name="lines[${idx}][quantity]" min="0.01" step="1" class="form-control form-control-sm issue-qty" placeholder="Qty" required>
            </div>
            <div class="col-2 col-md-1 text-end">
                <button type="button" class="btn btn-sm btn-outline-secondary remove-issue-row" title="Remove row">
                    <i class="bi bi-x-lg"></i>
                </button>
            </div>
        `;
        rowsContainer.appendChild(div);
        bindIssueRow(div);
    });
});
</script>
@endpush
