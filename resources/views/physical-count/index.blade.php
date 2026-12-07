@extends('layouts.app')

@section('title', 'Physical Count')
@section('page-title', 'Physical Count')
@section('page-subtitle', 'Blind warehouse stock count — system quantities stay hidden until submitted')

@section('content')
    <div class="row g-4">
        {{-- Blind Count Form --}}
        <div class="col-12 col-xl-7">
            <div class="asvi-card p-3 p-md-4">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div>
                        <h2 class="h5 fw-bold mb-0">New Blind Count</h2>
                        <div class="small text-muted">Blank rows are skipped. Variances go to Admin for approval.</div>
                    </div>
                    <span class="badge asvi-role-badge px-2 py-1" id="countProgressBadge">
                        0 of {{ $items->count() }} entered
                    </span>
                </div>

                {{-- Category Filter --}}
                <form method="GET" action="{{ route('physical-count.index') }}" class="row g-2 align-items-end mb-3">
                    <div class="col-12 col-sm-6">
                        <label for="catFilter" class="form-label small fw-semibold mb-1">Filter by Category</label>
                        <select id="catFilter" name="category_id" class="form-select form-select-sm" onchange="this.form.submit()">
                            <option value="">All categories</option>
                            @foreach($categories as $category)
                                <option value="{{ $category->id }}" {{ $categoryId === $category->id ? 'selected' : '' }}>
                                    {{ $category->name }} ({{ $category->code }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-12 col-sm-6">
                        <label for="countItemSearch" class="form-label small fw-semibold mb-1">Quick Search</label>
                        <input type="text" id="countItemSearch" class="form-control form-control-sm" placeholder="Filter visible rows by name or code...">
                    </div>
                </form>

                <form method="POST" action="{{ route('physical-count.store') }}" novalidate>
                    @csrf
                    <input type="hidden" name="category_id" value="{{ $categoryId > 0 ? $categoryId : '' }}">

                    <div class="row g-2 mb-3">
                        <div class="col-12 col-sm-4">
                            <label for="count_date" class="form-label small fw-semibold mb-1">Count Date <span class="text-danger">*</span></label>
                            <input type="date"
                                   id="count_date"
                                   name="count_date"
                                   max="{{ now()->toDateString() }}"
                                   value="{{ old('count_date', now()->toDateString()) }}"
                                   class="form-control form-control-sm @error('count_date') is-invalid @enderror"
                                   required>
                            @error('count_date')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                        <div class="col-12 col-sm-8">
                            <label for="count_notes" class="form-label small fw-semibold mb-1">Session Notes</label>
                            <input type="text" id="count_notes" name="notes" value="{{ old('notes') }}" class="form-control form-control-sm" placeholder="e.g. Monthly cycle count">
                        </div>
                    </div>

                    @error('counts')
                        <div class="alert alert-danger small py-2">{{ $message }}</div>
                    @enderror

                    <div class="table-responsive mb-3" style="max-height: 440px; overflow-y: auto;">
                        <table class="table asvi-table table-hover mb-0" id="blindCountTable">
                            <thead class="sticky-top">
                                <tr>
                                    <th>Code</th>
                                    <th>Item</th>
                                    <th>Unit</th>
                                    <th class="asvi-num" style="width: 140px;">Counted Qty</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($items as $item)
                                    @php
                                        $allowDecimals = \App\Models\Item::allowsDecimals($item->unit);
                                    @endphp
                                    <tr data-search="{{ strtolower($item->sku . ' ' . $item->name) }}">
                                        <td class="font-monospace small text-nowrap">{{ $item->sku }}</td>
                                        <td>
                                            <div class="small fw-semibold">{{ $item->name }}</div>
                                            <div class="text-muted" style="font-size: 0.72rem;">{{ $item->category->name ?? '' }}</div>
                                        </td>
                                        <td class="small font-monospace">{{ $item->unit }}</td>
                                        <td class="text-end">
                                            <input type="number"
                                                   name="counts[{{ $item->id }}]"
                                                   value="{{ old("counts.{$item->id}") }}"
                                                   min="0"
                                                   step="{{ $allowDecimals ? '0.01' : '1' }}"
                                                   class="form-control form-control-sm text-end blind-qty-input @error("counts.{$item->id}") is-invalid @enderror"
                                                   placeholder="—">
                                            @error("counts.{$item->id}")
                                                <div class="invalid-feedback d-block text-start">{{ $message }}</div>
                                            @enderror
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" class="text-center small text-muted py-4">No active items found.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    <div class="d-flex justify-content-end pt-2 border-top">
                        <button type="submit" class="btn btn-asvi-primary px-4">
                            <i class="bi bi-check2-square me-1"></i>Submit Blind Count
                        </button>
                    </div>
                </form>
            </div>
        </div>

        {{-- Count Sessions History --}}
        <div class="col-12 col-xl-5">
            <div class="asvi-card p-3 p-md-4 h-100">
                <h2 class="h5 fw-bold mb-3">Count Sessions</h2>

                @if($sessions->isEmpty())
                    <p class="small text-muted mb-0">No physical count sessions submitted yet.</p>
                @else
                    <div class="list-group">
                        @foreach($sessions as $session)
                            <a href="{{ route('physical-count.show', $session) }}" class="list-group-item list-group-item-action">
                                <div class="d-flex justify-content-between align-items-center">
                                    <span class="asvi-code fw-semibold">{{ $session->session_number }}</span>
                                    @if($session->pending_variances_count > 0)
                                        <span class="asvi-status">
                                            <span class="asvi-dot asvi-dot-warning"></span>{{ $session->pending_variances_count }} pending approval
                                        </span>
                                    @else
                                        <span class="asvi-status">
                                            <span class="asvi-dot asvi-dot-success"></span>{{ ucwords(str_replace('_', ' ', $session->status)) }}
                                        </span>
                                    @endif
                                </div>
                                <div class="small mt-1">
                                    {{ $session->count_date?->format('M j, Y') }} &middot; {{ $session->counts_count }} items counted
                                </div>
                                <div class="small text-muted">
                                    By {{ $session->conductor->name ?? 'Staff' }}
                                    @if($session->category)
                                        &middot; {{ $session->category->name }}
                                    @endif
                                </div>
                            </a>
                        @endforeach
                    </div>

                    @if($sessions->hasPages())
                        <div class="mt-3">{{ $sessions->links() }}</div>
                    @endif
                @endif
            </div>
        </div>
    </div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const searchInput = document.getElementById('countItemSearch');
    const rows = document.querySelectorAll('#blindCountTable tbody tr[data-search]');
    const qtyInputs = document.querySelectorAll('.blind-qty-input');
    const progressBadge = document.getElementById('countProgressBadge');

    const updateProgress = () => {
        if (!progressBadge) return;
        let entered = 0;
        qtyInputs.forEach((input) => {
            if (input.value !== '') entered++;
        });
        progressBadge.textContent = `${entered} of ${qtyInputs.length} entered`;
    };

    qtyInputs.forEach((input) => input.addEventListener('input', updateProgress));
    updateProgress();

    if (searchInput) {
        searchInput.addEventListener('input', () => {
            const q = searchInput.value.trim().toLowerCase();
            rows.forEach((row) => {
                row.classList.toggle('d-none', q !== '' && !row.dataset.search.includes(q));
            });
        });
    }
});
</script>
@endpush
