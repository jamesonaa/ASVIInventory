@extends('layouts.app')

@section('title', 'BOM Check: '.($import->subtitle ?: $import->title))
@section('page-title', 'BOM Check')
@section('page-subtitle', 'Compared with what is available now')

@use('App\Services\Bom\BomComparison')
@php
    $fmt = fn ($v) => BomComparison::formatQuantity($v === null ? null : (float) $v);
    $s = $result['summary'];
    $total = max(1, $s['items']);
    $notIn = $s['unmatched'] + $s['no_qty'];
    $needsCheck = collect($result['rows'])->where('confidence', 'check')->count();
    $keys = [
        'in_stock' => [$s['in_stock'], 'In stock'],
        'partial' => [$s['partial'], 'Partly in stock'],
        'out' => [$s['out'], 'Out of stock'],
        'unmatched' => [$notIn, 'Not in catalog'],
    ];
    // Per-section counts for the section headings.
    $sectionCounts = [];
    foreach ($result['rows'] as $row) {
        if ($row['kind'] === 'item') {
            $key = $row['line']->section ?? '';
            $status = $row['status'] === 'no_qty' ? 'unmatched' : $row['status'];
            $sectionCounts[$key][$status] = ($sectionCounts[$key][$status] ?? 0) + 1;
        }
    }
    $short = $s['partial'] + $s['out'];
    $coverNote = collect([
        $short > 0 ? $short.' '.($short === 1 ? 'is' : 'are').' short' : null,
        $notIn > 0 ? $notIn.' '.($notIn === 1 ? 'is' : 'are').' not in our catalog' : null,
    ])->filter()->implode(', and ');
    $coverNote = $coverNote !== '' ? ucfirst($coverNote).'.' : '';
    $segColour = ['in_stock' => 'var(--ok)', 'partial' => 'var(--part)', 'out' => 'var(--out)', 'unmatched' => 'var(--none)'];
@endphp

@section('content')
    @include('bom._styles')

    <div class="bom">
        <div class="bom-head mb-3">
            <div class="min-w-0">
                <h2 class="bom-title">{{ $import->subtitle ?: $import->title }}</h2>
                <div class="bom-sub">
                    @if($import->subtitle){{ $import->title }}<br>@endif
                    @if($import->project)Project <strong>{{ $import->project->name }}</strong>, @endif
                    from <strong>{{ $import->original_name }}</strong>
                    (sheet {{ $import->sheet_name }}), checked {{ $import->created_at?->format('M j, Y g:i A') }}{{ $import->creator ? ' by '.$import->creator->name : '' }}
                </div>
            </div>
            <div class="bom-actions">
                <a href="{{ route('bom.export', [$import, 'xlsx']) }}" class="btn btn-bom-go"><i class="bi bi-file-earmark-excel me-1" aria-hidden="true"></i>Download Excel</a>
                <a href="{{ route('bom.export', [$import, 'csv']) }}" class="btn btn-outline-secondary">CSV</a>
                <a href="{{ route('bom.print', $import) }}" target="_blank" rel="noopener" class="btn btn-outline-secondary"><i class="bi bi-printer me-1" aria-hidden="true"></i>Print</a>
                @if($import->stored_path)
                    <a href="{{ route('bom.original', $import) }}" class="btn btn-outline-secondary" title="Download the file as it was uploaded"><i class="bi bi-file-earmark-arrow-down" aria-hidden="true"></i><span class="visually-hidden">Original file</span></a>
                @endif
                <a href="{{ route('bom.index') }}" class="btn btn-outline-primary"><i class="bi bi-upload me-1" aria-hidden="true"></i>Check another BOQ</a>
            </div>
        </div>

        {{-- Coverage: one sentence, one strip, four keys that also filter the list. --}}
        <section class="bom-panel bom-cover mb-3" aria-label="Stock coverage">
            <div class="bom-cover-sentence">
                <b>{{ $s['in_stock'] }}</b> of {{ $s['items'] }} lines can be supplied in full from stock. {{ $coverNote }}
            </div>
            <div class="bom-strip bom-strip-lg" role="img" aria-label="{{ $s['in_stock'] }} in stock, {{ $s['partial'] }} partly, {{ $s['out'] }} out of stock, {{ $notIn }} not in catalog">
                @foreach($keys as $key => [$count])
                    @if($count > 0)<span class="bom-seg-{{ $key }}" style="width: {{ round($count / $total * 100, 2) }}%" title="{{ $keys[$key][1] }}: {{ $count }}"></span>@endif
                @endforeach
            </div>
            <div class="bom-keys" role="group" aria-label="Show only">
                @foreach($keys as $key => [$count, $label])
                    <button type="button" class="bom-key bom-key-{{ $key }}" data-bom-filter="{{ $key }}" aria-pressed="false">
                        <b>{{ $count }}</b> {{ $label }}
                    </button>
                @endforeach
                @if($needsCheck > 0)
                    <button type="button" class="bom-key" style="--key: var(--part-ink); --key-soft: var(--part-soft)" data-bom-filter="check" aria-pressed="false">
                        <b>{{ $needsCheck }}</b> matches to check
                    </button>
                @endif
            </div>
            <p class="small text-muted mb-0 mt-2">Available now means on hand minus reserved. A line marked <span class="bom-conf bom-conf-check ms-0">check</span> is the app's best guess: use "Change match" to confirm or fix it, and it is remembered for the next BOQ.</p>
        </section>

        <section class="bom-panel mb-3" aria-label="BOQ lines">
            <div class="bom-toolbar">
                <div class="bom-search">
                    <i class="bi bi-search" aria-hidden="true"></i>
                    <input type="search" class="form-control form-control-sm" id="bomSearch" placeholder="Search description, brand or item code" aria-label="Search the BOQ lines">
                </div>
                <div class="bom-filters" role="group" aria-label="Filter">
                    <button type="button" class="bom-filter" data-bom-filter="" aria-pressed="true">All</button>
                    <button type="button" class="bom-filter" data-bom-filter="short" aria-pressed="false">Short</button>
                    <button type="button" class="bom-filter" data-bom-filter="check" aria-pressed="false">To check</button>
                    <button type="button" class="bom-filter" data-bom-filter="unmatched" aria-pressed="false">Not in catalog</button>
                </div>
                <span class="bom-shown" id="bomShown" aria-live="polite">{{ $s['items'] }} lines shown</span>
            </div>

            <div class="table-responsive">
                <table class="bom-lines">
                    <thead>
                        <tr>
                            <th scope="col">No.</th>
                            <th scope="col">BOQ line</th>
                            <th scope="col" class="num">Need</th>
                            <th scope="col">Our item</th>
                            <th scope="col" class="num">Available</th>
                            <th scope="col" class="num">Short by</th>
                            <th scope="col">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($result['rows'] as $row)
                            @php $line = $row['line']; @endphp
                            @if($row['kind'] === 'section')
                                <tr class="bom-sec" data-bom-section="{{ $line->description }}">
                                    <td colspan="7">
                                        {{ $line->description }}
                                        <span class="bom-sec-counts">
                                            @foreach(($sectionCounts[$line->description] ?? []) as $key => $count)
                                                <span style="--c: {{ $segColour[$key] }}" title="{{ $keys[$key][1] }}">{{ $count }}</span>
                                            @endforeach
                                        </span>
                                    </td>
                                </tr>
                                @continue
                            @endif
                            @php
                                $status = $row['status'];
                                $filterStatus = $status === 'no_qty' ? 'unmatched' : $status;
                                $haveRatio = ($row['required'] ?? 0) > 0 && $row['available'] !== null ? min(100, round($row['available'] / $row['required'] * 100)) : 0;
                                $search = mb_strtolower(implode(' ', array_filter([$line->description, $line->brand, $line->supplier, $row['item']?->sku, $row['item']?->name])));
                                $pickerId = 'bomPick'.$line->id;
                            @endphp
                            <tr class="bom-line is-{{ $status }}" id="line-{{ $line->id }}"
                                data-status="{{ $filterStatus }}" data-check="{{ $row['confidence'] === 'check' ? 1 : 0 }}"
                                data-short="{{ $row['short'] > 0 ? 1 : 0 }}" data-section="{{ $line->section }}" data-search="{{ $search }}">
                                <td class="bom-c-no bom-no">{{ $line->item_no }}</td>
                                <td class="bom-c-desc">
                                    <div class="bom-desc">{{ $line->description }}</div>
                                    @if($line->brand || $line->supplier)
                                        <div class="bom-desc-meta">{{ collect([$line->brand ? 'Brand: '.$line->brand : null, $line->supplier ? 'Supplier: '.$line->supplier : null])->filter()->implode(', ') }}</div>
                                    @endif
                                </td>
                                <td class="bom-c-qty num"><strong>{{ $fmt($row['required']) }}</strong> {{ $line->unit }}</td>
                                <td class="bom-c-item">
                                    @if($row['item'])
                                        <a href="{{ route('items.show', $row['item']) }}" class="bom-item-code">{{ $row['item']->sku }}</a>
                                        <span class="bom-conf bom-conf-{{ $row['confidence'] }}">{{ ['sure' => 'Sure', 'check' => 'Check', 'confirmed' => 'Confirmed'][$row['confidence']] ?? '' }}</span>
                                        <div class="bom-item-name">{{ $row['item']->name }}</div>
                                        @if($row['unit_mismatch'])
                                            <div class="bom-warn"><i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i> BOQ counts in {{ $line->unit }}, our stock in {{ $row['item']->unit }}</div>
                                        @endif
                                    @else
                                        <span class="bom-none">{{ $line->match_source === 'none' ? 'Marked as not in our catalog' : 'No matching item found' }}</span>
                                    @endif
                                    <div><button type="button" class="bom-change-btn" aria-expanded="false" aria-controls="{{ $pickerId }}" data-bom-picker="{{ $pickerId }}">{{ $row['item'] ? 'Change match' : 'Pick an item' }}</button></div>
                                </td>
                                <td class="bom-c-have num bom-have">
                                    @if($row['available'] === null)
                                        <span class="text-muted">none</span>
                                    @else
                                        {{ $fmt($row['available']) }}
                                        <div class="bom-have-bar" aria-hidden="true"><span style="width: {{ $haveRatio }}%"></span></div>
                                    @endif
                                </td>
                                <td class="bom-c-short num bom-short">{{ $row['short'] > 0 ? $fmt($row['short']) : '' }}</td>
                                <td class="bom-c-status"><span class="bom-status">{{ $row['status_label'] }}</span></td>
                            </tr>
                            <tr class="bom-picker-row" id="{{ $pickerId }}" data-picker-for="line-{{ $line->id }}" hidden>
                                <td colspan="7">
                                    <div class="bom-picker-title">Match "{{ $line->description }}" to:</div>
                                    @if(! empty($suggestions[$line->id]))
                                        <form method="POST" action="{{ route('bom.lines.update', [$import, $line]) }}" class="bom-suggest" aria-label="Likely items">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="action" value="match">
                                            @foreach($suggestions[$line->id] as $candidate)
                                                <button type="submit" name="item" value="{{ $candidate['item']->sku }}">
                                                    <span class="bom-item-code">{{ $candidate['item']->sku }}</span> {{ \Illuminate\Support\Str::limit($candidate['item']->name, 60) }}
                                                    <small>{{ $fmt(max(0, (float) $candidate['item']->current_stock - (float) $candidate['item']->reserved_stock)) }} {{ $candidate['item']->unit }} available</small>
                                                </button>
                                            @endforeach
                                        </form>
                                    @endif
                                    <form method="POST" action="{{ route('bom.lines.update', [$import, $line]) }}" class="bom-picker-form">
                                        @csrf
                                        @method('PATCH')
                                        <input type="text" name="item" list="bomCatalog" class="form-control form-control-sm" placeholder="Or type an ASVI code or item name" aria-label="Item for {{ $line->description }}">
                                        <button type="submit" name="action" value="match" class="btn btn-sm btn-primary">Use this item</button>
                                        <button type="submit" name="action" value="none" class="btn btn-sm btn-outline-secondary">Not in our catalog</button>
                                        @if(in_array($line->match_source, ['manual', 'alias', 'none'], true))
                                            <button type="submit" name="action" value="auto" class="btn btn-sm btn-link">Match automatically again</button>
                                        @endif
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="text-center text-muted small py-4" id="bomNoneShown" hidden>No lines match. <button type="button" class="btn btn-link btn-sm p-0 align-baseline" id="bomReset">Show all lines</button></div>
        </section>

        <details class="bom-panel bom-buy" @if(count($result['to_buy']) > 0 && count($result['to_buy']) <= 15) open @endif>
            <summary>
                <i class="bi bi-cart3" aria-hidden="true"></i>
                <span class="flex-grow-1">To buy: {{ count($result['to_buy']) }} {{ count($result['to_buy']) === 1 ? 'line' : 'lines' }}</span>
                <i class="bi bi-chevron-down" aria-hidden="true"></i>
            </summary>
            <div class="px-3 px-md-4 pb-3">
                @if($result['to_buy'] === [])
                    <p class="small text-muted mb-0">Nothing to buy: every line is in stock.</p>
                @else
                    <div class="d-flex flex-wrap gap-2 mb-2">
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="bomCopyBuy"><i class="bi bi-clipboard me-1" aria-hidden="true"></i>Copy list</button>
                        <span class="small text-muted align-self-center">The Excel download has this list on its "To buy" sheet.</span>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm mb-0" id="bomBuyTable">
                            <thead><tr><th>Item</th><th class="text-end">Short by</th><th>Unit</th><th>Status</th><th>Brand (BOQ)</th><th>Supplier (BOQ)</th></tr></thead>
                            <tbody>
                                @foreach($result['to_buy'] as $row)
                                    <tr>
                                        <td>{{ $row['line']->description }}@if($row['item'])<div class="small text-muted">{{ $row['item']->sku }}, {{ $row['item']->name }}</div>@endif</td>
                                        <td class="text-end fw-bold">{{ $fmt($row['short']) }}</td>
                                        <td>{{ $row['line']->unit }}</td>
                                        <td>{{ $row['status_label'] }}</td>
                                        <td class="small">{{ $row['line']->brand }}</td>
                                        <td class="small">{{ $row['line']->supplier }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </details>
    </div>

    <datalist id="bomCatalog">
        @foreach($catalog as $item)
            <option value="{{ $item->sku }} — {{ $item->name }}"></option>
        @endforeach
    </datalist>
@endsection

@push('scripts')
<script>
(function () {
    var lines = Array.prototype.slice.call(document.querySelectorAll('tr.bom-line'));
    var sections = Array.prototype.slice.call(document.querySelectorAll('tr.bom-sec'));
    var search = document.getElementById('bomSearch');
    var shown = document.getElementById('bomShown');
    var none = document.getElementById('bomNoneShown');
    var filter = '';

    function matches(row) {
        if (filter === 'short' && row.dataset.short !== '1') { return false; }
        if (filter === 'check' && row.dataset.check !== '1') { return false; }
        if (['in_stock', 'partial', 'out', 'unmatched'].indexOf(filter) !== -1 && row.dataset.status !== filter) { return false; }
        var q = (search.value || '').trim().toLowerCase();
        return q === '' || row.dataset.search.indexOf(q) !== -1;
    }

    function apply() {
        var count = 0;
        var visibleSections = {};
        lines.forEach(function (row) {
            var ok = matches(row);
            row.hidden = !ok;
            var picker = document.querySelector('[data-picker-for="' + row.id + '"]');
            if (!ok && picker) { picker.hidden = true; }
            if (ok) { count++; visibleSections[row.dataset.section] = true; }
        });
        sections.forEach(function (sec) { sec.hidden = !visibleSections[sec.dataset.bomSection]; });
        shown.textContent = count + (count === 1 ? ' line shown' : ' lines shown');
        none.hidden = count !== 0;
        document.querySelectorAll('[data-bom-filter]').forEach(function (b) {
            b.setAttribute('aria-pressed', String(b.dataset.bomFilter === filter));
        });
    }

    document.querySelectorAll('[data-bom-filter]').forEach(function (button) {
        button.addEventListener('click', function () {
            var value = button.dataset.bomFilter;
            filter = (filter === value && button.classList.contains('bom-key')) ? '' : value;
            apply();
        });
    });
    search.addEventListener('input', apply);
    document.getElementById('bomReset').addEventListener('click', function () { filter = ''; search.value = ''; apply(); });

    document.querySelectorAll('[data-bom-picker]').forEach(function (button) {
        button.addEventListener('click', function () {
            var row = document.getElementById(button.dataset.bomPicker);
            var open = row.hidden;
            row.hidden = !open;
            button.setAttribute('aria-expanded', String(open));
            if (open) { var input = row.querySelector('input[type=text]'); if (input) { input.focus(); } }
        });
    });

    var copy = document.getElementById('bomCopyBuy');
    if (copy) {
        copy.addEventListener('click', function () {
            var text = Array.prototype.map.call(document.querySelectorAll('#bomBuyTable tr'), function (tr) {
                return Array.prototype.map.call(tr.children, function (c) { return c.innerText.replace(/\s+/g, ' ').trim(); }).join('\t');
            }).join('\n');
            navigator.clipboard.writeText(text).then(function () {
                copy.innerHTML = '<i class="bi bi-check2 me-1" aria-hidden="true"></i>Copied';
                setTimeout(function () { copy.innerHTML = '<i class="bi bi-clipboard me-1" aria-hidden="true"></i>Copy list'; }, 2000);
            });
        });
    }

    // After fixing a match the page reloads at that line.
    if (location.hash) { var target = document.querySelector(location.hash); if (target) { target.scrollIntoView({ block: 'center' }); } }
})();
</script>
@endpush
