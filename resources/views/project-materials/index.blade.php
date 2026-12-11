@extends('layouts.app')

@section('title', 'Project Materials')
@section('page-title', 'Project Materials')
@section('page-subtitle', 'Materials issued to each project, from the ledger\'s Issued tab')

@section('content')
    <div class="asvi-card p-3 p-md-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
            <div>
                <h2 class="h5 fw-bold mb-0">Project Materials</h2>
                <div class="small text-muted" data-live-region="count">
                    {{ $projects->count() }} of {{ $projectTotal }} {{ \Illuminate\Support\Str::plural('project', $projectTotal) }}
                    · {{ $projects->where('line_count', '>', 0)->count() }} with deliveries
                </div>
            </div>
        </div>

        <form method="GET" action="{{ route('project-materials.index') }}" class="catalog-filters mb-3" role="search" data-live-filter>
            <label for="q" class="form-label catalog-filter-label">Search projects</label>
            <div class="catalog-search">
                <i class="bi bi-search catalog-search-icon" aria-hidden="true"></i>
                <input type="search" id="q" name="q" value="{{ $search }}" class="form-control" autocomplete="off"
                       placeholder="Project name, code or location...">
                <span class="spinner-border spinner-border-sm catalog-search-spinner" role="status" aria-hidden="true"></span>
            </div>
            <button type="submit" class="visually-hidden">Search</button>
            <noscript><button type="submit" class="btn btn-outline-secondary btn-sm mt-2">Search</button></noscript>
        </form>

        <div data-live-region="results" class="catalog-results" aria-live="polite">
            @if($projects->isEmpty())
                <div class="text-center py-5 border rounded bg-light bg-opacity-50">
                    <i class="bi bi-buildings fs-1 text-muted d-block mb-2"></i>
                    <h3 class="h6 fw-bold mb-1">No projects found</h3>
                    <p class="small text-muted mb-0">
                        @if($search !== '')
                            Nothing matches "{{ $search }}". <a href="{{ route('project-materials.index') }}" data-live-clear>Clear search</a>
                        @else
                            Projects appear here once they are used in the ledger's Issued tab.
                        @endif
                    </p>
                </div>
            @else
                {{-- Phone: one card per project --}}
                <div class="d-md-none catalog-cards">
                    @foreach($projects as $project)
                        <a href="{{ route('project-materials.show', $project) }}" class="catalog-card text-decoration-none text-reset">
                            <span class="catalog-card-main">
                                <span class="catalog-code">{{ $project->code }}</span>
                                <span class="d-block fw-semibold mt-1">{{ $project->name }}</span>
                                <span class="d-block small text-muted mt-1">
                                    @if($project->line_count > 0)
                                        {{ $project->first_date?->format('M j, Y') }} – {{ $project->last_date?->format('M j, Y') }}
                                    @else
                                        No deliveries yet
                                    @endif
                                </span>
                            </span>
                            <span class="catalog-card-side">
                                <span class="catalog-card-qty">{{ $project->item_count }} <small>items</small></span>
                                <span class="small text-muted">{{ $project->line_count }} {{ \Illuminate\Support\Str::plural('line', $project->line_count) }}</span>
                            </span>
                        </a>
                    @endforeach
                </div>

                <div class="table-responsive catalog-table-wrap d-none d-md-block">
                    <table class="table asvi-table catalog-table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Project</th>
                                <th>Location</th>
                                <th class="asvi-num">Lines</th>
                                <th class="asvi-num">Different items</th>
                                <th class="asvi-num catalog-col-onhand">Total qty issued</th>
                                <th>First delivery</th>
                                <th>Last delivery</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($projects as $project)
                                @php $zero = $project->line_count === 0 ? ' catalog-zero' : ''; @endphp
                                <tr>
                                    <td class="catalog-col-name">
                                        <span class="catalog-code me-2">{{ $project->code }}</span>
                                        <a href="{{ route('project-materials.show', $project) }}" class="catalog-item-link">{{ $project->name }}</a>
                                    </td>
                                    <td class="catalog-col-meta">{{ $project->location }}</td>
                                    <td class="asvi-num{{ $zero }}">{{ number_format($project->line_count) }}</td>
                                    <td class="asvi-num{{ $zero }}">{{ number_format($project->item_count) }}</td>
                                    <td class="asvi-num catalog-col-onhand{{ $zero }}">{{ rtrim(rtrim(number_format($project->total_qty, 2), '0'), '.') }}</td>
                                    <td class="text-nowrap small">{{ $project->first_date?->format('M j, Y') ?? '—' }}</td>
                                    <td class="text-nowrap small">{{ $project->last_date?->format('M j, Y') ?? '—' }}</td>
                                    <td class="text-end">
                                        <a href="{{ route('project-materials.show', $project) }}" class="btn btn-sm btn-outline-secondary">
                                            View <i class="bi bi-chevron-right"></i>
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="small text-muted mt-2 mb-0">Total qty adds up every unit (pc, m, kg...) issued to the project; open a project for per-item totals.</p>
            @endif
        </div>
    </div>
@endsection

@push('scripts')
    <script src="{{ asset('js/asvi-live-filter.js') }}" defer></script>
@endpush
