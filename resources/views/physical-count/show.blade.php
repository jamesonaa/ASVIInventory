@extends('layouts.app')

@section('title', $session->session_number)
@section('page-title', 'Count Session ' . $session->session_number)
@section('page-subtitle', 'Review physical count variances and post approved adjustments')

@section('content')
    <div class="mb-3">
        <a href="{{ route('physical-count.index') }}" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i>Back to Physical Count
        </a>
    </div>

    <div class="asvi-card p-3 p-md-4">
        <div class="row g-3 small mb-4 pb-3 border-bottom">
            <div class="col-6 col-md-3">
                <div class="text-muted">Count Date</div>
                <div class="fw-semibold">{{ $session->count_date?->format('M j, Y') }}</div>
            </div>
            <div class="col-6 col-md-3">
                <div class="text-muted">Conducted By</div>
                <div class="fw-semibold">{{ $session->conductor->name ?? '—' }}</div>
            </div>
            <div class="col-6 col-md-3">
                <div class="text-muted">Category Filter</div>
                <div class="fw-semibold">{{ $session->category->name ?? 'All categories' }}</div>
            </div>
            <div class="col-6 col-md-3">
                <div class="text-muted">Session Status</div>
                <div class="fw-bold text-uppercase">{{ str_replace('_', ' ', $session->status) }}</div>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table asvi-table table-hover mb-0">
                <thead>
                    <tr>
                        <th>Code</th>
                        <th>Item</th>
                        <th class="asvi-num">System Qty</th>
                        <th class="asvi-num">Counted Qty</th>
                        <th class="asvi-num">Variance</th>
                        <th>Approval Status</th>
                        @can('access-admin')
                            <th class="text-end">Action</th>
                        @endcan
                    </tr>
                </thead>
                <tbody>
                    @foreach($session->counts as $count)
                        @php
                            $item = $count->item;
                            $variance = (float) $count->variance;
                            $hasMoved = in_array($count->id, $movedCountIds, true);
                        @endphp
                        <tr>
                            <td class="asvi-code">{{ $item->sku ?? '—' }}</td>
                            <td>
                                <div class="fw-semibold">{{ $item->name ?? 'Item' }}</div>
                                @if($hasMoved)
                                    <div class="text-warning" style="font-size: var(--asvi-font-label);">
                                        <i class="bi bi-exclamation-triangle-fill me-1"></i>Stock moved after count was recorded
                                    </div>
                                @endif
                                @if($count->review_notes)
                                    <div class="text-muted" style="font-size: var(--asvi-font-label);">Note: {{ $count->review_notes }}</div>
                                @endif
                            </td>
                            <td class="asvi-num">{{ \App\Models\Item::formatQuantity($count->system_quantity, $item?->unit) }}</td>
                            <td class="asvi-num fw-semibold">{{ \App\Models\Item::formatQuantity($count->counted_quantity, $item?->unit) }}</td>
                            <td class="asvi-num fw-bold {{ $variance > 0 ? 'text-success' : ($variance < 0 ? 'text-danger' : 'text-muted') }}">
                                {{ $variance > 0 ? '+' : '' }}{{ \App\Models\Item::formatQuantity($variance, $item?->unit) }}
                            </td>
                            <td>
                                @php
                                    $dot = match ($count->approval_status) {
                                        \App\Models\PhysicalCount::APPROVAL_APPROVED => 'asvi-dot-success',
                                        \App\Models\PhysicalCount::APPROVAL_REJECTED => 'asvi-dot-danger',
                                        default => 'asvi-dot-warning',
                                    };
                                @endphp
                                <span class="asvi-status">
                                    <span class="asvi-dot {{ $dot }}"></span>{{ ucfirst($count->approval_status) }}
                                </span>
                            </td>
                            @can('access-admin')
                                <td class="text-end text-nowrap">
                                    @if($count->approval_status === \App\Models\PhysicalCount::APPROVAL_PENDING)
                                        <form method="POST" action="{{ route('physical-count.counts.approve', $count) }}" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-success">Approve</button>
                                        </form>
                                        <button type="button"
                                                class="btn btn-sm btn-outline-danger"
                                                data-bs-toggle="modal"
                                                data-bs-target="#rejectCountModal"
                                                data-reject-action="{{ route('physical-count.counts.reject', $count) }}"
                                                data-reject-label="{{ $item->name ?? $count->count_number }}">
                                            Reject
                                        </button>
                                    @else
                                        <span class="small text-muted">—</span>
                                    @endif
                                </td>
                            @endcan
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    @can('access-admin')
        <div class="modal fade" id="rejectCountModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <form method="POST" id="rejectCountForm" action="">
                        @csrf
                        <div class="modal-header">
                            <h5 class="modal-title fw-bold">Reject Count Variance</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <p class="small text-muted">Rejecting <strong id="rejectCountLabel">item</strong> asks staff for a recount and leaves stock unchanged.</p>
                            <label for="count_review_notes" class="form-label small fw-semibold">Reason / Recount Note <span class="text-danger">*</span></label>
                            <textarea id="count_review_notes" name="review_notes" rows="2" class="form-control" required></textarea>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-danger">Confirm Reject</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    @endcan
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const modal = document.getElementById('rejectCountModal');
    if (modal) {
        modal.addEventListener('show.bs.modal', (event) => {
            const btn = event.relatedTarget;
            if (!btn) return;
            document.getElementById('rejectCountForm').setAttribute('action', btn.dataset.rejectAction || '');
            document.getElementById('rejectCountLabel').textContent = btn.dataset.rejectLabel || '';
            document.getElementById('count_review_notes').value = '';
        });
    }
});
</script>
@endpush
