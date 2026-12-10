@extends('layouts.app')

@section('title', $item->name)
@section('page-title', $item->name)
@section('page-subtitle', 'Code: ' . $item->sku)

@section('content')
    <div class="mb-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
        <a href="{{ route('items.index') }}" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i>Back to Inventory List
        </a>

        @if(! config('inventory.sheet_is_master'))
        @can('update', $item)
            <a href="{{ route('items.index', ['q' => $item->sku]) }}" class="btn btn-asvi-primary btn-sm">
                <i class="bi bi-pencil me-1"></i>Edit in Inventory List
            </a>
        @endcan
        @endif
    </div>

    <div class="row g-3 mb-4">
        <div class="col-12 col-lg-7">
            <div class="asvi-card p-4 h-100">
                <div class="d-flex justify-content-between align-items-start gap-2 mb-3">
                    <div>
                        <span class="font-monospace small text-muted">{{ $item->sku }}</span>
                        <h2 class="h5 fw-bold mb-0">{{ $item->name }}</h2>
                    </div>
                    <div>
                        @php
                            $badgeClass = match ($item->stock_status) {
                                'In stock' => 'text-bg-success',
                                'Below minimum' => 'text-bg-warning',
                                default => 'text-bg-danger',
                            };
                        @endphp
                        <span class="badge {{ $badgeClass }}">{{ $item->stock_status }}</span>
                        @unless($item->is_active)
                            <span class="badge text-bg-secondary ms-1">Inactive</span>
                        @endunless
                    </div>
                </div>

                <p class="text-muted mb-3">
                    {{ $item->description ?: 'No description provided.' }}
                </p>

                <div class="row g-3 small">
                    <div class="col-6 col-sm-4">
                        <div class="text-muted">Category</div>
                        <div class="fw-semibold">
                            {{ $item->category->name ?? 'Uncategorized' }}
                            @if($item->subcategory)
                                <span class="text-muted fw-normal">/ {{ $item->subcategory->name }}</span>
                            @endif
                        </div>
                    </div>
                    <div class="col-6 col-sm-4">
                        <div class="text-muted">Unit</div>
                        <div class="fw-semibold font-monospace">{{ $item->unit }}</div>
                    </div>
                    <div class="col-6 col-sm-4">
                        <div class="text-muted">Min / Reorder Qty</div>
                        <div class="fw-semibold">
                            {{ (float) $item->min_stock_level > 0 ? \App\Models\Item::formatQuantity($item->min_stock_level, $item->unit) : '—' }}
                            /
                            {{ $item->reorder_qty !== null ? \App\Models\Item::formatQuantity($item->reorder_qty, $item->unit) : '—' }}
                            {{ $item->unit }}
                        </div>
                    </div>
                    <div class="col-6 col-sm-4">
                        <div class="text-muted">Brand / Model</div>
                        <div class="fw-semibold">{{ collect([$item->brand, $item->model])->filter()->implode(' · ') ?: '—' }}</div>
                    </div>
                    <div class="col-6 col-sm-4">
                        <div class="text-muted">Spec</div>
                        <div class="fw-semibold">{{ $item->spec ?: '—' }}</div>
                    </div>
                    <div class="col-6 col-sm-4">
                        <div class="text-muted">Default Supplier / Old Name</div>
                        <div class="fw-semibold">
                            {{ $item->defaultSupplier->name ?? '—' }}
                            @if($item->old_name)
                                <div class="small text-muted fw-normal">Old: {{ $item->old_name }}</div>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12 col-lg-5">
            <div class="asvi-card p-4 h-100 d-flex flex-column justify-content-center">
                <div class="row g-3">
                    <div class="col-6">
                        <div class="small text-muted text-uppercase fw-semibold">On Hand</div>
                        <div class="h3 fw-bold mb-0" style="color: var(--asvi-navy);">
                            {{ \App\Models\Item::formatQuantity($item->current_stock, $item->unit) }}
                            <span class="fs-6 fw-normal text-muted">{{ $item->unit }}</span>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="small text-muted text-uppercase fw-semibold">Available</div>
                        <div class="h3 fw-bold mb-0 text-success">
                            {{ \App\Models\Item::formatQuantity($item->available_stock, $item->unit) }}
                            <span class="fs-6 fw-normal text-muted">{{ $item->unit }}</span>
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="small text-muted text-uppercase fw-semibold">Reserved</div>
                        <div class="h5 fw-semibold mb-0">
                            {{ \App\Models\Item::formatQuantity($item->reserved_stock, $item->unit) }} {{ $item->unit }}
                        </div>
                    </div>
                    <div class="col-6">
                        <div class="small text-muted text-uppercase fw-semibold">Quarantine</div>
                        <div class="h5 fw-semibold mb-0 text-warning">
                            {{ \App\Models\Item::formatQuantity($item->quarantine_stock, $item->unit) }} {{ $item->unit }}
                        </div>
                    </div>
                </div>
                <div class="small text-muted mt-3 pt-2 border-top">
                    Stock balances update only through recorded stock transactions.
                </div>
            </div>
        </div>
    </div>

    <div class="asvi-card p-3 p-md-4 mb-4">
        <div class="d-flex flex-column flex-sm-row align-items-center gap-3">
            <img src="{{ route('items.qr.image', $item) }}" alt="QR code for {{ $item->sku }}" width="150" height="150" class="border rounded p-1 bg-white flex-shrink-0">
            <div class="flex-grow-1 text-center text-sm-start">
                <h3 class="h6 fw-bold mb-1">QR Code</h3>
                <div class="font-monospace fw-semibold">{{ $item->qr_code }}</div>
                <div class="small text-muted mb-3">Permanent for this item. It stays the same when the item is edited, so printed labels keep working.</div>
                <div class="d-flex flex-wrap gap-2 justify-content-center justify-content-sm-start">
                    <button type="button" class="btn btn-sm btn-outline-secondary"
                            data-qr-image="{{ route('items.qr.image', $item) }}" data-qr-download="{{ route('items.qr.download', $item) }}"
                            data-qr-label="{{ route('items.qr.label', $item) }}" data-qr-sku="{{ $item->sku }}"
                            data-qr-name="{{ $item->name }}" data-qr-code="{{ $item->qr_code }}"><i class="bi bi-arrows-fullscreen me-1"></i>View</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary"
                            onclick="asviDownloadQrPng(@js(route('items.qr.image', $item)), @js(\Illuminate\Support\Str::slug($item->sku ?: 'item').'-qr.png'))"><i class="bi bi-download me-1"></i>Download</button>
                    <a href="{{ route('items.qr.label', ['item' => $item, 'print' => 1]) }}" target="_blank" rel="noopener" class="btn btn-sm btn-asvi-primary"><i class="bi bi-printer me-1"></i>Print label</a>
                </div>
            </div>
        </div>
    </div>

    <div class="asvi-card p-3 p-md-4">
        <h3 class="h6 fw-bold mb-3">Stock Transaction History</h3>

        @if($transactions->isEmpty())
            <p class="small text-muted mb-0">No stock transactions recorded for this item.</p>
        @else
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Date</th>
                            <th>Type</th>
                            <th class="text-end">Qty</th>
                            <th class="text-end">Balance After</th>
                            <th>Project / Supplier</th>
                            <th>Reference</th>
                            <th>Received / Issued / Approved By</th>
                            <th>Notes</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($transactions as $tx)
                            <tr>
                                <td class="small text-nowrap">{{ ($tx->transaction_date ?? $tx->created_at)?->format('Y-m-d') }}</td>
                                <td class="text-nowrap">
                                    <span class="badge text-bg-light border text-dark text-uppercase">{{ $tx->type }}</span>
                                    @if($tx->is_opening_balance)
                                        <span class="badge asvi-role-badge ms-1">Opening</span>
                                    @endif
                                    @if($tx->is_quarantine)
                                        <span class="badge text-bg-warning ms-1">Quarantine</span>
                                    @endif
                                    @if($tx->sheet_tab)
                                        <div class="text-muted" style="font-size: var(--asvi-font-label);">Sheet: {{ $tx->sheet_tab }} row {{ $tx->sheet_row }}</div>
                                    @endif
                                    @if($tx->reason)
                                        <div class="small">{{ $tx->reason }}</div>
                                    @endif
                                </td>
                                <td class="text-end fw-semibold text-nowrap">
                                    {{ \App\Models\Item::formatQuantity($tx->quantity, $item->unit) }}
                                </td>
                                <td class="text-end text-nowrap">
                                    {{ \App\Models\Item::formatQuantity($tx->balance_after, $item->unit) }}
                                </td>
                                <td class="small">
                                    {{ $tx->project->name ?? $tx->supplier->name ?? '—' }}
                                </td>
                                <td class="small font-monospace">{{ $tx->reference ?? '—' }}</td>
                                <td class="small">{{ $tx->handled_by ?? $tx->user->name ?? 'System' }}</td>
                                <td class="small text-muted">{{ $tx->notes ?? '—' }}</td>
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
    @include('items.partials.qr-modal')
@endsection
