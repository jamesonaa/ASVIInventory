@extends('layouts.app')

@section('title', 'Categories & Subcategories')
@section('page-title', 'Item Categories & Subcategories')
@section('page-subtitle', 'Organize solar store hardware, SKU prefixes, and subcategories')

@section('content')
    @include('layouts.partials.catalog-tabs')

    <div class="row g-4">
        {{-- Categories --}}
        <div class="col-12 col-xl-7">
            <div class="asvi-card p-3 p-md-4 h-100">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
                    <div>
                        <h2 class="h5 fw-bold mb-0">Categories</h2>
                        <div class="small text-muted">{{ $categories->total() }} {{ \Illuminate\Support\Str::plural('category', $categories->total()) }}</div>
                    </div>

                    <button type="button" class="btn btn-asvi-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addCategoryModal">
                        <i class="bi bi-plus-lg me-1"></i>Add Category
                    </button>
                </div>

                <form method="GET" action="{{ route('categories.index') }}" class="row g-2 align-items-end mb-3">
                    <div class="col-12 col-sm-8">
                        <label for="q" class="form-label mb-1">Search Categories</label>
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                            <input type="text" id="q" name="q" value="{{ $search }}" class="form-control" placeholder="Search by name, code, or description...">
                        </div>
                    </div>
                    <div class="col-12 col-sm-4 d-flex gap-2">
                        <button type="submit" class="btn btn-outline-secondary btn-sm flex-grow-1">Search</button>
                        @if($search !== '')
                            <a href="{{ route('categories.index') }}" class="btn btn-outline-secondary btn-sm" title="Clear search">
                                <i class="bi bi-x-lg"></i>
                            </a>
                        @endif
                    </div>
                </form>

                @if($categories->isEmpty())
                    <div class="text-center py-4 border rounded small text-muted">
                        No categories found.
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="table asvi-table table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>Code</th>
                                    <th>Name</th>
                                    <th class="asvi-num">Items</th>
                                    <th class="text-end">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($categories as $category)
                                    @php
                                        $catPayload = [
                                            'id' => $category->id,
                                            'action' => route('categories.update', $category),
                                            'name' => $category->name,
                                            'code' => $category->code,
                                            'description' => $category->description,
                                        ];
                                    @endphp
                                    <tr>
                                        <td class="asvi-code fw-semibold">{{ $category->code }}</td>
                                        <td>
                                            <div class="fw-semibold">{{ $category->name }}</div>
                                            @if($category->description)
                                                <div class="text-muted" style="font-size: var(--asvi-font-label);">{{ $category->description }}</div>
                                            @endif
                                        </td>
                                        <td class="asvi-num">{{ $category->items_count }}</td>
                                        <td class="text-end text-nowrap">
                                            <button type="button"
                                                    class="btn btn-sm btn-outline-primary edit-cat-btn"
                                                    title="Edit category"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#editCategoryModal"
                                                    data-category='@json($catPayload)'>
                                                <i class="bi bi-pencil"></i>
                                            </button>
                                            <button type="button"
                                                    class="btn btn-sm btn-outline-danger"
                                                    title="Delete category"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#asviDeleteModal"
                                                    data-delete-action="{{ route('categories.destroy', $category) }}"
                                                    data-delete-name="{{ $category->name }}"
                                                    data-delete-warning="Categories with assigned items cannot be deleted.">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    @if($categories->hasPages())
                        <div class="mt-3">{{ $categories->links() }}</div>
                    @endif
                @endif
            </div>
        </div>

        {{-- Subcategories Management --}}
        <div class="col-12 col-xl-5">
            <div class="asvi-card p-3 p-md-4 h-100">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div>
                        <h2 class="h5 fw-bold mb-0">Subcategories</h2>
                        <div class="small text-muted">Grouped under parent categories</div>
                    </div>
                    <button type="button" class="btn btn-asvi-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addSubcategoryModal">
                        <i class="bi bi-plus-lg me-1"></i>Add Subcategory
                    </button>
                </div>

                @if($subcategories->isEmpty())
                    <p class="small text-muted mb-0">No subcategories created yet.</p>
                @else
                    <div class="table-responsive" style="max-height: 440px; overflow-y: auto;">
                        <table class="table asvi-table table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>Category</th>
                                    <th>Subcategory</th>
                                    <th class="asvi-num">Items</th>
                                    <th class="text-end"></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($subcategories as $sub)
                                    <tr>
                                        <td class="asvi-code text-muted">{{ $sub->category->code ?? '—' }}</td>
                                        <td class="fw-semibold">{{ $sub->name }}</td>
                                        <td class="asvi-num">{{ $sub->items_count }}</td>
                                        <td class="text-end">
                                            <button type="button"
                                                    class="btn btn-sm btn-outline-danger py-0 px-1"
                                                    title="Delete subcategory"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#asviDeleteModal"
                                                    data-delete-action="{{ route('subcategories.destroy', $sub) }}"
                                                    data-delete-name="{{ $sub->name }}"
                                                    data-delete-warning="Subcategories with assigned items cannot be deleted.">
                                                <i class="bi bi-trash small"></i>
                                            </button>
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

    @include('layouts.partials.delete-modal')

    @php
        $openAddCat = old('_form_context') === 'create_category';
        $openEditCat = old('_form_context') === 'edit_category';
        $editCatAction = $openEditCat && old('_edit_id') ? route('categories.update', old('_edit_id')) : '#';
        $openAddSub = old('_form_context') === 'create_subcategory';
    @endphp

    <x-form-modal id="addCategoryModal"
                  title="Add Category"
                  hint="3-letter code used in ASVI-CODE-0001 SKUs"
                  :action="route('categories.store')"
                  method="POST"
                  size="lg"
                  submitLabel="Save Category"
                  :autoOpen="$openAddCat">
        <input type="hidden" name="_form_context" value="create_category">
        <div class="row g-3">
            <div class="col-12 col-md-8">
                <label for="add_cat_name" class="form-label small fw-semibold">Category Name <span class="text-danger">*</span></label>
                <input type="text" id="add_cat_name" name="name" value="{{ $openAddCat ? old('name') : '' }}" class="form-control form-control-sm {{ $openAddCat && $errors->has('name') ? 'is-invalid' : '' }}" placeholder="e.g. Solar Panels" required>
                @if($openAddCat) @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
            </div>
            <div class="col-12 col-md-4">
                <label for="add_cat_code" class="form-label small fw-semibold">3-Letter Code <span class="text-danger">*</span></label>
                <input type="text" id="add_cat_code" name="code" maxlength="3" value="{{ $openAddCat ? old('code') : '' }}" class="form-control form-control-sm font-monospace text-uppercase {{ $openAddCat && $errors->has('code') ? 'is-invalid' : '' }}" placeholder="e.g. PNL" required>
                @if($openAddCat) @error('code') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
            </div>
            <div class="col-12">
                <label for="add_cat_desc" class="form-label small fw-semibold">Description</label>
                <input type="text" id="add_cat_desc" name="description" value="{{ $openAddCat ? old('description') : '' }}" class="form-control form-control-sm {{ $openAddCat && $errors->has('description') ? 'is-invalid' : '' }}" placeholder="Brief summary...">
            </div>
        </div>
    </x-form-modal>

    <x-form-modal id="editCategoryModal"
                  title="Edit Category"
                  :action="$editCatAction"
                  method="PUT"
                  size="lg"
                  submitLabel="Update Category"
                  :autoOpen="$openEditCat">
        <input type="hidden" name="_form_context" value="edit_category">
        <input type="hidden" name="_edit_id" id="edit_cat_id" value="{{ $openEditCat ? old('_edit_id') : '' }}">
        <div class="row g-3">
            <div class="col-12 col-md-8">
                <label for="edit_cat_name" class="form-label small fw-semibold">Category Name <span class="text-danger">*</span></label>
                <input type="text" id="edit_cat_name" name="name" value="{{ $openEditCat ? old('name') : '' }}" class="form-control form-control-sm {{ $openEditCat && $errors->has('name') ? 'is-invalid' : '' }}" required>
                @if($openEditCat) @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
            </div>
            <div class="col-12 col-md-4">
                <label for="edit_cat_code" class="form-label small fw-semibold">3-Letter Code <span class="text-danger">*</span></label>
                <input type="text" id="edit_cat_code" name="code" maxlength="3" value="{{ $openEditCat ? old('code') : '' }}" class="form-control form-control-sm font-monospace text-uppercase {{ $openEditCat && $errors->has('code') ? 'is-invalid' : '' }}" required>
                @if($openEditCat) @error('code') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
            </div>
            <div class="col-12">
                <label for="edit_cat_desc" class="form-label small fw-semibold">Description</label>
                <input type="text" id="edit_cat_desc" name="description" value="{{ $openEditCat ? old('description') : '' }}" class="form-control form-control-sm {{ $openEditCat && $errors->has('description') ? 'is-invalid' : '' }}">
            </div>
        </div>
    </x-form-modal>

    <x-form-modal id="addSubcategoryModal"
                  title="Add Subcategory"
                  :action="route('subcategories.store')"
                  method="POST"
                  size="lg"
                  submitLabel="Save Subcategory"
                  :autoOpen="$openAddSub">
        <input type="hidden" name="_form_context" value="create_subcategory">
        <div class="row g-3">
            <div class="col-12 col-md-6">
                <label for="sub_category_id" class="form-label small fw-semibold">Parent Category <span class="text-danger">*</span></label>
                <select id="sub_category_id" name="category_id" class="form-select form-select-sm {{ $openAddSub && $errors->has('category_id') ? 'is-invalid' : '' }}" required>
                    <option value="">Select category...</option>
                    @foreach($allCategories as $catOption)
                        <option value="{{ $catOption->id }}" {{ $openAddSub && (string) old('category_id') === (string) $catOption->id ? 'selected' : '' }}>
                            {{ $catOption->name }} ({{ $catOption->code }})
                        </option>
                    @endforeach
                </select>
                @if($openAddSub) @error('category_id') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
            </div>
            <div class="col-12 col-md-6">
                <label for="sub_name" class="form-label small fw-semibold">Subcategory Name <span class="text-danger">*</span></label>
                <input type="text" id="sub_name" name="name" value="{{ $openAddSub ? old('name') : '' }}" class="form-control form-control-sm {{ $openAddSub && $errors->has('name') ? 'is-invalid' : '' }}" placeholder="e.g. Bifacial" required>
                @if($openAddSub) @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
            </div>
        </div>
    </x-form-modal>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const editModal = document.getElementById('editCategoryModal');
    if (editModal) {
        const form = editModal.querySelector('form');
        document.querySelectorAll('.edit-cat-btn').forEach((btn) => {
            btn.addEventListener('click', () => {
                const d = JSON.parse(btn.dataset.category || '{}');
                form.setAttribute('action', d.action || '#');
                document.getElementById('edit_cat_id').value = d.id || '';
                document.getElementById('edit_cat_name').value = d.name || '';
                document.getElementById('edit_cat_code').value = d.code || '';
                document.getElementById('edit_cat_desc').value = d.description || '';
            });
        });
    }
});
</script>
@endpush
