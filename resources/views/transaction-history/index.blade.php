@extends('layouts.app')

@section('title', 'Transaction History')
@section('page-title', 'Transaction History')
@section('page-subtitle', $transactions->total() . ' movements found · nothing is ever deleted')

@section('content')
    <div class="asvi-card p-3 p-md-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
            <div>
                <h2 class="h5 fw-bold mb-0">Stock Ledger</h2>
                <div class="small text-muted">
                    Showing {{ $transactions->firstItem() ?? 0 }}–{{ $transactions->lastItem() ?? 0 }} of {{ $transactions->total() }}
                </div>
            </div>

            <div class="d-flex flex-wrap gap-2">
                <button type="button" class="btn btn-outline-secondary btn-sm" id="copyExcelBtn">
                    <i class="bi bi-clipboard me-1"></i>Copy for Excel
                </button>
                <a href="{{ route('transaction-history.export', request()->query()) }}" class="btn btn-asvi-primary btn-sm">
                    <i class="bi bi-download me-1"></i>Download CSV
                </a>
            </div>
        </div>

        {{-- Filters --}}
        <form method="GET" action="{{ route('transaction-history.index') }}" class="row g-2 align-items-end mb-4">
            <div class="col-12 col-lg-3">
                <label for="q" class="form-label small fw-semibold mb-1">Search</label>
                <input type="text" id="q" name="q" value="{{ $search }}" class="form-control form-control-sm" placeholder="Item, code, DR, project, supplier, person...">
            </div>

            <div class="col-12 col-sm-6 col-lg-2">
                <label for="project_id" class="form-label small fw-semibold mb-1">Project</label>
                <select id="project_id" name="project_id" class="form-select form-select-sm">
                    <option value="">All projects</option>
                    @foreach($projects as $project)
                        <option value="{{ $project->id }}" {{ $projectId === $project->id ? 'selected' : '' }}>
                            {{ $project->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="col-6 col-sm-6 col-lg-2">
                <label for="type" class="form-label small fw-semibold mb-1">Type</label>
                <select id="type" name="type" class="form-select form-select-sm">
                    <option value="">All types</option>
                    @foreach($types as $typeOption)
                        <option value="{{ $typeOption }}" {{ $type === $typeOption ? 'selected' : '' }}>
                            {{ ucfirst($typeOption) }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="col-6 col-sm-4 col-lg-1">
                <label for="from_date" class="form-label small fw-semibold mb-1">From</label>
                <input type="date" id="from_date" name="from_date" value="{{ $fromDate }}" class="form-control form-control-sm">
            </div>

            <div class="col-6 col-sm-4 col-lg-1">
                <label for="to_date" class="form-label small fw-semibold mb-1">To</label>
                <input type="date" id="to_date" name="to_date" value="{{ $toDate }}" class="form-control form-control-sm">
            </div>

            <div class="col-6 col-sm-4 col-lg-1">
                <label for="per_page" class="form-label small fw-semibold mb-1">Rows</label>
                <select id="per_page" name="per_page" class="form-select form-select-sm" onchange="this.form.submit()">
                    @foreach([10, 25, 50, 100] as $size)
                        <option value="{{ $size }}" {{ $perPage === $size ? 'selected' : '' }}>{{ $size }}</option>
                    @endforeach
                </select>
            </div>

            <div class="col-12 col-lg-2 d-flex gap-1">
                <button type="submit" class="btn btn-outline-secondary btn-sm flex-grow-1">Filter</button>
                @if($search !== '' || $projectId > 0 || $type !== '' || $fromDate !== '' || $toDate !== '')
                    <a href="{{ route('transaction-history.index') }}" class="btn btn-outline-secondary btn-sm" title="Reset">
                        <i class="bi bi-x-lg"></i>
                    </a>
                @endif
            </div>
        </form>

        @if($transactions->isEmpty())
            <div class="text-center py-4 border rounded small text-muted">
                No stock transactions match your current filters.
            </div>
        @else
            <div class="table-responsive">
                <table class="table asvi-table table-hover mb-0" id="txHistoryTable">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Type</th>
                            <th>Item</th>
                            <th class="asvi-num">Qty</th>
                            <th>Project / Supplier</th>
                            <th>Details</th>
                            <th>By</th>
                            <th class="asvi-num">Unit Cost</th>
                            @can('access-admin')
                                <th class="text-end">Action</th>
                            @endcan
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($transactions as $tx)
                            @php
                                $item = $tx->item;
                                $isIssue = $tx->type === \App\Models\StockTransaction::TYPE_ISSUE;
                                $signedDisplay = $isIssue
                                    ? '-'.\App\Models\Item::formatQuantity($tx->quantity, $item?->unit)
                                    : (((float) $tx->quantity > 0 ? '+' : '').\App\Models\Item::formatQuantity($tx->quantity, $item?->unit));
                                $qtyClass = ($isIssue || (float) $tx->quantity < 0) ? 'text-danger' : 'text-success';
                            @endphp
                            <tr class="{{ $tx->isReversed() ? 'opacity-75' : '' }}">
                                <td class="text-nowrap">
                                    <div>{{ ($tx->transaction_date ?? $tx->created_at)?->format('M j, Y') }}</div>
                                    <div class="asvi-code text-muted" style="font-size: 0.72rem;">{{ $tx->reference ?? 'TX-'.$tx->id }}</div>
                                </td>
                                <td class="text-nowrap">
                                    <span class="asvi-code text-uppercase fw-semibold">{{ $tx->type }}</span>
                                    @if($tx->is_quarantine)
                                        <span class="asvi-status ms-1"><span class="asvi-dot asvi-dot-warning"></span>Quarantine</span>
                                    @endif
                                    @if($tx->isReversed())
                                        <span class="asvi-status ms-1"><span class="asvi-dot asvi-dot-danger"></span>Reversed</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="fw-semibold">{{ $item->name ?? 'Item' }}</div>
                                    <div class="asvi-code text-muted" style="font-size: 0.72rem;">{{ $item->sku ?? '' }}</div>
                                </td>
                                <td class="asvi-num fw-bold {{ $qtyClass }}">
                                    {{ $signedDisplay }} <span class="fw-normal text-muted" style="font-size: var(--asvi-font-label);">{{ $item->unit ?? '' }}</span>
                                </td>
                                <td>
                                    {{ $tx->project->name ?? $tx->supplier->name ?? '—' }}
                                </td>
                                <td class="text-muted">
                                    @if($tx->reason)<span class="fw-semibold text-body">{{ $tx->reason }}</span> · @endif{{ $tx->condition ? ucfirst($tx->condition).' · ' : '' }}{{ $tx->notes ?? '—' }}
                                    @if($tx->sheet_tab)
                                        <div style="font-size: 0.75rem;">Sheet: {{ $tx->sheet_tab }} row {{ $tx->sheet_row }}</div>
                                    @endif
                                    @if($tx->isReversed())
                                        <div class="text-danger" style="font-size: 0.75rem;">
                                            Reversed by {{ $tx->reverser->name ?? 'Admin' }}: {{ $tx->reversal_reason }}
                                        </div>
                                    @endif
                                </td>
                                <td>{{ $tx->handled_by ?? $tx->user->name ?? 'System' }}</td>
                                <td class="asvi-num">
                                    {{ $tx->unit_cost !== null ? '₱'.number_format((float) $tx->unit_cost, 2) : '—' }}
                                </td>
                                @can('access-admin')
                                    <td class="text-end text-nowrap">
                                        @if(! $tx->isReversed() && $tx->reversed_transaction_id === null)
                                            <button type="button"
                                                    class="btn btn-sm btn-outline-secondary"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#reverseTxModal"
                                                    data-reverse-action="{{ route('transaction-history.reverse', $tx) }}"
                                                    data-reverse-label="TX #{{ $tx->id }} ({{ $item->sku ?? '' }} {{ $signedDisplay }})">
                                                Reverse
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

            @if($transactions->hasPages())
                <div class="mt-3">{{ $transactions->links() }}</div>
            @endif
        @endif
    </div>

    @can('access-admin')
        <div class="modal fade" id="reverseTxModal" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <form method="POST" id="reverseTxForm" action="">
                        @csrf
                        <div class="modal-header">
                            <h5 class="modal-title fw-bold">Reverse Transaction</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            <p class="small text-muted">
                                Reversing <strong id="reverseTxLabel">transaction</strong> creates an opposite adjustment transaction. Nothing is ever deleted.
                            </p>
                            <label for="reversal_reason" class="form-label small fw-semibold">Reason for reversal <span class="text-danger">*</span></label>
                            <textarea id="reversal_reason" name="reversal_reason" rows="2" class="form-control" required></textarea>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-danger">Confirm Reverse</button>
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
    const reverseModal = document.getElementById('reverseTxModal');
    if (reverseModal) {
        reverseModal.addEventListener('show.bs.modal', (event) => {
            const btn = event.relatedTarget;
            if (!btn) return;
            document.getElementById('reverseTxForm').setAttribute('action', btn.dataset.reverseAction || '');
            document.getElementById('reverseTxLabel').textContent = btn.dataset.reverseLabel || '';
            document.getElementById('reversal_reason').value = '';
        });
    }

    const copyBtn = document.getElementById('copyExcelBtn');
    const table = document.getElementById('txHistoryTable');
    if (copyBtn && table) {
        copyBtn.addEventListener('click', async () => {
            const lines = [];
            table.querySelectorAll('tr').forEach((tr) => {
                const cells = Array.from(tr.querySelectorAll('th, td'))
                    .slice(0, 8)
                    .map((cell) => cell.innerText.replace(/\s+/g, ' ').trim());
                lines.push(cells.join('\t'));
            });
            try {
                await navigator.clipboard.writeText(lines.join('\n'));
                const prev = copyBtn.innerHTML;
                copyBtn.innerHTML = '<i class="bi bi-check2 me-1"></i>Copied!';
                setTimeout(() => { copyBtn.innerHTML = prev; }, 2000);
            } catch {
                alert('Clipboard copy is not available in this browser context.');
            }
        });
    }
});
</script>
@endpush
