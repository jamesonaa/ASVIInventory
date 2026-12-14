@extends('layouts.app')

@section('title', 'BOM Check')
@section('page-title', 'BOM Check')
@section('page-subtitle', 'Upload a BOQ / BOM and see what we have in stock')

@section('content')
    @include('bom._styles')
    <div class="row g-3">
        <div class="col-lg-5">
            <div class="asvi-card p-3 p-md-4 h-100">
                <h2 class="h5 fw-bold mb-1">Check a BOQ against stock</h2>
                <p class="small text-muted mb-3">
                    Upload the Bill of Quantities as an Excel file (.xlsx) or CSV. Each line is matched to an item in our
                    inventory and coloured by what is available now (on hand minus reserved). Stock is not changed.
                </p>

                <form method="POST" action="{{ route('bom.store') }}" enctype="multipart/form-data" class="vstack gap-3">
                    @csrf
                    <div>
                        <label for="bomFile" class="form-label fw-semibold">BOQ file</label>
                        <input type="file" id="bomFile" name="file" required
                               accept=".xlsx,.csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet,text/csv"
                               class="form-control @error('file') is-invalid @enderror">
                        @error('file')<div class="invalid-feedback">{{ $message }}</div>@enderror
                        <div class="form-text">
                            The sheet needs a <strong>Description</strong> column and a <strong>Qty</strong> column; Unit, Brand and
                            Supplier are kept too. Section rows like "A. MAIN COMPONENTS" stay as headings. Old .xls files: open
                            them in Excel and save as .xlsx first.
                        </div>
                    </div>
                    <div>
                        <label for="bomProject" class="form-label fw-semibold">Project <span class="text-muted fw-normal">(optional)</span></label>
                        <select id="bomProject" name="project_id" class="form-select @error('project_id') is-invalid @enderror">
                            <option value="">— None —</option>
                            @foreach($projects as $project)
                                <option value="{{ $project->id }}" @selected((string) old('project_id') === (string) $project->id)>
                                    {{ $project->code ? $project->code.' · ' : '' }}{{ $project->name }}
                                </option>
                            @endforeach
                        </select>
                        @error('project_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div>
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-upload me-1"></i> Upload and check
                        </button>
                    </div>
                </form>

                <div class="bom-legend mt-4" aria-label="Colour key">
                    <span class="bom-chip bom-in_stock">In stock</span>
                    <span class="bom-chip bom-partial">Partly in stock</span>
                    <span class="bom-chip bom-out">Out of stock</span>
                    <span class="bom-chip bom-unmatched">Not in catalog</span>
                </div>
            </div>
        </div>

        <div class="col-lg-7">
            <div class="asvi-card p-3 p-md-4 h-100">
                <h2 class="h5 fw-bold mb-3">Recent checks</h2>
                @if($imports->isEmpty())
                    <div class="text-center py-5 border rounded bg-light bg-opacity-50">
                        <i class="bi bi-list-check fs-1 text-muted d-block mb-2"></i>
                        <p class="small text-muted mb-0">No BOQ checked yet. Upload one on the left.</p>
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>BOQ</th>
                                    <th>Project</th>
                                    <th class="text-end">Lines</th>
                                    <th>Checked</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($imports as $import)
                                    <tr>
                                        <td>
                                            <a href="{{ route('bom.show', $import) }}" class="fw-semibold">{{ $import->subtitle ?: $import->title }}</a>
                                            <div class="small text-muted text-truncate" style="max-width: 320px;">{{ $import->original_name }}</div>
                                        </td>
                                        <td class="small">{{ $import->project?->name ?? '—' }}</td>
                                        <td class="text-end">{{ $import->item_count }}</td>
                                        <td class="small text-nowrap">
                                            {{ $import->created_at?->format('M j, Y g:i A') }}
                                            <div class="text-muted">{{ $import->creator?->name }}</div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>
@endsection
