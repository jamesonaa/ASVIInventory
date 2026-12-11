@extends('layouts.app')

@section('title', 'Inventory List')
@section('page-title', 'Inventory List')
@section('page-subtitle', $activeItemTotal . ' active items · ' . $categoryTotal . ' categories')

@section('content')
    @include('layouts.partials.catalog-tabs')

    <div class="asvi-card p-3 p-md-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
            <div>
                <h2 class="h5 fw-bold mb-0">Inventory List</h2>
                <div class="small text-muted">
                    Showing {{ $items->firstItem() ?? 0 }}–{{ $items->lastItem() ?? 0 }} of {{ $items->total() }} {{ \Illuminate\Support\Str::plural('item', $items->total()) }}
                </div>
            </div>

            <div class="d-flex flex-wrap gap-2">
                <a href="{{ route('qr.scan') }}" class="btn btn-outline-secondary"><i class="bi bi-qr-code-scan me-1"></i>Scan QR</a>
                @if($items->count() > 0)
                    <a href="{{ route('items.qr.labels', ['ids' => $items->pluck('id')->all()]) }}" target="_blank" rel="noopener" class="btn btn-outline-secondary"
                       title="Print QR labels for the items on this page"><i class="bi bi-printer me-1"></i>QR labels</a>
                @endif
                @can('create', App\Models\Item::class)
                    <button type="button" class="btn btn-asvi-primary" data-bs-toggle="modal" data-bs-target="#addItemModal">
                        <i class="bi bi-plus-lg me-1"></i>Add Item
                    </button>
                @endcan
            </div>
        </div>

        {{-- Search & Filters --}}
        <form method="GET" action="{{ route('items.index') }}" id="catalogFilterForm" class="mb-3">
            <input type="hidden" name="status" value="{{ $status }}">

            <div class="row g-2 align-items-end mb-3">
                <div class="col-12 col-lg-5">
                    <label for="q" class="form-label small fw-semibold mb-1">Search</label>
                    <div class="input-group">
                        <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                        <input type="text"
                               id="q"
                               name="q"
                               value="{{ $search }}"
                               class="form-control"
                               placeholder="Name, code, brand, model, spec, or old name...">
                    </div>
                </div>

                @if($ledgerMode)
                    <div class="col-12 col-sm-6 col-lg-3">
                        <label for="boq_part" class="form-label small fw-semibold mb-1">BOQ Part</label>
                        <select id="boq_part" name="boq_part" class="form-select" onchange="this.form.submit()">
                            <option value="">All BOQ parts</option>
                            @foreach($boqParts as $part)
                                <option value="{{ $part }}" {{ $boqPart === $part ? 'selected' : '' }}>{{ $part }}</option>
                            @endforeach
                        </select>
                    </div>
                @endif

                <div class="col-12 col-sm-6 col-lg-3">
                    <label for="category_id" class="form-label small fw-semibold mb-1">Category</label>
                    <select id="category_id" name="category_id" class="form-select">
                        <option value="">All categories</option>
                        @foreach($categories as $category)
                            <option value="{{ $category->id }}" {{ $categoryId === $category->id ? 'selected' : '' }}>
                                {{ $category->name }} ({{ $category->code }})
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-12 col-sm-6 col-lg-2">
                    <label for="per_page" class="form-label small fw-semibold mb-1">Rows per page</label>
                    <select id="per_page" name="per_page" class="form-select" onchange="this.form.submit()">
                        @foreach([10, 25, 50, 100] as $size)
                            <option value="{{ $size }}" {{ $perPage === $size ? 'selected' : '' }}>{{ $size }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="col-12 col-lg-2 d-flex gap-2">
                    <button type="submit" class="btn btn-outline-secondary flex-grow-1">Apply</button>
                    @if($search !== '' || $categoryId > 0 || $status !== '' || $showInactive)
                        <a href="{{ route('items.index') }}" class="btn btn-outline-secondary" title="Reset filters">
                            <i class="bi bi-x-lg"></i>
                        </a>
                    @endif
                </div>
            </div>

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                {{-- Filter Chips --}}
                <div class="d-flex flex-wrap gap-2">
                    @php
                        $chipQuery = fn (string $targetStatus): string => route('items.index', array_filter([
                            'q' => $search !== '' ? $search : null,
                            'category_id' => $categoryId > 0 ? $categoryId : null,
                            'boq_part' => ($boqPart ?? '') !== '' ? $boqPart : null,
                            'show_inactive' => $showInactive ? 1 : null,
                            'per_page' => $perPage !== 25 ? $perPage : null,
                            'status' => $targetStatus !== '' ? $targetStatus : null,
                        ]));
                    @endphp

                    @if($ledgerMode)
                        <a href="{{ $chipQuery('') }}"
                           class="btn btn-sm {{ $status === '' ? 'btn-asvi-primary' : 'btn-outline-secondary bg-white' }}">
                            All <span class="ms-1 opacity-75">{{ $counts['all'] }}</span>
                        </a>
                        @foreach($ledgerStatusFilters as $key => $label)
                            <a href="{{ $chipQuery($key) }}"
                               class="btn btn-sm {{ $status === $key ? 'btn-asvi-primary' : 'btn-outline-secondary bg-white' }}">
                                <span class="badge {{ \App\Services\Ledger\StockStatus::badgeClass($label) }} me-1">&nbsp;</span>{{ ['OK' => 'Approved', 'Reorder' => 'Pending'][$label] ?? $label }} <span class="ms-1 opacity-75">{{ $ledgerCounts[$key] ?? 0 }}</span>
                            </a>
                        @endforeach
                    @else
                    <a href="{{ $chipQuery('') }}"
                       class="btn btn-sm {{ $status === '' ? 'btn-asvi-primary' : 'btn-outline-secondary bg-white' }}">
                        All <span class="ms-1 opacity-75">{{ $counts['all'] }}</span>
                    </a>

                    <a href="{{ $chipQuery('below_min') }}"
                       class="btn btn-sm {{ $status === 'below_min' ? 'btn-asvi-primary' : 'btn-outline-secondary bg-white' }}">
                        <span class="asvi-dot asvi-dot-warning me-1"></span>Below minimum <span class="ms-1 opacity-75">{{ $counts['below_min'] }}</span>
                    </a>

                    <a href="{{ $chipQuery('out_of_stock') }}"
                       class="btn btn-sm {{ $status === 'out_of_stock' ? 'btn-asvi-primary' : 'btn-outline-secondary bg-white' }}">
                        <span class="asvi-dot asvi-dot-danger me-1"></span>Out of stock <span class="ms-1 opacity-75">{{ $counts['out_of_stock'] }}</span>
                    </a>
                    @endif
                </div>

                {{-- Show Inactive & Removed --}}
                <div class="form-check mb-0">
                    <input class="form-check-input"
                           type="checkbox"
                           id="show_inactive"
                           name="show_inactive"
                           value="1"
                           {{ $showInactive ? 'checked' : '' }}
                           onchange="this.form.submit()">
                    <label class="form-check-label small fw-semibold" for="show_inactive">
                        Show inactive &amp; removed
                    </label>
                </div>
            </div>
        </form>

        {{-- Items Table --}}
        @if($items->isEmpty())
            <div class="text-center py-5 border rounded bg-light bg-opacity-50">
                <i class="bi bi-box-seam fs-1 text-muted d-block mb-2"></i>
                <h3 class="h6 fw-bold mb-1">No items found</h3>
                <p class="small text-muted mb-3">
                    No catalog items match your current search or filter settings.
                </p>
                @can('create', App\Models\Item::class)
                    <button type="button" class="btn btn-asvi-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addItemModal">
                        <i class="bi bi-plus-lg me-1"></i>Add Item
                    </button>
                @endcan
            </div>
        @elseif($ledgerMode)
            @include('items.partials.ledger-table')
        @else
            <div class="table-responsive">
                <table class="table asvi-table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Item</th>
                            <th>Category</th>
                            <th>Unit</th>
                            <th class="asvi-num">On Hand</th>
                            <th class="asvi-num">Available</th>
                            <th class="asvi-num">Min</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($items as $item)
                            @php
                                $isTrashed = $item->trashed();
                                $isMuted = $isTrashed || ! $item->is_active;
                            @endphp
                            <tr class="{{ $isMuted ? 'opacity-75' : '' }}">
                                <td class="asvi-code fw-semibold text-nowrap">{{ $item->sku }}</td>
                                <td>
                                    @if(! $isTrashed)
                                        <a href="{{ route('items.show', $item) }}" class="fw-semibold text-decoration-none text-dark">
                                            {{ $item->name }}
                                        </a>
                                    @else
                                        <span class="fw-semibold text-muted text-decoration-line-through">{{ $item->name }}</span>
                                    @endif

                                    <div class="text-muted" style="font-size: var(--asvi-font-label);">
                                        @if($item->brand || $item->model)
                                            <span>{{ collect([$item->brand, $item->model])->filter()->implode(' · ') }}</span>
                                        @endif
                                        @if($item->spec)
                                            <span>{{ ($item->brand || $item->model) ? ' · ' : '' }}{{ $item->spec }}</span>
                                        @endif
                                        @if($item->old_name)
                                            <span class="d-block">Formerly: {{ $item->old_name }}</span>
                                        @endif
                                    </div>
                                </td>
                                <td>
                                    <div>{{ $item->category->name ?? 'Uncategorized' }}</div>
                                    @if($item->subcategory)
                                        <div class="text-muted" style="font-size: var(--asvi-font-label);">{{ $item->subcategory->name }}</div>
                                    @endif
                                </td>
                                <td class="font-monospace">{{ $item->unit }}</td>
                                <td class="asvi-num fw-semibold">
                                    {{ \App\Models\Item::formatQuantity($item->current_stock, $item->unit) }}
                                </td>
                                <td class="asvi-num fw-semibold">
                                    {{ \App\Models\Item::formatQuantity($item->available_stock, $item->unit) }}
                                </td>
                                <td class="asvi-num text-muted">
                                    {{ (float) $item->min_stock_level > 0 ? \App\Models\Item::formatQuantity($item->min_stock_level, $item->unit) : '—' }}
                                </td>
                                <td class="text-nowrap">
                                    @if($isTrashed)
                                        <span class="badge text-bg-dark">Removed</span>
                                    @else
                                        @php
                                            $badgeClass = match ($item->stock_status) {
                                                'In stock' => 'text-bg-success',
                                                'Below minimum' => 'text-bg-warning',
                                                default => 'text-bg-danger',
                                            };
                                        @endphp
                                        <span class="badge {{ $badgeClass }}">{{ $item->stock_status }}</span>
                                        @unless($item->is_active)
                                            <span class="badge text-bg-secondary ms-1">Inactive</span>
                                        @endunless
                                    @endif
                                </td>
                                <td class="text-end text-nowrap">
                                    @if($isTrashed)
                                        @can('update', $item)
                                            <form method="POST" action="{{ route('items.restore', $item->id) }}" class="d-inline">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit" class="btn btn-sm btn-outline-success" title="Restore item">
                                                    <i class="bi bi-arrow-counterclockwise me-1"></i>Restore
                                                </button>
                                            </form>
                                        @endcan
                                    @else
                                        <a href="{{ route('items.show', $item) }}"
                                           class="btn btn-sm btn-outline-secondary"
                                           title="View details & transactions">
                                            <i class="bi bi-eye"></i>
                                        </a>
                                        @include('items.partials.qr-button', ['item' => $item])

                                        @can('update', $item)
                                            @php
                                                $editPayload = [
                                                    'id' => $item->id,
                                                    'action' => route('items.update', $item),
                                                    'sku' => $item->sku,
                                                    'name' => $item->name,
                                                    'category_id' => $item->category_id,
                                                    'subcategory_id' => $item->subcategory_id,
                                                    'unit' => $item->unit,
                                                    'brand' => $item->brand,
                                                    'model' => $item->model,
                                                    'spec' => $item->spec,
                                                    'min_stock_level' => \App\Models\Item::allowsDecimals($item->unit) ? (float) $item->min_stock_level : (int) $item->min_stock_level,
                                                    'reorder_qty' => $item->reorder_qty !== null ? (\App\Models\Item::allowsDecimals($item->unit) ? (float) $item->reorder_qty : (int) $item->reorder_qty) : '',
                                                    'default_supplier_id' => $item->default_supplier_id,
                                                    'old_name' => $item->old_name,
                                                    'description' => $item->description,
                                                    'is_active' => (bool) $item->is_active,
                                                ];
                                            @endphp
                                            <button type="button"
                                                    class="btn btn-sm btn-outline-primary edit-item-btn"
                                                    title="Edit item"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#editItemModal"
                                                    data-item='@json($editPayload)'>
                                                <i class="bi bi-pencil"></i>
                                            </button>

                                            <form method="POST" action="{{ route('items.toggle-active', $item) }}" class="d-inline">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit"
                                                        class="btn btn-sm {{ $item->is_active ? 'btn-outline-warning' : 'btn-outline-success' }}"
                                                        title="{{ $item->is_active ? 'Deactivate item' : 'Reactivate item' }}">
                                                    <i class="bi {{ $item->is_active ? 'bi-pause-circle' : 'bi-play-circle' }}"></i>
                                                </button>
                                            </form>
                                        @endcan

                                        @can('delete', $item)
                                            <button type="button"
                                                    class="btn btn-sm btn-outline-danger"
                                                    title="Delete item"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#asviDeleteModal"
                                                    data-delete-action="{{ route('items.destroy', $item) }}"
                                                    data-delete-name="[{{ $item->sku }}] {{ $item->name }}"
                                                    data-delete-warning="Items with transaction history beyond the opening balance cannot be deleted; deactivate them instead.">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        @endcan
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

        @endif

        {{-- Page links, shared by the Stock On Hand layout and the classic layout --}}
        @if($items->hasPages())
            <div class="mt-3 d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div class="small text-muted">
                    Showing {{ $items->firstItem() }}–{{ $items->lastItem() }} of {{ $items->total() }} items
                </div>
                <div>
                    {{ $items->links() }}
                </div>
            </div>
        @endif
    </div>

    @include('layouts.partials.delete-modal')

    @can('create', App\Models\Item::class)
        @php
            $openAddItem = old('_form_context') === 'create_item' || request('open') === 'create';
            $openEditItem = old('_form_context') === 'edit_item';
            $editItemAction = $openEditItem && old('_edit_id') ? route('items.update', old('_edit_id')) : '#';
        @endphp

        <x-form-modal id="addItemModal"
                      title="Add Item"
                      hint="Code is assigned when you save"
                      :action="route('items.store')"
                      method="POST"
                      size="lg"
                      submitLabel="Save Item"
                      :autoOpen="$openAddItem"
                      footerNote="Decimals allowed only for m and kg.">
            @include('items.partials.form-fields', ['mode' => 'create'])
        </x-form-modal>

        <x-form-modal id="editItemModal"
                      title="Edit Item"
                      hint="Code &amp; stock are read-only"
                      :action="$editItemAction"
                      method="PUT"
                      size="lg"
                      submitLabel="Update Item"
                      :autoOpen="$openEditItem"
                      footerNote="Stock changes only through transactions.">
            @include('items.partials.form-fields', ['mode' => 'edit'])
        </x-form-modal>

        @push('scripts')
        <script>
document.addEventListener('DOMContentLoaded', () => {
    const decimalUnits = @json(\App\Models\Item::DECIMAL_UNITS);

    const syncContainerControls = (container) => {
        const catSelect = container.querySelector('.item-cat-select');
        const subSelect = container.querySelector('.item-subcat-select');
        const unitSelect = container.querySelector('.item-unit-select');
        const qtyInputs = container.querySelectorAll('.item-qty-input');

        const filterSubs = () => {
            if (!catSelect || !subSelect) return;
            const selectedCat = catSelect.value;
            Array.from(subSelect.options).forEach((opt) => {
                if (!opt.value) {
                    opt.hidden = false;
                    return;
                }
                const matches = selectedCat !== '' && opt.dataset.categoryId === selectedCat;
                opt.hidden = !matches;
                if (!matches && opt.selected) {
                    subSelect.value = '';
                }
            });
        };

        const syncStep = () => {
            if (!unitSelect) return;
            const allowDecimals = decimalUnits.includes(unitSelect.value);
            qtyInputs.forEach((input) => {
                input.step = allowDecimals ? '0.01' : '1';
            });
        };

        if (catSelect) {
            catSelect.addEventListener('change', filterSubs);
            filterSubs();
        }
        if (unitSelect) {
            unitSelect.addEventListener('change', syncStep);
            syncStep();
        }

        return { filterSubs, syncStep };
    };

    document.querySelectorAll('[data-item-fields]').forEach((container) => {
        syncContainerControls(container);
    });

    const editModalEl = document.getElementById('editItemModal');
    if (editModalEl) {
        const editForm = editModalEl.querySelector('form');
        const editContainer = editModalEl.querySelector('[data-item-fields]');
        const { filterSubs, syncStep } = syncContainerControls(editContainer);

        document.querySelectorAll('.edit-item-btn').forEach((btn) => {
            btn.addEventListener('click', () => {
                const data = JSON.parse(btn.dataset.item || '{}');
                editForm.setAttribute('action', data.action || '#');
                document.getElementById('edit_item_id').value = data.id || '';
                document.getElementById('edit_item_sku_hidden').value = data.sku || '';
                document.getElementById('edit_sku_display').value = data.sku || '';
                document.getElementById('edit_name').value = data.name || '';
                document.getElementById('edit_category_id').value = data.category_id || '';
                filterSubs();
                document.getElementById('edit_subcategory_id').value = data.subcategory_id || '';
                document.getElementById('edit_unit').value = data.unit || 'pc';
                syncStep();
                document.getElementById('edit_brand').value = data.brand || '';
                document.getElementById('edit_model').value = data.model || '';
                document.getElementById('edit_spec').value = data.spec || '';
                document.getElementById('edit_min_stock_level').value = data.min_stock_level ?? '0';
                document.getElementById('edit_reorder_qty').value = data.reorder_qty ?? '';
                document.getElementById('edit_default_supplier_id').value = data.default_supplier_id || '';
                document.getElementById('edit_old_name').value = data.old_name || '';
                document.getElementById('edit_description').value = data.description || '';
                document.getElementById('edit_is_active').checked = Boolean(data.is_active);
            });
        });
    }
});
</script>
@endpush
@endcan
    @include('items.partials.qr-modal')
@endsection
