{{-- The BOQ as approved, by section (whole pieces for an account that only sees the BOM). exact: the words of the BOQ; otherwise the catalog names. --}}
@foreach($jo->lines->groupBy(fn ($l) => $l->sectionName()) as $section => $group)
    <x-boq-section :title="$section" :info="$group->count().' item'.($group->count() === 1 ? '' : 's')">
        <table class="table asvi-table align-middle"><thead><tr><th>Item</th><th class="text-end">Quantity</th></tr></thead><tbody>
            @foreach($group as $line)
                <tr><td>{{ $exact ? $line->description : ($line->item?->name ?? $line->description) }}@if(! $exact)<div class="small text-muted font-monospace">{{ $line->item?->sku ?? 'not in Item List' }}</div>@endif</td><td class="asvi-num">{{ $seesBoq ? $line->quantityLabel() : \App\Models\Item::formatQuantity($line->quantity_needed, $line->unit) }} {{ $line->unit }}</td></tr>
            @endforeach
        </tbody></table>
    </x-boq-section>
@endforeach
