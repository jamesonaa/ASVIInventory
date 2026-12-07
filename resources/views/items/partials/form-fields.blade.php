@php
    $isEdit = $mode === 'edit';
    $p = $isEdit ? 'edit_' : 'add_';
    $ctx = $isEdit ? 'edit_item' : 'create_item';
    $hasErr = old('_form_context') === $ctx;
    $v = fn (string $field, mixed $fallback = '') => $hasErr ? old($field, $fallback) : $fallback;
    $selectedUnit = $v('unit', 'pc');
    $allowsDecimals = \App\Models\Item::allowsDecimals($selectedUnit);
@endphp

<input type="hidden" name="_form_context" value="{{ $ctx }}">
@if($isEdit)
    <input type="hidden" name="_edit_id" id="edit_item_id" value="{{ $hasErr ? old('_edit_id') : '' }}">
    <input type="hidden" name="_edit_sku" id="edit_item_sku_hidden" value="{{ $hasErr ? old('_edit_sku') : '' }}">
@endif

<div class="row g-3" data-item-fields="{{ $mode }}">
    <div class="col-12 col-md-4">
        <label for="{{ $p }}name" class="form-label small fw-semibold">Item Name <span class="text-danger">*</span></label>
        <input type="text"
               id="{{ $p }}name"
               name="name"
               value="{{ $v('name') }}"
               class="form-control form-control-sm {{ $hasErr && $errors->has('name') ? 'is-invalid' : '' }}"
               placeholder="e.g. 550W Solar Panel"
               required>
        @if($hasErr) @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
    </div>

    <div class="col-12 col-md-4">
        <label for="{{ $p }}category_id" class="form-label small fw-semibold">Category <span class="text-danger">*</span></label>
        <select id="{{ $p }}category_id"
                name="category_id"
                class="form-select form-select-sm item-cat-select {{ $hasErr && $errors->has('category_id') ? 'is-invalid' : '' }}"
                required>
            <option value="">Select category...</option>
            @foreach($categories as $category)
                <option value="{{ $category->id }}" {{ (string) $v('category_id') === (string) $category->id ? 'selected' : '' }}>
                    {{ $category->name }} ({{ $category->code }})
                </option>
            @endforeach
        </select>
        @if($hasErr) @error('category_id') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
    </div>

    <div class="col-12 col-md-4">
        <label for="{{ $p }}unit" class="form-label small fw-semibold">Unit <span class="text-danger">*</span></label>
        <select id="{{ $p }}unit"
                name="unit"
                class="form-select form-select-sm item-unit-select {{ $hasErr && $errors->has('unit') ? 'is-invalid' : '' }}"
                required>
            @foreach($units as $unitOption)
                <option value="{{ $unitOption }}" {{ $selectedUnit === $unitOption ? 'selected' : '' }}>
                    {{ $unitOption }} {{ \App\Models\Item::allowsDecimals($unitOption) ? '(decimals allowed)' : '(whole only)' }}
                </option>
            @endforeach
        </select>
        @if($hasErr) @error('unit') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
    </div>

    <div class="col-12 col-md-4">
        <label for="{{ $p }}subcategory_id" class="form-label small fw-semibold">Subcategory</label>
        <select id="{{ $p }}subcategory_id"
                name="subcategory_id"
                class="form-select form-select-sm item-subcat-select {{ $hasErr && $errors->has('subcategory_id') ? 'is-invalid' : '' }}">
            <option value="">Optional...</option>
            @foreach($subcategories as $subcategory)
                <option value="{{ $subcategory->id }}"
                        data-category-id="{{ $subcategory->category_id }}"
                        {{ (string) $v('subcategory_id') === (string) $subcategory->id ? 'selected' : '' }}>
                    {{ $subcategory->name }}
                </option>
            @endforeach
        </select>
        @if($hasErr) @error('subcategory_id') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
    </div>

    <div class="col-12 col-md-4">
        <label for="{{ $p }}brand" class="form-label small fw-semibold">Brand</label>
        <input type="text"
               id="{{ $p }}brand"
               name="brand"
               value="{{ $v('brand') }}"
               class="form-control form-control-sm {{ $hasErr && $errors->has('brand') ? 'is-invalid' : '' }}"
               placeholder="e.g. JA Solar, Deye">
        @if($hasErr) @error('brand') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
    </div>

    <div class="col-12 col-md-4">
        <label for="{{ $p }}model" class="form-label small fw-semibold">Model</label>
        <input type="text"
               id="{{ $p }}model"
               name="model"
               value="{{ $v('model') }}"
               class="form-control form-control-sm {{ $hasErr && $errors->has('model') ? 'is-invalid' : '' }}"
               placeholder="e.g. JAM72S30-550/MR">
        @if($hasErr) @error('model') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
    </div>

    <div class="col-12 col-md-4">
        <label for="{{ $p }}spec" class="form-label small fw-semibold">Specification</label>
        <input type="text"
               id="{{ $p }}spec"
               name="spec"
               value="{{ $v('spec') }}"
               class="form-control form-control-sm {{ $hasErr && $errors->has('spec') ? 'is-invalid' : '' }}"
               placeholder="e.g. 550W Half-Cut Mono">
        @if($hasErr) @error('spec') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
    </div>

    <div class="col-12 col-md-4">
        <label for="{{ $p }}min_stock_level" class="form-label small fw-semibold">Minimum Level <span class="text-danger">*</span></label>
        <input type="number"
               step="{{ $allowsDecimals ? '0.01' : '1' }}"
               min="0"
               id="{{ $p }}min_stock_level"
               name="min_stock_level"
               value="{{ $v('min_stock_level', '0') }}"
               class="form-control form-control-sm item-qty-input {{ $hasErr && $errors->has('min_stock_level') ? 'is-invalid' : '' }}"
               required>
        @if($hasErr) @error('min_stock_level') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
    </div>

    <div class="col-12 col-md-4">
        <label for="{{ $p }}reorder_qty" class="form-label small fw-semibold">Reorder Qty</label>
        <input type="number"
               step="{{ $allowsDecimals ? '0.01' : '1' }}"
               min="0"
               id="{{ $p }}reorder_qty"
               name="reorder_qty"
               value="{{ $v('reorder_qty') }}"
               class="form-control form-control-sm item-qty-input {{ $hasErr && $errors->has('reorder_qty') ? 'is-invalid' : '' }}"
               placeholder="Optional">
        @if($hasErr) @error('reorder_qty') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
    </div>

    <div class="col-12 col-md-4">
        <label for="{{ $p }}default_supplier_id" class="form-label small fw-semibold">Default Supplier</label>
        <select id="{{ $p }}default_supplier_id"
                name="default_supplier_id"
                class="form-select form-select-sm {{ $hasErr && $errors->has('default_supplier_id') ? 'is-invalid' : '' }}">
            <option value="">None / choose on receipt</option>
            @foreach($suppliers as $supplier)
                <option value="{{ $supplier->id }}" {{ (string) $v('default_supplier_id') === (string) $supplier->id ? 'selected' : '' }}>
                    {{ $supplier->name }}
                </option>
            @endforeach
        </select>
        @if($hasErr) @error('default_supplier_id') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
    </div>

    <div class="col-12 col-md-4">
        <label for="{{ $p }}old_name" class="form-label small fw-semibold">Old Workbook Name</label>
        <input type="text"
               id="{{ $p }}old_name"
               name="old_name"
               value="{{ $v('old_name') }}"
               class="form-control form-control-sm {{ $hasErr && $errors->has('old_name') ? 'is-invalid' : '' }}"
               placeholder="Previous sheet/alias">
        @if($hasErr) @error('old_name') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
    </div>

    <div class="col-12 col-md-4">
        <label for="{{ $p }}sku_display" class="form-label small fw-semibold">Item Code</label>
        <input type="text"
               id="{{ $p }}sku_display"
               value="{{ $isEdit ? ($hasErr ? old('_edit_sku') : '') : 'Code is assigned when you save' }}"
               class="form-control form-control-sm font-monospace bg-light"
               readonly>
    </div>

    @if(! $isEdit)
        <div class="col-12 col-md-4">
            <label for="{{ $p }}initial_stock" class="form-label small fw-semibold">Initial Stock <span class="text-danger">*</span></label>
            <input type="number"
                   step="{{ $allowsDecimals ? '0.01' : '1' }}"
                   min="0"
                   id="{{ $p }}initial_stock"
                   name="initial_stock"
                   value="{{ $v('initial_stock', '0') }}"
                   class="form-control form-control-sm item-qty-input {{ $hasErr && $errors->has('initial_stock') ? 'is-invalid' : '' }}"
                   required>
            @if($hasErr) @error('initial_stock') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
        </div>
    @else
        <div class="col-12 col-md-4 d-flex align-items-end">
            <div class="w-100">
                <input type="hidden" name="is_active" value="0">
                <div class="form-check form-switch mb-1">
                    <input class="form-check-input"
                           type="checkbox"
                           role="switch"
                           id="edit_is_active"
                           name="is_active"
                           value="1"
                           {{ $v('is_active', true) ? 'checked' : '' }}>
                    <label class="form-check-label small fw-semibold" for="edit_is_active">Active in Catalog</label>
                </div>
            </div>
        </div>
    @endif

    <div class="col-12 {{ ! $isEdit ? 'col-md-8' : 'col-md-8' }}">
        <label for="{{ $p }}description" class="form-label small fw-semibold">Description</label>
        <input type="text"
               id="{{ $p }}description"
               name="description"
               value="{{ $v('description') }}"
               class="form-control form-control-sm {{ $hasErr && $errors->has('description') ? 'is-invalid' : '' }}"
               placeholder="Optional technical notes or storage location...">
        @if($hasErr) @error('description') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
    </div>
</div>
