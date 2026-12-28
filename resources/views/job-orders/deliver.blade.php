@extends('layouts.app')

@section('title', 'Deliver '.$jo->job_order_no)
@section('page-title', 'Deliver')
@section('page-subtitle', $jo->job_order_no)

@section('content')
    <div class="asvi-page-header">
        <div>
            <div class="asvi-page-context"><a href="{{ route('job-orders.show', $jo) }}">{{ $jo->job_order_no }}</a> &rsaquo; Deliver</div>
            <h2 class="h1 mb-0">Deliver to {{ $jo->client?->name ?? $jo->client_name }}</h2>
            <div class="small text-muted">{{ $jo->site_address }} @if($jo->contact_person || $jo->contact_mobile)&middot; {{ $jo->contact_person }} {{ $jo->contact_mobile }}@endif</div>
        </div>
    </div>
    @if($materials->isEmpty())
        <div class="asvi-card p-4 text-center small text-muted">Nothing is set aside for this job order right now.</div>
    @else
        <form method="POST" action="{{ route('job-orders.deliver', $jo) }}" class="asvi-card">
            @csrf
            <input type="hidden" name="batch_key" value="{{ $batchKey }}">
            <div class="table-responsive"><table class="table asvi-table align-middle">
                <thead><tr><th>Item</th><th class="text-end">Set aside</th><th class="text-end" style="width: 10rem">Deliver now</th></tr></thead>
                <tbody>
                    @foreach($materials as $m)
                        <tr>
                            <td>{{ $m->description }}<div class="small text-muted font-monospace">{{ $m->item->sku }}</div></td>
                            <td class="asvi-num">{{ \App\Models\Item::formatQuantity($m->reserved, $m->unit) }} {{ $m->unit }}</td>
                            <td><input type="number" name="qty[{{ $m->item_id }}]" value="{{ old('qty.'.$m->item_id, $m->reserved) }}" min="0" max="{{ $m->reserved }}" step="{{ \App\Models\Item::allowsDecimals($m->unit) ? '0.01' : '1' }}" class="form-control form-control-sm text-end" aria-label="Quantity of {{ $m->description }}"></td>
                        </tr>
                    @endforeach
                </tbody>
            </table></div>
            <div class="p-3 d-flex justify-content-end gap-2">
                <a href="{{ route('job-orders.show', $jo) }}" class="btn btn-outline-secondary">Go back</a>
                <button class="btn btn-asvi-primary">Next: schedule<i class="bi bi-arrow-right ms-1"></i></button>
            </div>
        </form>
    @endif
@endsection
