@extends('layouts.app')

@section('title', $receipt->dr_number)
@section('page-title', 'Delivery Receipt ' . $receipt->dr_number)
@section('page-subtitle', 'Apollo Solar Ventures Inc.')

@section('content')
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3 no-print">
        <a href="{{ route('issue-release.index') }}" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i>Back
        </a>

        <div class="d-flex gap-2">
            @can('access-admin')
                @if($receipt->status === \App\Models\DeliveryReceipt::STATUS_ISSUED)
                    <button type="button"
                            class="btn btn-outline-danger btn-sm"
                            data-bs-toggle="modal"
                            data-bs-target="#voidShowDrModal">
                        Void DR
                    </button>
                @endif
            @endcan

            <button type="button" class="btn btn-asvi-primary btn-sm" onclick="window.print()">
                <i class="bi bi-printer me-1"></i>Print
            </button>
        </div>
    </div>

    {{-- A4 Business Document --}}
    <div class="asvi-dr-doc">
        @if($receipt->status === \App\Models\DeliveryReceipt::STATUS_VOIDED)
            <div class="asvi-dr-void-watermark">VOIDED</div>
        @endif

        {{-- Document Header --}}
        <div class="d-flex justify-content-between align-items-start gap-3 pb-3 mb-3 border-bottom border-dark">
            <div class="d-flex align-items-center gap-3">
                <img src="{{ asset('images/asvi-logo.png') }}" alt="Apollo Solar Ventures Inc." width="60" height="60">
                <div>
                    <div class="fw-bold" style="font-size: 1.05rem;">Apollo Solar Ventures Inc.</div>
                    <div class="small text-muted">Main Store &amp; Warehouse Operations</div>
                </div>
            </div>

            <div class="text-end">
                <div class="fw-bold text-uppercase" style="font-size: 1.15rem; letter-spacing: 0.04em;">DELIVERY RECEIPT</div>
                <div class="font-monospace fw-bold">{{ $receipt->dr_number }}</div>
                <div class="small">Date: {{ $receipt->released_date?->format('F j, Y') }}</div>
                @if($receipt->status === \App\Models\DeliveryReceipt::STATUS_VOIDED)
                    <div class="small fw-bold text-danger text-uppercase mt-1">Status: VOIDED</div>
                @endif
            </div>
        </div>

        @if($receipt->status === \App\Models\DeliveryReceipt::STATUS_VOIDED)
            <div class="border border-dark p-2 mb-3 small">
                <strong>VOIDED:</strong> By {{ $receipt->voider->name ?? 'Admin' }} on {{ $receipt->voided_at?->format('M j, Y H:i') }}.
                Reason: {{ $receipt->void_reason }}
            </div>
        @endif

        {{-- Two-Column Metadata Block --}}
        <div class="row g-2 mb-3 pb-2 border-bottom small">
            <div class="col-12 col-sm-6">
                <div><span class="text-muted">Project:</span> <strong>{{ $receipt->project->name ?? '—' }}</strong></div>
                <div><span class="text-muted">Site / Location:</span> {{ $receipt->project->location ?? '—' }}</div>
                <div><span class="text-muted">Released To:</span> <strong>{{ $receipt->released_to_name ?? $receipt->releasedToUser->name ?? '—' }}</strong></div>
            </div>
            <div class="col-12 col-sm-6">
                <div><span class="text-muted">Prepared By:</span> <strong>{{ $receipt->creator->name ?? $receipt->issuer->name ?? '—' }}</strong></div>
                @if($receipt->approver)
                    <div><span class="text-muted">Approved By:</span> <strong>{{ $receipt->approver->name }}</strong> ({{ $receipt->approved_at?->format('M j, Y H:i') }})</div>
                @endif
                <div>
                    <span class="text-muted">Request No.:</span>
                    @if($receipt->materialRequest)
                        <span class="font-monospace fw-semibold">{{ $receipt->materialRequest->request_number }}</span>
                    @elseif($receipt->is_direct_purchase && $receipt->supplierReceipt)
                        Direct Purchase (Supplier DR {{ $receipt->supplierReceipt->dr_number }})
                    @else
                        Manual Store Release
                    @endif
                </div>
            </div>
        </div>

        {{-- Bordered Items Table --}}
        <div class="table-responsive mb-3">
            <table class="table table-bordered table-sm align-middle mb-0" style="border-color: #333;">
                <thead>
                    <tr>
                        <th style="width: 42px;">No.</th>
                        <th style="width: 135px;">Code</th>
                        <th>Description</th>
                        <th style="width: 70px;">Unit</th>
                        <th class="text-end" style="width: 90px;">Qty</th>
                        <th style="width: 160px;">Remarks</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($receipt->items as $idx => $line)
                        <tr>
                            <td>{{ $idx + 1 }}</td>
                            <td class="font-monospace">{{ $line->item->sku ?? '—' }}</td>
                            <td>
                                {{ $line->item->name ?? 'Item' }}
                                @if($line->item?->spec)
                                    <span class="small text-muted">({{ $line->item->spec }})</span>
                                @endif
                            </td>
                            <td class="font-monospace">{{ $line->item->unit ?? '' }}</td>
                            <td class="asvi-num fw-bold">
                                {{ \App\Models\Item::formatQuantity($line->quantity, $line->item?->unit) }}
                            </td>
                            <td class="small">{{ $line->materialRequestItem?->notes ?? '' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        {{-- Notes Area --}}
        <div class="border p-2 mb-4 small" style="min-height: 44px; border-color: #999 !important;">
            <strong>Notes:</strong> {{ $receipt->notes ?: 'None' }}
        </div>

        {{-- Signature Lines --}}
        <div class="row g-4 pt-4 mt-2 small">
            <div class="col-4">
                <div class="mb-4">&nbsp;</div>
                <div class="border-top border-dark pt-1">
                    <strong>Released by:</strong> {{ $receipt->issuer->name ?? '________________' }}
                </div>
            </div>
            <div class="col-4">
                <div class="mb-4">&nbsp;</div>
                <div class="border-top border-dark pt-1">
                    <strong>Received by:</strong> {{ $receipt->released_to_name ?? $receipt->releasedToUser->name ?? '________________' }}
                </div>
            </div>
            <div class="col-4">
                <div class="mb-4">&nbsp;</div>
                <div class="border-top border-dark pt-1">
                    <strong>Date:</strong> {{ $receipt->released_date?->format('M j, Y') ?? '________________' }}
                </div>
            </div>
        </div>
    </div>

    @can('access-admin')
        @if($receipt->status === \App\Models\DeliveryReceipt::STATUS_ISSUED)
            <x-form-modal id="voidShowDrModal"
                          title="Void {{ $receipt->dr_number }}"
                          :action="route('issue-release.void', $receipt)"
                          method="POST"
                          size="lg"
                          submitLabel="Confirm Void"
                          :autoOpen="$errors->has('void_reason')">
                <p class="small mb-2">Voiding marks this DR as voided and restores issued stock via adjustment transactions.</p>
                <label for="show_void_reason" class="form-label">Reason <span class="text-danger">*</span></label>
                <textarea id="show_void_reason" name="void_reason" rows="2" class="form-control form-control-sm @error('void_reason') is-invalid @enderror" required>{{ old('void_reason') }}</textarea>
                @error('void_reason') <div class="invalid-feedback">{{ $message }}</div> @enderror
            </x-form-modal>
        @endif
    @endcan
@endsection
