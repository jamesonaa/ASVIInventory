@extends('layouts.app')

@section('title', 'Compare prices')
@section('page-title', 'Compare prices')
@section('page-subtitle', $jo->job_order_no)

@section('content')
    <div class="asvi-page-header"><div>
        <div class="asvi-page-context"><a href="{{ route('job-orders.show', $jo) }}">{{ $jo->job_order_no }} {{ $jo->client_name }}</a> &rsaquo; Compare prices</div>
        <h2 class="h1 mb-0">Compare prices</h2>
        <div class="small text-muted">Price per unit with VAT included, in pesos. The lowest price of each item is green.</div>
    </div></div>
    <div class="asvi-card">
        @if($rfqs->isEmpty())
            <div class="p-4 text-center small text-muted">No supplier has replied yet.</div>
        @else
            @php $keys = $rfqs->flatMap(fn ($r) => $r->lines)->unique('line_key'); @endphp
            <div class="table-responsive"><table class="table asvi-table align-middle">
                <thead><tr><th>Item</th><th class="text-end">Still to order</th>@foreach($rfqs as $r)<th class="text-end">{{ $r->supplier->name }}<div class="fw-normal font-monospace"><a href="{{ route('rfqs.show', $r) }}">{{ $r->rfq_no }}</a></div></th>@endforeach</tr></thead>
                <tbody>
                    @foreach($keys as $k)
                        @php $offers = $rfqs->mapWithKeys(fn ($r) => [$r->id => $r->lines->firstWhere('line_key', $k->line_key)]); $best = $offers->map(fn ($l) => $l?->unitPriceVatInc())->filter()->min(); $m = $materials->get($k->line_key); @endphp
                        <tr><td>{{ $k->description }}</td><td class="asvi-num">{{ $m ? \App\Models\Item::formatQuantity($m->to_order, $m->unit).' '.$m->unit : '—' }}</td>
                            @foreach($offers as $l)
                                @php $p = $l?->unitPriceVatInc(); @endphp
                                <td class="asvi-num {{ $p !== null && $p === $best ? 'text-success fw-bold' : '' }}">{{ $p === null ? '—' : number_format($p, 2) }}@if($l?->warranty)<div class="small text-muted fw-normal">{{ $l->warranty }}</div>@endif</td>
                            @endforeach</tr>
                    @endforeach
                </tbody>
                <tfoot><tr><td colspan="2"></td>@foreach($rfqs as $r)<td class="text-end">@if($jo->isActive())<a href="{{ route('purchase-orders.create', ['rfq' => $r->id]) }}" class="btn btn-sm btn-asvi-primary">Create PO</a>@endif</td>@endforeach</tr></tfoot>
            </table></div>
            <div class="p-3 small text-muted">To split the order, create a PO from each supplier and remove the items you are buying elsewhere.</div>
        @endif
    </div>
@endsection
