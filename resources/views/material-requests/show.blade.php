@extends('layouts.app')

@section('title', $materialRequest->request_number)
@section('page-title', 'Material Request ' . $materialRequest->request_number)
@section('page-subtitle', 'Project: ' . ($materialRequest->project->name ?? $materialRequest->project_site))

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <a href="{{ route('material-requests.index') }}" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i>Back
        </a>

        <div class="d-flex flex-wrap gap-2">
            @can('approve', $materialRequest)
                @if($materialRequest->status === \App\Models\MaterialRequest::STATUS_PENDING)
                    <form method="POST" action="{{ route('material-requests.approve', $materialRequest) }}">
                        @csrf
                        <button type="submit" class="btn btn-success btn-sm">
                            Approve &amp; Reserve Stock
                        </button>
                    </form>
                @endif
            @endcan

            @can('reject', $materialRequest)
                @if(in_array($materialRequest->status, [\App\Models\MaterialRequest::STATUS_PENDING, \App\Models\MaterialRequest::STATUS_APPROVED], true) && $materialRequest->items->every(fn ($i) => (float) $i->quantity_issued <= 0))
                    <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#rejectMrModal">
                        Reject
                    </button>
                @endif
            @endcan

            @can('cancel', $materialRequest)
                @if(($materialRequest->status === \App\Models\MaterialRequest::STATUS_PENDING) || (auth()->user()->isAdmin() && $materialRequest->status === \App\Models\MaterialRequest::STATUS_APPROVED && $materialRequest->items->every(fn ($i) => (float) $i->quantity_issued <= 0)))
                    <form method="POST" action="{{ route('material-requests.cancel', $materialRequest) }}">
                        @csrf
                        <button type="submit" class="btn btn-outline-secondary btn-sm">
                            Cancel Request
                        </button>
                    </form>
                @endif
            @endcan

            @can('manage-stock')
                @if(in_array($materialRequest->status, [\App\Models\MaterialRequest::STATUS_APPROVED, \App\Models\MaterialRequest::STATUS_PARTIALLY_ISSUED], true))
                    <a href="{{ route('issue-release.index', ['request_id' => $materialRequest->id]) }}" class="btn btn-asvi-primary btn-sm">
                        Release Materials
                    </a>
                @endif
            @endcan
        </div>
    </div>

    <div class="asvi-card p-3 p-md-4 mb-4">
        <div class="row g-3 small mb-3 pb-3 border-bottom">
            <div class="col-6 col-md-3">
                <div class="text-muted">Status</div>
                <div class="fw-bold text-uppercase">{{ str_replace('_', ' ', $materialRequest->status) }}</div>
                @if($materialRequest->approver)
                    <div class="text-muted" style="font-size: 11px;">
                        Approved by {{ $materialRequest->approver->name }}
                        @if($materialRequest->auto_approved) (Auto) @endif
                    </div>
                @endif
            </div>
            <div class="col-6 col-md-3">
                <div class="text-muted">Requested By</div>
                <div class="fw-semibold">{{ $materialRequest->requester->name ?? '—' }}</div>
            </div>
            <div class="col-6 col-md-3">
                <div class="text-muted">Crew Lead Receiving</div>
                <div class="fw-semibold">{{ $materialRequest->crewLead->name ?? 'Unassigned' }}</div>
            </div>
            <div class="col-6 col-md-3">
                <div class="text-muted">Needed By</div>
                <div class="fw-semibold">{{ $materialRequest->needed_date?->format('M j, Y') ?? '—' }}</div>
            </div>
        </div>

        @if($materialRequest->notes)
            <div class="small mb-3">
                <strong>Remarks:</strong> {{ $materialRequest->notes }}
            </div>
        @endif

        @if($materialRequest->status === \App\Models\MaterialRequest::STATUS_REJECTED && $materialRequest->rejection_reason)
            <div class="alert alert-danger small mb-3 py-2">
                <strong>Rejected by {{ $materialRequest->rejector->name ?? 'Admin' }}:</strong>
                {{ $materialRequest->rejection_reason }}
            </div>
        @endif

        <div class="table-responsive">
            <table class="table asvi-table align-middle mb-0">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Item</th>
                        <th>Unit</th>
                        <th class="text-end">Requested</th>
                        <th class="text-end">Reserved</th>
                        <th class="text-end">Issued</th>
                        <th class="text-end">Available</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($materialRequest->items as $mrItem)
                        @php $item = $mrItem->item; @endphp
                        <tr>
                            <td class="font-monospace">{{ $item->sku ?? '—' }}</td>
                            <td class="fw-semibold">{{ $item->name ?? 'Item' }}</td>
                            <td class="font-monospace">{{ $item->unit ?? '' }}</td>
                            <td class="asvi-num fw-semibold">{{ \App\Models\Item::formatQuantity($mrItem->quantity_requested, $item?->unit) }}</td>
                            <td class="asvi-num">{{ \App\Models\Item::formatQuantity($mrItem->quantity_reserved, $item?->unit) }}</td>
                            <td class="asvi-num text-success fw-semibold">{{ \App\Models\Item::formatQuantity($mrItem->quantity_issued, $item?->unit) }}</td>
                            <td class="asvi-num">
                                @if($item)
                                    {{ \App\Models\Item::formatQuantity($item->available_stock, $item->unit) }}
                                    @if($materialRequest->status === \App\Models\MaterialRequest::STATUS_PENDING && (float) $mrItem->quantity_requested > $item->available_stock)
                                        <span class="badge text-bg-warning ms-1">Short</span>
                                    @endif
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    @if($materialRequest->deliveryReceipts->isNotEmpty())
        <div class="asvi-card">
            <div class="px-3 py-2 border-bottom fw-bold small">Delivery Receipts Issued</div>
            <div class="table-responsive">
                <table class="table asvi-table align-middle mb-0">
                    <thead>
                        <tr>
                            <th>DR No.</th>
                            <th>Date</th>
                            <th>Status</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($materialRequest->deliveryReceipts as $dr)
                            <tr>
                                <td class="font-monospace fw-semibold">{{ $dr->dr_number }}</td>
                                <td>{{ $dr->released_date?->format('M j, Y') }}</td>
                                <td>
                                    <span class="asvi-status {{ $dr->status === \App\Models\DeliveryReceipt::STATUS_VOIDED ? 'text-danger' : 'text-success' }}">
                                        <span class="asvi-dot {{ $dr->status === \App\Models\DeliveryReceipt::STATUS_VOIDED ? 'asvi-dot-danger' : 'asvi-dot-success' }}"></span>
                                        {{ ucfirst($dr->status) }}
                                    </span>
                                </td>
                                <td class="text-end">
                                    @if(auth()->user()->hasRole(['admin', 'staff']))
                                        <a href="{{ route('issue-release.show', $dr) }}" class="btn btn-sm btn-outline-secondary py-0 px-2">View / Print</a>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @can('reject', $materialRequest)
        <x-form-modal id="rejectMrModal"
                      title="Reject {{ $materialRequest->request_number }}"
                      :action="route('material-requests.reject', $materialRequest)"
                      method="POST"
                      size="lg"
                      submitLabel="Confirm Reject"
                      :autoOpen="$errors->has('rejection_reason')">
            <p class="small text-muted mb-2">Any reserved stock for this request will be released.</p>
            <label for="rejection_reason" class="form-label">Reason for rejection <span class="text-danger">*</span></label>
            <textarea id="rejection_reason" name="rejection_reason" rows="2" class="form-control form-control-sm @error('rejection_reason') is-invalid @enderror" required>{{ old('rejection_reason') }}</textarea>
            @error('rejection_reason') <div class="invalid-feedback">{{ $message }}</div> @enderror
        </x-form-modal>
    @endcan
@endsection
