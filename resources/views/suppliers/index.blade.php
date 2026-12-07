@extends('layouts.app')

@section('title', 'Suppliers')
@section('page-title', 'Suppliers')
@section('page-subtitle', 'Manage solar hardware vendors and delivery contacts')

@section('content')
    @include('layouts.partials.catalog-tabs')

    <div class="asvi-card p-3 p-md-4">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-3">
            <div>
                <h2 class="h5 fw-bold mb-0">Suppliers</h2>
                <div class="small text-muted">{{ $suppliers->total() }} {{ \Illuminate\Support\Str::plural('supplier', $suppliers->total()) }}</div>
            </div>

            <button type="button" class="btn btn-asvi-primary" data-bs-toggle="modal" data-bs-target="#addSupplierModal">
                <i class="bi bi-plus-lg me-1"></i>Add Supplier
            </button>
        </div>

        <form method="GET" action="{{ route('suppliers.index') }}" class="row g-2 align-items-end mb-3">
            <div class="col-12 col-md-6">
                <label for="q" class="form-label mb-1">Search Suppliers</label>
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-white"><i class="bi bi-search"></i></span>
                    <input type="text" id="q" name="q" value="{{ $search }}" class="form-control" placeholder="Search by supplier name, contact, or email...">
                </div>
            </div>
            <div class="col-12 col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-outline-secondary btn-sm flex-grow-1">Search</button>
                @if($search !== '')
                    <a href="{{ route('suppliers.index') }}" class="btn btn-outline-secondary btn-sm" title="Clear search">
                        <i class="bi bi-x-lg"></i>
                    </a>
                @endif
            </div>
        </form>

        @if($suppliers->isEmpty())
            <div class="text-center py-4 border rounded small text-muted">
                No suppliers found.
            </div>
        @else
            <div class="table-responsive">
                <table class="table asvi-table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Supplier</th>
                            <th>Contact Person</th>
                            <th>Phone / Email</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($suppliers as $supplier)
                            @php
                                $supPayload = [
                                    'id' => $supplier->id,
                                    'action' => route('suppliers.update', $supplier),
                                    'name' => $supplier->name,
                                    'contact_person' => $supplier->contact_person,
                                    'phone' => $supplier->phone,
                                    'email' => $supplier->email,
                                    'address' => $supplier->address,
                                    'notes' => $supplier->notes,
                                    'is_active' => (bool) $supplier->is_active,
                                ];
                            @endphp
                            <tr class="{{ ! $supplier->is_active ? 'opacity-75' : '' }}">
                                <td>
                                    <div class="fw-semibold">{{ $supplier->name }}</div>
                                    @if($supplier->address)
                                        <div class="text-muted" style="font-size: var(--asvi-font-label);">{{ $supplier->address }}</div>
                                    @endif
                                </td>
                                <td>{{ $supplier->contact_person ?: '—' }}</td>
                                <td>
                                    <div>{{ $supplier->phone ?: '—' }}</div>
                                    <div class="text-muted" style="font-size: var(--asvi-font-label);">{{ $supplier->email ?: '' }}</div>
                                </td>
                                <td>
                                    <span class="asvi-status">
                                        <span class="asvi-dot {{ $supplier->is_active ? 'asvi-dot-success' : 'asvi-dot-muted' }}"></span>
                                        {{ $supplier->is_active ? 'Active' : 'Inactive' }}
                                    </span>
                                </td>
                                <td class="text-end text-nowrap">
                                    <button type="button"
                                            class="btn btn-sm btn-outline-primary edit-sup-btn"
                                            title="Edit supplier"
                                            data-bs-toggle="modal"
                                            data-bs-target="#editSupplierModal"
                                            data-supplier='@json($supPayload)'>
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                    <button type="button"
                                            class="btn btn-sm btn-outline-danger"
                                            title="Delete supplier"
                                            data-bs-toggle="modal"
                                            data-bs-target="#asviDeleteModal"
                                            data-delete-action="{{ route('suppliers.destroy', $supplier) }}"
                                            data-delete-name="{{ $supplier->name }}"
                                            data-delete-warning="Suppliers linked to stock transactions cannot be deleted; mark them inactive instead.">
                                        <i class="bi bi-trash"></i>
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if($suppliers->hasPages())
                <div class="mt-3">{{ $suppliers->links() }}</div>
            @endif
        @endif
    </div>

    @include('layouts.partials.delete-modal')

    @php
        $openAddSup = old('_form_context') === 'create_supplier';
        $openEditSup = old('_form_context') === 'edit_supplier';
        $editSupAction = $openEditSup && old('_edit_id') ? route('suppliers.update', old('_edit_id')) : '#';
    @endphp

    <x-form-modal id="addSupplierModal"
                  title="Add Supplier"
                  :action="route('suppliers.store')"
                  method="POST"
                  size="lg"
                  submitLabel="Save Supplier"
                  :autoOpen="$openAddSup">
        @include('suppliers.partials.form-fields', ['mode' => 'create'])
    </x-form-modal>

    <x-form-modal id="editSupplierModal"
                  title="Edit Supplier"
                  :action="$editSupAction"
                  method="PUT"
                  size="lg"
                  submitLabel="Update Supplier"
                  :autoOpen="$openEditSup">
        @include('suppliers.partials.form-fields', ['mode' => 'edit'])
    </x-form-modal>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const editModal = document.getElementById('editSupplierModal');
    if (editModal) {
        const form = editModal.querySelector('form');
        document.querySelectorAll('.edit-sup-btn').forEach((btn) => {
            btn.addEventListener('click', () => {
                const d = JSON.parse(btn.dataset.supplier || '{}');
                form.setAttribute('action', d.action || '#');
                document.getElementById('edit_sup_id').value = d.id || '';
                document.getElementById('edit_sup_name').value = d.name || '';
                document.getElementById('edit_sup_contact').value = d.contact_person || '';
                document.getElementById('edit_sup_phone').value = d.phone || '';
                document.getElementById('edit_sup_email').value = d.email || '';
                document.getElementById('edit_sup_address').value = d.address || '';
                document.getElementById('edit_sup_notes').value = d.notes || '';
                document.getElementById('edit_sup_active').checked = Boolean(d.is_active);
            });
        });
    }
});
</script>
@endpush
