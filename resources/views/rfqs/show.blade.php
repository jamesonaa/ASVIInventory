@extends('layouts.app')

@section('title', $rfq->rfq_no)
@section('page-title', 'RFQ')
@section('page-subtitle', $rfq->rfq_no.' to '.$rfq->supplier->name)

@php
    use App\Models\Item;
    use App\Models\Rfq;
    $booked = $rfq->jobOrder->status === 'booked';
    $open = $rfq->status !== 'cancelled';
    $canReply = in_array($rfq->status, ['sent', 'replied'], true);
    $peso = fn ($v) => $v === null ? '—' : number_format((float) $v, 2);
    $supplierBag = $errors->getBag('supplier'.$rfq->supplier_id);
@endphp

@section('content')
    <div class="asvi-page-header">
        <div>
            <div class="asvi-page-context"><a href="{{ route('job-orders.show', $rfq->jobOrder) }}">{{ $rfq->jobOrder->job_order_no }} {{ $rfq->jobOrder->client_name }}</a> &rsaquo; {{ $rfq->rfq_no }}</div>
            <h2 class="h1 mb-1">{{ $rfq->supplier->name }}</h2>
            <div class="small text-muted"><span class="font-monospace">{{ $rfq->rfq_no }}</span> <span class="badge text-bg-{{ $rfq->statusColor() }}">{{ $rfq->statusLabel() }}</span>
                @if($rfq->sent_at) sent {{ $rfq->sent_at->timezone('Asia/Manila')->format('M j, Y g:i A') }}@endif</div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('rfqs.pdf', $rfq) }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary"><i class="bi bi-file-earmark-pdf me-1"></i>Open PDF</a>
            @if($rfq->status === 'replied' && $rfq->jobOrder->isActive())
                <a href="{{ route('purchase-orders.create', ['rfq' => $rfq->id]) }}" class="btn btn-sm btn-asvi-primary"><i class="bi bi-receipt me-1"></i>Create PO</a>
            @endif
            @if($open)<form method="POST" action="{{ route('rfqs.cancel', $rfq) }}" onsubmit="return confirm('Cancel {{ $rfq->rfq_no }}?')">@csrf<button class="btn btn-sm btn-link text-danger">Cancel RFQ</button></form>@endif
        </div>
    </div>

    @if($open)
    <details class="asvi-card p-3 mb-3" @if(blank($rfq->supplier->email) || $supplierBag->any()) open @endif>
        <summary class="fw-bold small">Supplier details {{ blank($rfq->supplier->email) ? '(no email saved yet)' : '' }}</summary>
        @include('suppliers._contact-form', ['supplier' => $rfq->supplier])
    </details>
    @endif

    @if($rfq->isDraft())
        <form method="POST" action="{{ route('rfqs.update', $rfq) }}" class="asvi-card mb-3">
            @csrf @method('PUT')
            <div class="px-3 py-2 border-bottom fw-bold small">Items to quote</div>
            <div class="table-responsive"><table class="table asvi-table align-middle">
                <thead><tr><th>Item</th><th>Specs shown to the supplier</th><th class="text-end">Quantity</th>@if($seesPrices)<th class="text-end" style="width:10rem">Expected price<div class="fw-normal">not shown to the supplier</div></th>@endif<th class="text-center">Remove</th></tr></thead>
                <tbody>@foreach($rfq->lines as $l)
                    <tr><td>{{ $l->description }}</td>
                        <td><input type="text" name="lines[{{ $l->id }}][spec]" value="{{ old("lines.{$l->id}.spec", $l->spec) }}" maxlength="500" class="form-control form-control-sm" aria-label="Specs of {{ $l->description }}"></td>
                        <td class="asvi-num">{{ Item::formatQuantity($l->quantity, $l->unit) }} {{ $l->unit }}</td>
                        @if($seesPrices)<td><input type="number" name="lines[{{ $l->id }}][list_price]" value="{{ old("lines.{$l->id}.list_price", $l->list_price) }}" min="0.01" step="0.01" class="form-control form-control-sm text-end" aria-label="Expected price of {{ $l->description }}">@if($l->list_price_note)<div class="small text-muted text-end">{{ $l->list_price_note }}</div>@endif</td>@endif
                        <td class="text-center"><input type="checkbox" class="form-check-input" name="lines[{{ $l->id }}][remove]" value="1" aria-label="Remove {{ $l->description }}"></td></tr>
                @endforeach</tbody>
            </table></div>
            <div class="p-3 row g-2 align-items-end">
                <div class="col-6 col-md-3"><label class="form-label small fw-semibold mb-1" for="reply_by">Reply by</label><input type="date" id="reply_by" name="reply_by" min="{{ now()->toDateString() }}" value="{{ old('reply_by', $rfq->reply_by?->toDateString()) }}" class="form-control form-control-sm"></div>
                <div class="col-12 col-md"><label class="form-label small fw-semibold mb-1" for="notes">Note to the supplier (printed on the RFQ)</label><input type="text" id="notes" name="notes" maxlength="1000" value="{{ old('notes', $rfq->notes) }}" class="form-control form-control-sm"></div>
                <div class="col-auto"><button class="btn btn-sm btn-outline-primary">Save changes</button></div>
            </div>
        </form>
    @endif

    @if($open && $rfq->status !== 'replied')
        <div class="asvi-card p-3 mb-3">
            <h3 class="h5 fw-bold">{{ $rfq->isDraft() ? 'Email to the supplier' : 'Send again' }}</h3>
            @if($testRecipient)<div class="alert alert-warning py-2 small"><strong>Test mode:</strong> every email goes to {{ $testRecipient }}, not to the supplier.</div>@endif
            @if(! $booked)
                <div class="small text-muted">Accept and book <a href="{{ route('job-orders.show', $rfq->jobOrder) }}">{{ $rfq->jobOrder->job_order_no }}</a> first. Then you can send this RFQ.</div>
            @else
                @if(! $mailReady)<div class="alert alert-warning py-2 small">Gmail is not connected yet, so Send is off. You can open the PDF, send it yourself, then press "I sent it another way".</div>@endif
                <form method="POST" action="{{ route('rfqs.send', $rfq) }}" id="sendForm">
                    @csrf <input type="hidden" name="send_key" value="{{ $sendKey }}">
                    <div class="row g-2">
                        <div class="col-md-6"><label class="form-label small fw-semibold mb-1" for="to">To</label><input type="email" id="to" name="to" required maxlength="150" value="{{ old('to', $rfq->supplier->email) }}" class="form-control form-control-sm"></div>
                        <div class="col-md-6"><label class="form-label small fw-semibold mb-1" for="cc">Cc (optional)</label><input type="email" id="cc" name="cc" maxlength="150" value="{{ old('cc') }}" class="form-control form-control-sm"></div>
                        <div class="col-12"><label class="form-label small fw-semibold mb-1" for="subject">Subject</label><input type="text" id="subject" name="subject" required maxlength="200" value="{{ old('subject', $draft['subject']) }}" class="form-control form-control-sm"></div>
                        <div class="col-12"><label class="form-label small fw-semibold mb-1" for="body">Message</label><textarea id="body" name="body" required rows="14" maxlength="10000" class="form-control form-control-sm">{{ old('body', $draft['body']) }}</textarea></div>
                    </div>
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mt-2">
                        <span class="small text-muted"><i class="bi bi-paperclip"></i> {{ $rfq->rfq_no }}.pdf is attached</span>
                        <button class="btn btn-asvi-primary" @disabled(! $mailReady)><i class="bi bi-send me-1"></i>Send</button>
                    </div>
                </form>
                @if($rfq->isDraft())<form method="POST" action="{{ route('rfqs.mark-sent', $rfq) }}" class="text-end mt-2">@csrf<button class="btn btn-sm btn-link">I sent it another way</button></form>@endif
            @endif
        </div>
    @endif

    @if($canReply && ! $seesPrices)
        <div class="asvi-card p-3 mb-3 small">
            <div class="fw-bold mb-1">Supplier's reply</div>
            @if($rfq->status === 'replied')
                Received{{ $rfq->replied_at ? ' '.$rfq->replied_at->timezone('Asia/Manila')->format('M j, Y') : '' }}. You can press Create PO; the prices are filled in by the system and are not shown.
            @else
                Waiting for the supplier. Forward the quotation to the Admin, who records the prices. Create PO appears here after that.
            @endif
        </div>
    @elseif($canReply)
        <form method="POST" action="{{ route('rfqs.reply', $rfq) }}" class="asvi-card mb-3" id="replyForm">
            @csrf
            <div class="px-3 py-2 border-bottom fw-bold small">Supplier's reply</div>
            <div class="p-3 row g-2">
                <div class="col-6 col-md-3"><label class="form-label small fw-semibold mb-1" for="quote_no">Quotation no.</label><input type="text" id="quote_no" name="quote_no" maxlength="60" value="{{ old('quote_no', $rfq->quote_no) }}" class="form-control form-control-sm"></div>
                <div class="col-6 col-md-3"><label class="form-label small fw-semibold mb-1" for="quote_date">Quotation date</label><input type="date" id="quote_date" name="quote_date" max="{{ now()->toDateString() }}" value="{{ old('quote_date', $rfq->quote_date?->toDateString()) }}" class="form-control form-control-sm"></div>
                <div class="col-12 col-md-6"><label class="form-label small fw-semibold mb-1" for="vat_mode">VAT</label>
                    <select id="vat_mode" name="vat_mode" required class="form-select form-select-sm"><option value="">Choose</option>
                        @foreach(Rfq::VAT_MODES as $v => $l)<option value="{{ $v }}" @selected(old('vat_mode', $rfq->vat_mode) === $v)>{{ $l }}</option>@endforeach</select></div>
            </div>
            <div class="table-responsive"><table class="table asvi-table align-middle">
                <thead><tr><th>Item</th><th class="text-end">Quantity</th><th class="text-end" style="width:9rem">Unit price</th><th class="text-end">Unit VAT-ex</th><th class="text-end">Unit VAT-inc</th><th class="text-end">Total VAT-inc</th><th style="width:11rem">Warranty</th></tr></thead>
                <tbody>@foreach($rfq->lines as $l)
                    <tr class="reply-line" data-qty="{{ (float) $l->quantity }}"><td>{{ $l->description }}@if($l->list_price)<div class="small text-muted">Expected {{ $peso($l->list_price) }} ({{ $l->list_price_note }})</div>@endif</td><td class="asvi-num">{{ Item::formatQuantity($l->quantity, $l->unit) }} {{ $l->unit }}</td>
                        <td><input type="number" name="prices[{{ $l->id }}][unit_price]" value="{{ old("prices.{$l->id}.unit_price", $l->unit_price) }}" min="0" step="0.01" class="form-control form-control-sm text-end reply-price" aria-label="Unit price of {{ $l->description }}"></td>
                        <td class="asvi-num" data-ex>—</td><td class="asvi-num" data-inc>—</td><td class="asvi-num" data-total>—</td>
                        <td><input type="text" name="prices[{{ $l->id }}][warranty]" value="{{ old("prices.{$l->id}.warranty", $l->warranty) }}" maxlength="120" class="form-control form-control-sm" aria-label="Warranty of {{ $l->description }}" placeholder="e.g. 5 years"></td></tr>
                @endforeach</tbody>
                <tfoot><tr><td colspan="5" class="text-end fw-bold">Total VAT-inc (PHP)</td><td class="asvi-num fw-bold" id="replyTotal">—</td><td></td></tr></tfoot>
            </table></div>
            <div class="p-3 d-flex flex-wrap gap-2 align-items-end">
                <div class="flex-grow-1"><label class="form-label small fw-semibold mb-1" for="reply_notes">Notes (stock, lead time, terms)</label><input type="text" id="reply_notes" name="reply_notes" maxlength="1000" value="{{ old('reply_notes', $rfq->reply_notes) }}" class="form-control form-control-sm"></div>
                <button class="btn btn-sm btn-asvi-primary">Save quotation</button>
            </div>
        </form>
    @endif

    @if($rfq->emails->isNotEmpty())
        <div class="asvi-card mb-3"><div class="px-3 py-2 border-bottom fw-bold small">Emails</div>
            @foreach($rfq->emails as $e)
                <div class="px-3 py-2 border-bottom small"><span class="badge text-bg-{{ ['sent' => 'success', 'failed' => 'danger'][$e->status] ?? 'secondary' }}">{{ ucfirst($e->status) }}</span>
                    {{ $e->created_at->timezone('Asia/Manila')->format('M j, Y g:i A') }} to {{ $e->to_address }} by {{ $e->sender->name ?? '—' }} @if($e->error)<div class="text-danger">{{ $e->error }}</div>@endif</div>
            @endforeach
        </div>
    @endif
@endsection

@push('scripts')
<script>
(function () {
    const send = document.getElementById('sendForm');
    if (send) send.addEventListener('submit', function () { const b = send.querySelector('button'); b.disabled = true; b.textContent = 'Sending…'; });

    const form = document.getElementById('replyForm');
    if (!form) return;
    const peso = new Intl.NumberFormat('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    const round = function (n) { return Math.round((n + Number.EPSILON) * 100) / 100; };
    function calc() {
        const mode = form.querySelector('#vat_mode').value;
        let total = 0;
        form.querySelectorAll('.reply-line').forEach(function (row) {
            const price = parseFloat(row.querySelector('.reply-price').value);
            const ok = price > 0 && mode !== '';
            const ex = round(mode === 'inclusive' ? price / {{ 1 + Rfq::VAT_RATE }} : price);
            const inc = round(mode === 'exclusive' ? price * {{ 1 + Rfq::VAT_RATE }} : price);
            const sum = round(inc * parseFloat(row.dataset.qty));
            row.querySelector('[data-ex]').textContent = ok ? peso.format(ex) : '—';
            row.querySelector('[data-inc]').textContent = ok ? peso.format(inc) : '—';
            row.querySelector('[data-total]').textContent = ok ? peso.format(sum) : '—';
            if (ok) total += sum;
        });
        document.getElementById('replyTotal').textContent = total > 0 ? peso.format(total) : '—';
    }
    form.addEventListener('input', calc);
    calc();
})();
</script>
@endpush
