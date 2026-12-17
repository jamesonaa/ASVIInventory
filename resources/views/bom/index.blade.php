@extends('layouts.app')

@section('title', 'BOM Check')
@section('page-title', 'BOM Check')
@section('page-subtitle', 'Upload a BOQ and see which lines we can supply from stock')

@php
    $segments = ['in_stock' => 'In stock', 'partial' => 'Partly in stock', 'out' => 'Out of stock', 'unmatched' => 'Not in catalog'];
@endphp

@section('content')
    @include('bom._styles')

    <div class="bom bom-upload">
        <section class="bom-panel p-3 p-md-4" aria-labelledby="bomUploadTitle">
            <h2 id="bomUploadTitle" class="h5 fw-bold mb-1" style="color: var(--navy)">Check a BOQ</h2>
            <p class="small text-muted mb-3">Each line is matched to one of our items and compared with what is available now. Stock is not changed.</p>

            <form method="POST" action="{{ route('bom.store') }}" enctype="multipart/form-data" id="bomUploadForm" novalidate data-unsaved-guard>
                @csrf
                <label class="bom-drop @error('file') is-invalid @enderror" id="bomDrop" for="bomFile">
                    <input type="file" id="bomFile" name="file" required
                           accept=".xlsx,.csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv"
                           aria-describedby="bomDropHint @error('file') bomFileError @enderror">
                    <span class="bom-drop-icon" aria-hidden="true"><i class="bi bi-file-earmark-spreadsheet" id="bomDropIcon"></i></span>
                    <span class="bom-drop-title d-block" id="bomDropTitle">Drop the BOQ here, or choose a file</span>
                    <span class="bom-drop-hint d-block" id="bomDropHint">Excel (.xlsx) or CSV, up to 10 MB</span>

                    <span class="bom-shape d-block" aria-hidden="true">
                        <span class="bom-shape-row bom-shape-head"><span>No.</span><span class="is-key">Description</span><span class="is-key">Qty</span><span>Unit</span></span>
                        <span class="bom-shape-sec d-block">A. Main components</span>
                        <span class="bom-shape-row"><span>1</span><span>620W PV Panel</span><span>84</span><span>pcs</span></span>
                        <span class="bom-shape-row"><span>2</span><span>Hybrid Inverter 12kW</span><span>3</span><span>pcs</span></span>
                    </span>
                    <span class="bom-shape-note d-block">The two gold columns are the ones we need. Brand, Supplier and any other columns are kept in the download.</span>
                </label>
                @error('file')
                    <div class="text-danger small mt-2" id="bomFileError" role="alert"><i class="bi bi-exclamation-circle me-1"></i>{{ $message }}</div>
                @enderror

                <div class="mt-3">
                    <label for="bomProject" class="form-label fw-semibold mb-1">Project <span class="text-muted fw-normal">(optional)</span></label>
                    <select id="bomProject" name="project_id" class="form-select @error('project_id') is-invalid @enderror">
                        <option value="">No project</option>
                        @foreach($projects as $project)
                            <option value="{{ $project->id }}" @selected((string) old('project_id') === (string) $project->id)>
                                {{ $project->code ? $project->code.': ' : '' }}{{ $project->name }}
                            </option>
                        @endforeach
                    </select>
                    @error('project_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <button type="submit" class="btn btn-bom-go w-100 mt-3 py-2" id="bomGo">
                    <span class="spinner-border spinner-border-sm me-2 d-none" aria-hidden="true" id="bomGoSpin"></span>
                    <span id="bomGoText">Check BOQ against stock</span>
                </button>
                <p class="small text-muted mt-2 mb-0">Old .xls files: open in Excel and save as .xlsx first.</p>
            </form>
        </section>

        <section class="bom-panel p-3 p-md-4" aria-labelledby="bomRecentTitle">
            <div class="d-flex justify-content-between align-items-baseline mb-2">
                <h2 id="bomRecentTitle" class="h5 fw-bold mb-0" style="color: var(--navy)">Recent checks</h2>
                <span class="small text-muted">Bars show today's stock</span>
            </div>

            @if($imports->isEmpty())
                <div class="text-center py-5">
                    <i class="bi bi-list-check fs-1 text-muted d-block mb-2" aria-hidden="true"></i>
                    <p class="mb-1 fw-semibold">No BOQ checked yet</p>
                    <p class="small text-muted mb-0">Upload one on the left. It stays here so you can open it again or download it later.</p>
                </div>
            @else
                <ul class="bom-recent">
                    @foreach($imports as $import)
                        @php $s = $summaries[$import->id]; $total = max(1, $s['items']); $notIn = $s['unmatched'] + $s['no_qty']; @endphp
                        <li>
                            <div class="min-w-0">
                                <a href="{{ route('bom.show', $import) }}" class="bom-recent-name">{{ $import->subtitle ?: $import->title }}</a>
                                <div class="bom-recent-meta text-truncate">
                                    {{ $import->project?->name ? $import->project->name.', ' : '' }}{{ $s['items'] }} lines, checked {{ $import->created_at?->format('M j, Y') }}{{ $import->creator ? ' by '.$import->creator->name : '' }}
                                </div>
                            </div>
                            <div>
                                <div class="bom-strip" role="img" aria-label="{{ $s['in_stock'] }} in stock, {{ $s['partial'] }} partly, {{ $s['out'] }} out of stock, {{ $notIn }} not in catalog">
                                    @foreach(['in_stock' => $s['in_stock'], 'partial' => $s['partial'], 'out' => $s['out'], 'unmatched' => $notIn] as $key => $count)
                                        @if($count > 0)<span class="bom-seg-{{ $key }}" style="width: {{ round($count / $total * 100, 2) }}%"></span>@endif
                                    @endforeach
                                </div>
                                <div class="bom-recent-meta mt-1">{{ $s['in_stock'] }} of {{ $s['items'] }} ready from stock</div>
                            </div>
                            <div class="d-flex gap-1">
                                <a href="{{ route('bom.show', $import) }}" class="btn btn-sm btn-outline-secondary">Open</a>
                                <a href="{{ route('bom.export', [$import, 'xlsx']) }}" class="btn btn-sm btn-outline-success" aria-label="Download Excel for {{ $import->subtitle ?: $import->title }}"><i class="bi bi-download"></i></a>
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
@endsection

@push('scripts')
<script>
(function () {
    var drop = document.getElementById('bomDrop');
    var input = document.getElementById('bomFile');
    var title = document.getElementById('bomDropTitle');
    var hint = document.getElementById('bomDropHint');
    var icon = document.getElementById('bomDropIcon');
    var form = document.getElementById('bomUploadForm');
    if (!drop || !input) { return; }

    function size(bytes) { return bytes > 1048576 ? (bytes / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(bytes / 1024)) + ' KB'; }
    function show() {
        var file = input.files && input.files[0];
        drop.classList.toggle('has-file', !!file);
        drop.classList.remove('is-invalid');
        if (file) {
            title.innerHTML = '';
            var name = document.createElement('span');
            name.className = 'bom-drop-file';
            name.textContent = file.name;
            title.appendChild(name);
            hint.textContent = size(file.size) + '. Click to choose a different file.';
            icon.className = 'bi bi-file-earmark-check';
        }
    }
    input.addEventListener('change', show);
    ['dragenter', 'dragover'].forEach(function (e) { drop.addEventListener(e, function () { drop.classList.add('is-over'); }); });
    ['dragleave', 'drop'].forEach(function (e) { drop.addEventListener(e, function () { drop.classList.remove('is-over'); }); });

    form.addEventListener('submit', function (event) {
        if (!input.files || !input.files.length) {
            event.preventDefault();
            drop.classList.add('is-invalid');
            hint.textContent = 'Choose the BOQ file first.';
            input.focus();
            return;
        }
        var go = document.getElementById('bomGo');
        go.disabled = true;
        document.getElementById('bomGoSpin').classList.remove('d-none');
        document.getElementById('bomGoText').textContent = 'Reading and matching the BOQ…';
    });
})();
</script>
@endpush
