@extends('layouts.app')

@section('title', $jo->job_order_no)
@section('page-title', 'Job Order')
@section('page-subtitle', $jo->job_order_no)

@include('warehouse._styles')

@php
    use App\Models\Item;
    $fmt = fn ($q, $u) => Item::formatQuantity($q, $u);
    $active = $jo->isActive();
    $booking = $isSecretary && $jo->status === 'handed_over';
    $toOrder = $materials->filter(fn ($m) => $m->to_order > 0);
    $onRfq = $rfqs->where('status', '!=', 'cancelled')->flatMap(fn ($r) => $r->lines->map(fn ($l) => ['key' => $l->line_key, 'supplier' => $r->supplier->name]))->groupBy('key');
    $quoted = $rfqs->where('status', 'replied');
    $setAside = $materials->contains(fn ($m) => $m->reserved > 0);
    $details = array_filter([
        'Client' => $jo->client?->name ?? $jo->client_name,
        'Contact' => trim(($jo->contact_person ?? '').' '.($jo->contact_mobile ?? '')),
        'Email' => $jo->client_email,
        'Client address' => $jo->client_address,
        'Site address' => $jo->site_address,
        'Project' => $jo->description,
        'Target date' => $jo->target_date?->format('M j, Y'),
        'Project owner' => $jo->owner->name,
        'Handed over' => $jo->handed_over_at?->timezone('Asia/Manila')->format('M j, Y g:i A'),
        'Booked' => $jo->booked_at ? $jo->booked_at->timezone('Asia/Manila')->format('M j, Y g:i A').' by '.($jo->booker->name ?? '—') : null,
        'Notes' => $jo->notes,
    ], 'filled');
@endphp

@section('content')
    <div class="asvi-page-header">
        <div>
            <div class="asvi-page-context"><a href="{{ route('job-orders.index') }}">Job Orders</a> &rsaquo; {{ $jo->job_order_no }}</div>
            <h2 class="h1 mb-1">{{ $jo->client_name }}</h2>
            <div class="small text-muted"><span class="font-monospace">{{ $jo->job_order_no }} &middot; {{ $jo->project_no }}</span> &middot; BOQ revision {{ $jo->revision }} @include('job-orders._status')</div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @if($isOwner && $jo->isEditable())
                <a href="{{ route('job-orders.edit', $jo) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-pencil me-1"></i>Edit</a>
                <form method="POST" action="{{ route('job-orders.hand-over', $jo) }}">@csrf
                    <button class="btn btn-sm btn-asvi-primary"><i class="bi bi-send me-1"></i>Hand over to secretary</button>
                </form>
            @endif
            @if($isOwner && $active)
                <a href="{{ route('job-orders.revise.form', $jo) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-pencil me-1"></i>Revise BOQ</a>
            @endif
            @if($isWarehouse && $jo->status === 'booked' && $setAside)
                <a href="{{ route('job-orders.deliver.form', $jo) }}" class="btn btn-sm btn-asvi-primary"><i class="bi bi-truck me-1"></i>Deliver</a>
            @endif
            @if(($isOwner || $isSecretary) && $jo->status !== 'cancelled')
                <button type="button" class="btn btn-sm btn-link text-danger" data-bs-toggle="modal" data-bs-target="#cancelModal">Cancel job order</button>
            @endif
        </div>
    </div>

    @if($jo->status === 'returned')
        <div class="alert alert-warning"><strong>Returned:</strong> {{ $jo->return_reason }}</div>
    @elseif($jo->status === 'cancelled')
        <div class="alert alert-secondary"><strong>Cancelled:</strong> {{ $jo->cancel_reason }}</div>
    @endif

    {{-- Secretary: accept and book --}}
    @if($booking)
        @include('job-orders._book-form')
    @else
    <div class="asvi-card mb-3">
        <div class="px-3 py-2 border-bottom d-flex justify-content-between align-items-center">
            <span class="fw-bold small">Details</span>
            <span class="small">
                @if($canSeeConforme && $jo->conforme_path)<a href="{{ route('job-orders.conforme', $jo) }}" target="_blank" rel="noopener"><i class="bi bi-paperclip"></i> Signed CONFORME</a>@endif
                @if($jo->client && auth()->user()->canUse('clients')) &middot; <a href="{{ route('clients.show', $jo->client) }}">Client profile</a>@endif
            </span>
        </div>
        <dl class="row g-0 mb-0 px-3 py-2 small">
            @foreach($details as $label => $value)
                <dt class="col-5 col-md-2 fw-semibold text-muted py-1">{{ $label }}</dt>
                <dd class="col-7 col-md-4 mb-0 py-1 text-break">{{ $value }}</dd>
            @endforeach
        </dl>
    </div>
    @endif

    {{-- Lines typed by hand need a catalog item before they can be set aside, received or delivered --}}
    @if($canLink && $jo->lines->contains(fn ($l) => $l->item_id === null))
        <div class="asvi-card mb-3">
            <div class="px-3 py-2 border-bottom"><span class="fw-bold small">Not matched to the Item List yet</span>
                <div class="small text-muted">Match these so stock can be set aside, and so they can go on a PO. A new item must first be added in the Google Sheet.</div></div>
            <datalist id="linkItems">@foreach($items as $item)<option value="{{ $item->sku }} | {{ $item->name }}">{{ $item->unit }}</option>@endforeach</datalist>
            <div class="p-3">
            @foreach($jo->lines->whereNull('item_id')->groupBy(fn ($l) => $l->sectionName()) as $section => $group)
            <x-boq-section :title="$section" :info="$group->count().' to match'">
            @foreach($group as $line)
                @php $guess = $guesses[$line->id] ?? null; @endphp
                <form method="POST" action="{{ route('job-orders.lines.link', [$jo, $line]) }}" class="row g-2 align-items-center px-3 py-2 border-bottom">
                    @csrf
                    <div class="col-12 col-md-4 small"><strong>{{ $line->description }}</strong><br><span class="text-muted">{{ $line->quantityLabel() }} {{ $line->unit }}</span></div>
                    <div class="col-12 col-md-5"><input type="text" name="item" list="linkItems" value="{{ $guess ? $guess->sku.' | '.$guess->name : '' }}" required class="form-control form-control-sm" placeholder="Pick the item" aria-label="Item for {{ $line->description }}" autocomplete="off">
                        @if($guess)<div class="form-text mt-0">Best match found. Check it before you press Match.</div>@endif</div>
                    <div class="col-8 col-md-2"><input type="number" name="quantity" min="0" step="any" class="form-control form-control-sm" placeholder="Qty if unit differs" aria-label="Quantity in the item's unit"></div>
                    <div class="col-4 col-md-1 text-end"><button class="btn btn-sm btn-outline-primary">Match</button></div>
                </form>
            @endforeach
            </x-boq-section>
            @endforeach
            </div>
        </div>
    @endif

    <div class="asvi-card mb-3">
        <div class="px-3 py-2 border-bottom d-flex justify-content-between align-items-center">
            <span class="fw-bold small">{{ $active ? 'Materials (BOM)' : 'BOQ' }}</span>
            @if($isSecretary && $active && $toOrder->isNotEmpty())
                <form method="POST" action="{{ route('job-orders.check-stock', $jo) }}">@csrf<button class="btn btn-sm btn-link p-0"><i class="bi bi-arrow-repeat me-1"></i>Check stock again</button></form>
            @endif
        </div>
        <div class="p-3">
            @if($active)
                @foreach($materials->groupBy('section') as $section => $group)
                    @php $buy = $group->filter(fn ($m) => $m->to_order > 0)->count(); @endphp
                    <x-boq-section :title="$section" :info="$group->count().' item'.($group->count() === 1 ? '' : 's').($buy > 0 ? ', '.$buy.' to buy' : ', none to buy')">
                        <table class="table asvi-table align-middle" style="min-width: 44rem; table-layout: fixed">
                            <thead><tr><th style="width: 40%">Item</th><th class="text-end">Needed</th><th class="text-end">Set aside</th><th class="text-end">Sent to delivery</th><th class="text-end">On order</th><th class="text-end">To buy</th></tr></thead>
                            <tbody>
                                @foreach($group as $m)
                                    <tr>
                                        <td>{{ $m->description }}<div class="small text-muted font-monospace">{{ $m->item?->sku ?? 'not in Item List' }}</div></td>
                                        <td class="asvi-num">{{ $fmt($m->needed, $m->unit) }} {{ $m->unit }}</td>
                                        <td class="asvi-num text-success fw-semibold">{{ $m->reserved > 0 ? $fmt($m->reserved, $m->unit) : '–' }}</td>
                                        <td class="asvi-num">{{ $m->delivered > 0 ? $fmt($m->delivered, $m->unit) : '–' }}</td>
                                        <td class="asvi-num">{{ $m->on_order > 0 ? $fmt($m->on_order, $m->unit) : '–' }}</td>
                                        <td class="asvi-num {{ $m->to_order > 0 ? 'text-danger fw-bold' : '' }}">{{ $m->to_order > 0 ? $fmt($m->to_order, $m->unit) : '–' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </x-boq-section>
                @endforeach
            @else
                @include('job-orders._boq', ['exact' => false])
            @endif
        </div>
        @if($active)
            <details class="px-3 py-2 small"><summary>Approved BOQ, exactly as entered</summary>
                <div class="mt-2">@include('job-orders._boq', ['exact' => true])</div>
            </details>
        @endif
    </div>

    {{-- Secretary: quotations and POs --}}
    @if($canBuy && ($active || $rfqs->isNotEmpty()))
        <div class="asvi-card mb-3" id="rfqs">
            <div class="px-3 py-2 border-bottom d-flex justify-content-between align-items-center">
                <span class="fw-bold small">Requests for quotation</span>
                <span class="d-flex flex-wrap gap-2 justify-content-end">
                    @if($quoted->isNotEmpty())<a href="{{ route('rfqs.compare', $jo) }}" class="btn btn-sm btn-outline-primary">Compare prices</a>@endif
                    @if($active && $toOrder->isNotEmpty())<a href="{{ route('rfqs.auto', $jo) }}" class="btn btn-sm btn-asvi-primary"><i class="bi bi-magic me-1"></i>Auto-generate (cheapest)</a>@endif
                </span>
            </div>
            @if($jo->status === 'handed_over' && $rfqs->isNotEmpty())<div class="px-3 pt-2 small text-muted">Drafted automatically. You can send them after you accept and book this job order.</div>@endif
            @forelse($rfqs as $r)
                <a href="{{ route('rfqs.show', $r) }}" class="wh-mlist-row d-flex justify-content-between align-items-center gap-2">
                    <span><span class="font-monospace fw-semibold">{{ $r->rfq_no }}</span> &middot; {{ $r->supplier->name }} <span class="small text-muted">&middot; {{ $r->lines->count() }} item{{ $r->lines->count() === 1 ? '' : 's' }}</span></span>
                    <span class="badge text-bg-{{ $r->statusColor() }}">{{ $r->statusLabel() }}</span>
                </a>
            @empty
                <div class="p-3 small text-muted">{{ $toOrder->isEmpty() ? 'Nothing to buy: everything is in stock or already on order.' : 'No RFQs yet. Tick the items below and choose a supplier.' }}</div>
            @endforelse
            @if($active && $toOrder->isNotEmpty())
                <form method="POST" action="{{ route('rfqs.store', $jo) }}" class="p-3 border-top">
                    @csrf
                    <div class="small fw-semibold mb-1">Or choose yourself: ask a supplier for these items</div>
                    <div class="small text-muted mb-2">Items with no RFQ yet are ticked. You can ask several suppliers for the same item to compare prices.</div>
                    @php $n = 0; @endphp
                    @foreach($toOrder->groupBy('section') as $section => $group)
                    <x-boq-section :title="$section" :info="$group->count().' to buy'">
                    <div class="px-3 py-2">
                    @foreach($group as $m)
                        @php $asked = $onRfq->get($m->key); @endphp
                        <div class="form-check small"><input class="form-check-input" type="checkbox" name="keys[]" value="{{ $m->key }}" id="k{{ ++$n }}" @checked(! $asked)>
                            <label class="form-check-label" for="k{{ $n }}">{{ $m->description }} <strong>{{ $fmt($m->to_order, $m->unit) }} {{ $m->unit }}</strong>
                                <span class="text-muted">{{ $asked ? 'asked: '.$asked->pluck('supplier')->unique()->implode(', ') : 'no RFQ yet' }}</span></label></div>
                    @endforeach
                    </div>
                    </x-boq-section>
                    @endforeach
                    <div class="d-flex gap-2 mt-2">
                        <select name="supplier_id" class="form-select form-select-sm" style="max-width: 24rem" required aria-label="Supplier">
                            <option value="">Choose the supplier</option>
                            @foreach($suppliers as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach
                        </select>
                        <button class="btn btn-sm btn-asvi-primary text-nowrap">Make RFQ</button>
                    </div>
                </form>
            @endif
        </div>
        @if($purchaseOrders->isNotEmpty())
            <div class="asvi-card mb-3">
                <div class="px-3 py-2 border-bottom fw-bold small">Purchase Orders</div>
                @foreach($purchaseOrders as $po)
                    <a href="{{ route('purchase-orders.show', $po) }}" class="wh-mlist-row d-flex justify-content-between"><span><span class="font-monospace fw-semibold">{{ $po->po_number }}</span> &middot; {{ $po->supplier->name ?? '—' }}</span>@include('purchase-orders._status', ['po' => $po])</a>
                @endforeach
            </div>
        @endif
    @endif

    @if($jo->deliveries->isNotEmpty())
        <div class="asvi-card mb-3">
            <div class="px-3 py-2 border-bottom fw-bold small">Deliveries</div>
            @foreach($jo->deliveries as $d)
                <div class="wh-mlist-row d-flex justify-content-between"><span><span class="font-monospace fw-semibold">{{ $d->delivery_no }}</span> <span class="small text-muted">&middot; {{ $d->items->count() }} item{{ $d->items->count() === 1 ? '' : 's' }} &middot; {{ $d->whenLabel() }}</span></span><span class="small">{{ ucfirst($d->statusLabel()) }}</span></div>
            @endforeach
        </div>
    @endif

    @if($jo->revisions->isNotEmpty() && ($isOwner || auth()->user()->canUse('job_orders.view')))
        <div class="asvi-card mb-3">
            <div class="px-3 py-2 border-bottom fw-bold small">Earlier BOQ revisions</div>
            @foreach($jo->revisions as $rev)
                <details class="px-3 py-2 small border-bottom"><summary>Revision {{ $rev->revision }}, replaced {{ $rev->created_at->timezone('Asia/Manila')->format('M j, Y') }} by {{ $rev->user->name ?? '—' }}: {{ $rev->reason }}</summary>
                    <ul class="mb-0 mt-2">@foreach($rev->lines as $l)<li>{{ $l['description'] }}: {{ (float) $l['quantity'] }} {{ $l['unit'] }}</li>@endforeach</ul>
                </details>
            @endforeach
        </div>
    @endif

    @foreach([['returnModal', 'return', 'job-orders.return', 'Return to '.$jo->owner->name, 'What has to be corrected?', 'The items set aside become available again until it is handed over again.', 'Return'], ['cancelModal', 'cancel', 'job-orders.cancel', 'Cancel '.$jo->job_order_no, 'Why is it cancelled?', 'The items set aside become available again. This cannot be undone.', 'Cancel job order']] as [$id, $bag, $route, $title, $question, $effect, $button])
        <div class="modal fade" id="{{ $id }}" tabindex="-1" aria-labelledby="{{ $id }}Title" aria-hidden="true"><div class="modal-dialog modal-dialog-centered">
            <form method="POST" action="{{ route($route, $jo) }}" class="modal-content">@csrf
                <div class="modal-header"><h5 class="modal-title fs-6 fw-bold" id="{{ $id }}Title">{{ $title }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
                <div class="modal-body"><label class="form-label small fw-semibold" for="{{ $id }}Reason">{{ $question }}</label>
                    <textarea id="{{ $id }}Reason" name="reason" rows="3" maxlength="500" required class="form-control"></textarea><div class="form-text">{{ $effect }}</div></div>
                <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Go back</button><button class="btn btn-danger">{{ $button }}</button></div>
            </form></div></div>
    @endforeach
@endsection

@push('scripts')
<script>
(function () {
    // Same client: its profile is used, so the new-profile boxes are not needed.
    const fields = document.getElementById('clientFields');
    const radios = document.querySelectorAll('input[type=radio][name=client_choice]');
    if (!fields || !radios.length) return;
    function show() { const c = document.querySelector('input[name=client_choice]:checked'); fields.hidden = !c || c.value !== 'new'; }
    radios.forEach(function (r) { r.addEventListener('change', show); });
    show();
})();
</script>
@endpush
