@extends('layouts.app')

@section('title', 'Admin Settings')
@section('page-title', 'Admin Settings')
@section('page-subtitle', 'Users, roles, projects, historical imports, and system info')

@section('content')
    @php
        $formCtx = old('_form_context');
        $openAddUser = $errors->any() && $formCtx === 'add_user';
        $openEditUser = ($errors->any() || session('error')) && $formCtx === 'edit_user';
        $reopenEditUserId = old('_edit_id');
        if ($editUser && ! $openEditUser) {
            $openEditUser = true;
            $reopenEditUserId = $editUser->id;
        }
        $reopenUserObj = $reopenEditUserId ? $users->firstWhere('id', (int) $reopenEditUserId) : $editUser;

        $openAddProject = $errors->any() && $formCtx === 'add_project';
        $openEditProject = $errors->any() && $formCtx === 'edit_project';
        $reopenEditProjectId = old('_edit_id');
        if ($editProject && ! $openEditProject) {
            $openEditProject = true;
            $reopenEditProjectId = $editProject->id;
        }
        $reopenProjectObj = $reopenEditProjectId ? $projects->firstWhere('id', (int) $reopenEditProjectId) : $editProject;

        $openImportModal = $errors->any() && $formCtx === 'import_csv';
    @endphp

    <ul class="nav nav-tabs mb-3">
        @foreach([
            'users' => 'Users',
            'roles' => 'Roles',
            'projects' => 'Projects',
            'sync' => 'Google Sheet Sync',
            'import' => 'Historical Import',
            'system' => 'System Info',
        ] as $tabKey => $tabLabel)
            <li class="nav-item">
                <a href="{{ route('admin.index', ['tab' => $tabKey]) }}"
                   class="nav-link {{ $tab === $tabKey ? 'active fw-semibold' : 'text-muted' }}">
                    {{ $tabLabel }}
                </a>
            </li>
        @endforeach
    </ul>

    @if($tab === 'users')
        <div class="asvi-page-header">
            <div>
                <h2>User accounts</h2>
                <p>{{ $users->count() }} total &middot; {{ $users->where('is_active', true)->count() }} active</p>
            </div>
            <div>
                <button type="button" class="btn btn-asvi-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addUserModal">
                    <i class="bi bi-plus-lg me-1"></i>New user
                </button>
            </div>
        </div>

        <div class="asvi-card">
            <div class="table-responsive">
                <table class="table asvi-table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th>Email</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th class="asvi-num">Transactions</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($users as $u)
                            <tr class="{{ ! $u->is_active ? 'opacity-75' : '' }}">
                                <td class="fw-semibold">
                                    {{ $u->name }}
                                    @if($u->id === auth()->id())
                                        <span class="text-muted fw-normal" style="font-size: 11px;">(you)</span>
                                    @endif
                                </td>
                                <td>{{ $u->email }}</td>
                                <td>{{ $u->role->name ?? '—' }}</td>
                                <td>
                                    <span class="asvi-status">
                                        <span class="asvi-dot {{ $u->is_active ? 'asvi-dot-success' : 'asvi-dot-muted' }}"></span>
                                        {{ $u->is_active ? 'Active' : 'Inactive' }}
                                    </span>
                                </td>
                                <td class="asvi-num">{{ $u->stock_transactions_count }}</td>
                                <td class="text-end">
                                    <button type="button"
                                            class="btn btn-sm btn-outline-secondary py-0 px-2 btn-edit-user"
                                            data-bs-toggle="modal"
                                            data-bs-target="#editUserModal"
                                            data-id="{{ $u->id }}"
                                            data-action="{{ route('admin.users.update', $u) }}"
                                            data-name="{{ $u->name }}"
                                            data-email="{{ $u->email }}"
                                            data-role-id="{{ $u->role_id }}"
                                            data-active="{{ $u->is_active ? '1' : '0' }}">
                                        Edit
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <x-form-modal id="addUserModal"
                      title="New user account"
                      hint="Passwords are stored hashed"
                      size="lg"
                      :action="route('admin.users.store')"
                      submit-label="Create user"
                      :auto-open="$openAddUser">
            <input type="hidden" name="_form_context" value="add_user">

            <div class="row g-3">
                <div class="col-12 col-md-4">
                    <label for="add_u_name" class="form-label">Full Name <span class="text-danger">*</span></label>
                    <input type="text" id="add_u_name" name="name" value="{{ $openAddUser ? old('name') : '' }}" class="form-control @if($openAddUser) @error('name') is-invalid @enderror @endif" required>
                    @if($openAddUser) @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
                </div>
                <div class="col-12 col-md-4">
                    <label for="add_u_email" class="form-label">Email <span class="text-danger">*</span></label>
                    <input type="email" id="add_u_email" name="email" value="{{ $openAddUser ? old('email') : '' }}" class="form-control @if($openAddUser) @error('email') is-invalid @enderror @endif" required>
                    @if($openAddUser) @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
                </div>
                <div class="col-12 col-md-4">
                    <label for="add_u_role" class="form-label">Role <span class="text-danger">*</span></label>
                    <select id="add_u_role" name="role_id" class="form-select @if($openAddUser) @error('role_id') is-invalid @enderror @endif" required>
                        @foreach($roles as $role)
                            <option value="{{ $role->id }}" {{ $openAddUser && (string) old('role_id') === (string) $role->id ? 'selected' : '' }}>
                                {{ $role->name }}
                            </option>
                        @endforeach
                    </select>
                    @if($openAddUser) @error('role_id') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
                </div>

                <div class="col-12 col-md-4">
                    <label for="add_u_password" class="form-label">Temporary Password <span class="text-danger">*</span></label>
                    <input type="password" id="add_u_password" name="password" class="form-control @if($openAddUser) @error('password') is-invalid @enderror @endif" required>
                    @if($openAddUser) @error('password') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
                </div>
                <div class="col-12 col-md-4">
                    <label for="add_u_password_conf" class="form-label">Confirm Password <span class="text-danger">*</span></label>
                    <input type="password" id="add_u_password_conf" name="password_confirmation" class="form-control" required>
                </div>
                <div class="col-12 col-md-4 d-flex align-items-end">
                    <div>
                        <input type="hidden" name="is_active" value="0">
                        <div class="form-check form-switch mb-2">
                            <input class="form-check-input" type="checkbox" id="add_u_active" name="is_active" value="1" {{ $openAddUser ? (old('is_active') ? 'checked' : '') : 'checked' }}>
                            <label class="form-check-label" for="add_u_active">Active account</label>
                        </div>
                    </div>
                </div>
            </div>
        </x-form-modal>

        <x-form-modal id="editUserModal"
                      title="Edit user account"
                      hint="Leave password blank to keep current password"
                      size="lg"
                      :action="$reopenUserObj ? route('admin.users.update', $reopenUserObj) : '#'"
                      method="PUT"
                      submit-label="Save changes"
                      :auto-open="$openEditUser">
            <input type="hidden" name="_form_context" value="edit_user">
            <input type="hidden" name="_edit_id" id="edit_u_id" value="{{ $reopenUserObj?->id ?? '' }}">

            <div class="row g-3">
                <div class="col-12 col-md-4">
                    <label for="edit_u_name" class="form-label">Full Name <span class="text-danger">*</span></label>
                    <input type="text" id="edit_u_name" name="name" value="{{ $openEditUser ? old('name', $reopenUserObj?->name) : '' }}" class="form-control @if($openEditUser) @error('name') is-invalid @enderror @endif" required>
                    @if($openEditUser) @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
                </div>
                <div class="col-12 col-md-4">
                    <label for="edit_u_email" class="form-label">Email <span class="text-danger">*</span></label>
                    <input type="email" id="edit_u_email" name="email" value="{{ $openEditUser ? old('email', $reopenUserObj?->email) : '' }}" class="form-control @if($openEditUser) @error('email') is-invalid @enderror @endif" required>
                    @if($openEditUser) @error('email') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
                </div>
                <div class="col-12 col-md-4">
                    <label for="edit_u_role" class="form-label">Role <span class="text-danger">*</span></label>
                    <select id="edit_u_role" name="role_id" class="form-select @if($openEditUser) @error('role_id') is-invalid @enderror @endif" required>
                        @foreach($roles as $role)
                            <option value="{{ $role->id }}" {{ $openEditUser && (string) old('role_id', $reopenUserObj?->role_id) === (string) $role->id ? 'selected' : '' }}>
                                {{ $role->name }}
                            </option>
                        @endforeach
                    </select>
                    @if($openEditUser) @error('role_id') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
                </div>

                <div class="col-12 col-md-4">
                    <label for="edit_u_password" class="form-label">Reset Password (optional)</label>
                    <input type="password" id="edit_u_password" name="password" class="form-control @if($openEditUser) @error('password') is-invalid @enderror @endif">
                    @if($openEditUser) @error('password') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
                </div>
                <div class="col-12 col-md-4">
                    <label for="edit_u_password_conf" class="form-label">Confirm New Password</label>
                    <input type="password" id="edit_u_password_conf" name="password_confirmation" class="form-control">
                </div>
                <div class="col-12 col-md-4 d-flex align-items-end">
                    <div>
                        <input type="hidden" name="is_active" value="0">
                        <div class="form-check form-switch mb-2">
                            <input class="form-check-input" type="checkbox" id="edit_u_active" name="is_active" value="1" {{ $openEditUser ? (old('is_active', $reopenUserObj?->is_active ?? true) ? 'checked' : '') : 'checked' }}>
                            <label class="form-check-label" for="edit_u_active">Active account</label>
                        </div>
                    </div>
                </div>
            </div>
        </x-form-modal>

        @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                document.querySelectorAll('.btn-edit-user').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        const modal = document.getElementById('editUserModal');
                        modal.querySelector('form').action = btn.dataset.action;
                        document.getElementById('edit_u_id').value = btn.dataset.id || '';
                        document.getElementById('edit_u_name').value = btn.dataset.name || '';
                        document.getElementById('edit_u_email').value = btn.dataset.email || '';
                        document.getElementById('edit_u_role').value = btn.dataset.roleId || '';
                        document.getElementById('edit_u_password').value = '';
                        document.getElementById('edit_u_password_conf').value = '';
                        document.getElementById('edit_u_active').checked = btn.dataset.active === '1';
                    });
                });
            });
        </script>
        @endpush

    @elseif($tab === 'roles')
        <div class="asvi-page-header">
            <div>
                <h2>Role permissions</h2>
                <p>Read-only access matrix enforced across routes, policies, and controllers</p>
            </div>
        </div>

        <div class="row g-3">
            @php
                $roleMatrix = [
                    'admin' => [
                        'Full access to all 8 modules, Dashboard, and Admin Settings.',
                        'Auto-approves own Material Requests; approves or rejects Crew Lead requests, Stock Corrections, and Physical Count variances.',
                        'Can void Delivery Receipts, reverse Stock Transactions, enter historical dates, and run CSV Historical Imports.',
                    ],
                    'staff' => [
                        'Full CRUD on Inventory List, Categories, Subcategories, and Suppliers.',
                        'Can Receive Stock, Issue / Release approved or manual DRs, record Site Returns, submit Stock Corrections, and submit Blind Physical Counts.',
                        'Read-only access to Material Requests and Transaction History (with CSV export). Cannot approve, reverse, void, or open Admin Settings.',
                    ],
                    'crew_lead' => [
                        'Read-only access to Inventory List.',
                        'Can create Material Requests and cancel own pending requests; scoped to own requests and requests assigned to them.',
                        'Cannot access store receiving, issuing, returns, physical counts, transaction history, or Admin Settings.',
                    ],
                ];
            @endphp

            @foreach($roles as $role)
                <div class="col-12 col-lg-4">
                    <div class="asvi-card p-3 h-100">
                        <div class="d-flex justify-content-between align-items-baseline mb-2 pb-2 border-bottom">
                            <h3 class="h6 fw-bold mb-0">{{ $role->name }}</h3>
                            <span class="text-muted" style="font-size: 12px;">{{ $role->users_count }} user(s)</span>
                        </div>
                        <p class="small text-muted mb-2">{{ $role->description }}</p>
                        <ul class="small ps-3 mb-0">
                            @foreach($roleMatrix[$role->slug] ?? [] as $perm)
                                <li class="mb-1">{{ $perm }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            @endforeach
        </div>

    @elseif($tab === 'projects')
        <div class="asvi-page-header">
            <div>
                <h2>Projects</h2>
                <p>{{ $projects->count() }} project(s)</p>
            </div>
            <div>
                <button type="button" class="btn btn-asvi-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addProjectModal">
                    <i class="bi bi-plus-lg me-1"></i>New project
                </button>
            </div>
        </div>

        <div class="asvi-card">
            <div class="table-responsive">
                <table class="table asvi-table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Code</th>
                            <th>Project</th>
                            <th>Location</th>
                            <th>Status</th>
                            <th>Dates</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($projects as $proj)
                            @php
                                $dotClass = match ($proj->status) {
                                    \App\Models\Project::STATUS_ONGOING => 'asvi-dot-info',
                                    \App\Models\Project::STATUS_FINISHED => 'asvi-dot-success',
                                    default => 'asvi-dot-warning',
                                };
                            @endphp
                            <tr>
                                <td class="asvi-code fw-semibold">{{ $proj->code }}</td>
                                <td class="fw-semibold">{{ $proj->name }}</td>
                                <td class="text-muted">{{ $proj->location ?: '—' }}</td>
                                <td>
                                    <span class="asvi-status">
                                        <span class="asvi-dot {{ $dotClass }}"></span>
                                        {{ ucfirst($proj->status) }}
                                    </span>
                                </td>
                                <td class="text-nowrap text-muted">
                                    {{ $proj->start_date?->format('M j, Y') ?? '—' }} &rarr; {{ $proj->end_date?->format('M j, Y') ?? '—' }}
                                </td>
                                <td class="text-end text-nowrap">
                                    <button type="button"
                                            class="btn btn-sm btn-outline-secondary py-0 px-2 btn-edit-project"
                                            data-bs-toggle="modal"
                                            data-bs-target="#editProjectModal"
                                            data-id="{{ $proj->id }}"
                                            data-action="{{ route('admin.projects.update', $proj) }}"
                                            data-code="{{ $proj->code }}"
                                            data-name="{{ $proj->name }}"
                                            data-location="{{ $proj->location ?? '' }}"
                                            data-status="{{ $proj->status }}"
                                            data-start="{{ $proj->start_date?->toDateString() ?? '' }}"
                                            data-end="{{ $proj->end_date?->toDateString() ?? '' }}"
                                            data-description="{{ $proj->description ?? '' }}">
                                        Edit
                                    </button>
                                    <button type="button"
                                            class="btn btn-sm btn-outline-danger py-0 px-2"
                                            data-bs-toggle="modal"
                                            data-bs-target="#asviDeleteModal"
                                            data-delete-action="{{ route('admin.projects.destroy', $proj) }}"
                                            data-delete-name="[{{ $proj->code }}] {{ $proj->name }}"
                                            data-delete-warning="Projects with material requests, delivery receipts, or transactions cannot be deleted; mark status as Finished instead.">
                                        Delete
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <x-form-modal id="addProjectModal"
                      title="New project"
                      size="lg"
                      :action="route('admin.projects.store')"
                      submit-label="Create project"
                      :auto-open="$openAddProject">
            <input type="hidden" name="_form_context" value="add_project">

            <div class="row g-3">
                <div class="col-12 col-md-4">
                    <label for="add_p_code" class="form-label">Code <span class="text-danger">*</span></label>
                    <input type="text" id="add_p_code" name="code" value="{{ $openAddProject ? old('code') : '' }}" class="form-control font-monospace text-uppercase @if($openAddProject) @error('code') is-invalid @enderror @endif" placeholder="PRJ-2026-006" required>
                    @if($openAddProject) @error('code') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
                </div>
                <div class="col-12 col-md-4">
                    <label for="add_p_name" class="form-label">Project Name <span class="text-danger">*</span></label>
                    <input type="text" id="add_p_name" name="name" value="{{ $openAddProject ? old('name') : '' }}" class="form-control @if($openAddProject) @error('name') is-invalid @enderror @endif" required>
                    @if($openAddProject) @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
                </div>
                <div class="col-12 col-md-4">
                    <label for="add_p_status" class="form-label">Status <span class="text-danger">*</span></label>
                    <select id="add_p_status" name="status" class="form-select @if($openAddProject) @error('status') is-invalid @enderror @endif" required>
                        @foreach(\App\Models\Project::STATUSES as $st)
                            <option value="{{ $st }}" {{ ($openAddProject ? old('status', 'pending') : 'pending') === $st ? 'selected' : '' }}>
                                {{ ucfirst($st) }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-12 col-md-4">
                    <label for="add_p_location" class="form-label">Location</label>
                    <input type="text" id="add_p_location" name="location" value="{{ $openAddProject ? old('location') : '' }}" class="form-control">
                </div>
                <div class="col-12 col-md-4">
                    <label for="add_p_start" class="form-label">Start Date</label>
                    <input type="date" id="add_p_start" name="start_date" value="{{ $openAddProject ? old('start_date') : '' }}" class="form-control">
                </div>
                <div class="col-12 col-md-4">
                    <label for="add_p_end" class="form-label">End Date</label>
                    <input type="date" id="add_p_end" name="end_date" value="{{ $openAddProject ? old('end_date') : '' }}" class="form-control @if($openAddProject) @error('end_date') is-invalid @enderror @endif">
                    @if($openAddProject) @error('end_date') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
                </div>

                <div class="col-12">
                    <label for="add_p_desc" class="form-label">Description</label>
                    <textarea id="add_p_desc" name="description" rows="2" class="form-control">{{ $openAddProject ? old('description') : '' }}</textarea>
                </div>
            </div>
        </x-form-modal>

        <x-form-modal id="editProjectModal"
                      title="Edit project"
                      size="lg"
                      :action="$reopenProjectObj ? route('admin.projects.update', $reopenProjectObj) : '#'"
                      method="PUT"
                      submit-label="Save changes"
                      :auto-open="$openEditProject">
            <input type="hidden" name="_form_context" value="edit_project">
            <input type="hidden" name="_edit_id" id="edit_p_id" value="{{ $reopenProjectObj?->id ?? '' }}">

            <div class="row g-3">
                <div class="col-12 col-md-4">
                    <label for="edit_p_code" class="form-label">Code <span class="text-danger">*</span></label>
                    <input type="text" id="edit_p_code" name="code" value="{{ $openEditProject ? old('code', $reopenProjectObj?->code) : '' }}" class="form-control font-monospace text-uppercase @if($openEditProject) @error('code') is-invalid @enderror @endif" required>
                    @if($openEditProject) @error('code') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
                </div>
                <div class="col-12 col-md-4">
                    <label for="edit_p_name" class="form-label">Project Name <span class="text-danger">*</span></label>
                    <input type="text" id="edit_p_name" name="name" value="{{ $openEditProject ? old('name', $reopenProjectObj?->name) : '' }}" class="form-control @if($openEditProject) @error('name') is-invalid @enderror @endif" required>
                    @if($openEditProject) @error('name') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
                </div>
                <div class="col-12 col-md-4">
                    <label for="edit_p_status" class="form-label">Status <span class="text-danger">*</span></label>
                    <select id="edit_p_status" name="status" class="form-select @if($openEditProject) @error('status') is-invalid @enderror @endif" required>
                        @foreach(\App\Models\Project::STATUSES as $st)
                            <option value="{{ $st }}" {{ $openEditProject && old('status', $reopenProjectObj?->status) === $st ? 'selected' : '' }}>
                                {{ ucfirst($st) }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="col-12 col-md-4">
                    <label for="edit_p_location" class="form-label">Location</label>
                    <input type="text" id="edit_p_location" name="location" value="{{ $openEditProject ? old('location', $reopenProjectObj?->location) : '' }}" class="form-control">
                </div>
                <div class="col-12 col-md-4">
                    <label for="edit_p_start" class="form-label">Start Date</label>
                    <input type="date" id="edit_p_start" name="start_date" value="{{ $openEditProject ? old('start_date', $reopenProjectObj?->start_date?->toDateString()) : '' }}" class="form-control">
                </div>
                <div class="col-12 col-md-4">
                    <label for="edit_p_end" class="form-label">End Date</label>
                    <input type="date" id="edit_p_end" name="end_date" value="{{ $openEditProject ? old('end_date', $reopenProjectObj?->end_date?->toDateString()) : '' }}" class="form-control @if($openEditProject) @error('end_date') is-invalid @enderror @endif">
                    @if($openEditProject) @error('end_date') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
                </div>

                <div class="col-12">
                    <label for="edit_p_desc" class="form-label">Description</label>
                    <textarea id="edit_p_desc" name="description" rows="2" class="form-control">{{ $openEditProject ? old('description', $reopenProjectObj?->description) : '' }}</textarea>
                </div>
            </div>
        </x-form-modal>

        @include('layouts.partials.delete-modal')

        @push('scripts')
        <script>
            document.addEventListener('DOMContentLoaded', function () {
                document.querySelectorAll('.btn-edit-project').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        const modal = document.getElementById('editProjectModal');
                        modal.querySelector('form').action = btn.dataset.action;
                        document.getElementById('edit_p_id').value = btn.dataset.id || '';
                        document.getElementById('edit_p_code').value = btn.dataset.code || '';
                        document.getElementById('edit_p_name').value = btn.dataset.name || '';
                        document.getElementById('edit_p_location').value = btn.dataset.location || '';
                        document.getElementById('edit_p_status').value = btn.dataset.status || 'pending';
                        document.getElementById('edit_p_start').value = btn.dataset.start || '';
                        document.getElementById('edit_p_end').value = btn.dataset.end || '';
                        document.getElementById('edit_p_desc').value = btn.dataset.description || '';
                    });
                });
            });
        </script>
        @endpush

    @elseif($tab === 'import')
        <div class="asvi-page-header">
            <div>
                <h2>Historical CSV Import</h2>
                <p>Validate and preview rows before committing atomically</p>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-2">
                @foreach(['projects', 'items', 'receipts', 'releases'] as $tpl)
                    <a href="{{ route('admin.import.template', $tpl) }}" class="btn btn-sm btn-outline-secondary">
                        <i class="bi bi-download me-1"></i>{{ ucfirst($tpl) }} CSV
                    </a>
                @endforeach
                <button type="button" class="btn btn-asvi-primary btn-sm" data-bs-toggle="modal" data-bs-target="#importCsvModal">
                    <i class="bi bi-upload me-1"></i>Upload CSV
                </button>
            </div>
        </div>

        <div class="asvi-card p-3 mb-3">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <h3 class="h6 fw-bold mb-0">Validation Preview</h3>

                @if($importPreview)
                    <div class="d-flex flex-wrap align-items-center gap-3">
                        <div class="small">
                            <strong>{{ ucfirst($importPreview['import_type']) }}</strong> &middot;
                            <span class="text-success fw-semibold">{{ $importPreview['valid_count'] }} valid</span>,
                            <span class="{{ $importPreview['error_count'] > 0 ? 'text-danger fw-semibold' : 'text-muted' }}">{{ $importPreview['error_count'] }} error(s)</span>
                        </div>

                        @if($importPreview['error_count'] === 0 && $importPreview['valid_count'] > 0)
                            <form method="POST" action="{{ route('admin.import.commit') }}">
                                @csrf
                                <button type="submit" class="btn btn-success btn-sm">
                                    <i class="bi bi-check2-all me-1"></i>Confirm &amp; Commit All Rows
                                </button>
                            </form>
                        @endif
                    </div>
                @endif
            </div>

            @if(! $importPreview)
                <div class="text-center py-4 text-muted small border rounded">
                    Upload a CSV file to preview rows and check for errors before committing.
                </div>
            @else
                <div class="table-responsive" style="max-height: 440px; overflow-y: auto;">
                    <table class="table asvi-table table-bordered mb-0">
                        <thead>
                            <tr>
                                <th>Line</th>
                                @foreach($importPreview['headers'] as $h)
                                    <th>{{ $h }}</th>
                                @endforeach
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($importPreview['rows'] as $row)
                                <tr class="{{ count($row['errors']) > 0 ? 'table-danger' : '' }}">
                                    <td class="asvi-num">{{ $row['line'] }}</td>
                                    @foreach($importPreview['headers'] as $h)
                                        <td>{{ $row['data'][$h] ?? '' }}</td>
                                    @endforeach
                                    <td>
                                        @if(count($row['errors']) === 0)
                                            <span class="asvi-status">
                                                <span class="asvi-dot asvi-dot-success"></span>Valid
                                            </span>
                                        @else
                                            <span class="text-danger fw-semibold">{{ implode(' ', $row['errors']) }}</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <div class="asvi-card">
            <div class="px-3 py-2 border-bottom">
                <h3 class="h6 fw-bold mb-0">Recent Import Log</h3>
            </div>
            @if($importLogs->isEmpty())
                <div class="p-3 small text-muted">No historical imports committed yet.</div>
            @else
                <div class="table-responsive">
                    <table class="table asvi-table mb-0">
                        <thead>
                            <tr>
                                <th>Type</th>
                                <th>Filename</th>
                                <th class="asvi-num">Rows</th>
                                <th>Imported by</th>
                                <th>Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($importLogs as $log)
                                <tr>
                                    <td class="text-uppercase fw-semibold">{{ $log->import_type }}</td>
                                    <td>{{ $log->filename }}</td>
                                    <td class="asvi-num">{{ $log->rows_imported }}</td>
                                    <td>{{ $log->user->name ?? 'Admin' }}</td>
                                    <td class="text-muted text-nowrap">{{ $log->created_at?->format('M j, Y H:i') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <x-form-modal id="importCsvModal"
                      title="Upload historical CSV"
                      hint="Max 2 MB, up to 500 rows"
                      size="lg"
                      :action="route('admin.import.preview')"
                      enctype="multipart/form-data"
                      submit-label="Validate & preview"
                      :auto-open="$openImportModal">
            <input type="hidden" name="_form_context" value="import_csv">

            <div class="row g-3">
                <div class="col-12 col-md-5">
                    <label for="import_type" class="form-label">Import Type <span class="text-danger">*</span></label>
                    <select id="import_type" name="import_type" class="form-select @if($openImportModal) @error('import_type') is-invalid @enderror @endif" required>
                        <option value="projects" {{ old('import_type') === 'projects' ? 'selected' : '' }}>Projects</option>
                        <option value="items" {{ old('import_type') === 'items' ? 'selected' : '' }}>Items (with Opening Balance)</option>
                        <option value="receipts" {{ old('import_type') === 'receipts' ? 'selected' : '' }}>Supplier Receipts</option>
                        <option value="releases" {{ old('import_type') === 'releases' ? 'selected' : '' }}>Historical Releases (DRs)</option>
                    </select>
                    @if($openImportModal) @error('import_type') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
                </div>
                <div class="col-12 col-md-7">
                    <label for="csv_file" class="form-label">CSV File <span class="text-danger">*</span></label>
                    <input type="file" id="csv_file" name="csv_file" accept=".csv,text/csv" class="form-control @if($openImportModal) @error('csv_file') is-invalid @enderror @endif" required>
                    @if($openImportModal) @error('csv_file') <div class="invalid-feedback">{{ $message }}</div> @enderror @endif
                </div>
            </div>
        </x-form-modal>

    @elseif($tab === 'sync')
        @php $lastRun = $syncRuns->first(); @endphp
        <div class="asvi-page-header">
            <div>
                <h2>Google Sheet Sync</h2>
                <p>The ASVI Inventory Ledger Google Sheet is the master copy. The database updates from it right away when stock is received or dispatched, when you press Sync now, and automatically when someone opens the dashboard, Inventory List or Project Materials and the last sync is more than 2 minutes old. There is no fixed 1 AM / 1 PM schedule any more.</p>
            </div>
            <form method="POST" action="{{ route('admin.sheet-sync.run') }}">
                @csrf
                <button type="submit" class="btn btn-primary"><i class="bi bi-arrow-repeat me-1"></i>Sync now</button>
            </form>
        </div>

        <div class="asvi-card p-3 mb-3" style="max-width: 760px;">
            <dl class="row small mb-0">
                <dt class="col-sm-4 text-muted">Sheet</dt>
                <dd class="col-sm-8"><a href="https://docs.google.com/spreadsheets/d/{{ config('google_sheets.spreadsheet_id') }}/edit" target="_blank" rel="noopener">ASVI Inventory Ledger</a></dd>
                <dt class="col-sm-4 text-muted">App edits locked</dt>
                <dd class="col-sm-8">{{ config('inventory.sheet_is_master') ? 'Yes: stock and catalog changes are made in the sheet' : 'No (INVENTORY_SHEET_IS_MASTER=false)' }}</dd>
                <dt class="col-sm-4 text-muted">Last successful sync</dt>
                <dd class="col-sm-8 mb-0">{{ optional(\App\Models\SheetSyncRun::latestSuccessful())->finished_at?->format('M j, Y H:i:s') ?? 'Never' }}</dd>
            </dl>
        </div>

        @if($lastRun && ($lastRun->errors || $lastRun->mismatches))
            <div class="asvi-card p-3 mb-3">
                @if($lastRun->errors)
                    <h6 class="fw-semibold">Sheet rows skipped in the latest run ({{ count($lastRun->errors) }})</h6>
                    <ul class="small mb-3">
                        @foreach(array_slice($lastRun->errors, 0, 50) as $e)
                            <li><strong>{{ $e['tab'] }} row {{ $e['row'] }}:</strong> {{ $e['message'] }}</li>
                        @endforeach
                    </ul>
                @endif
                @if($lastRun->mismatches)
                    <h6 class="fw-semibold">Items whose On Hand differs from the sheet's Stock On Hand tab ({{ count($lastRun->mismatches) }})</h6>
                    <p class="small text-muted mb-1">Usually caused by rows marked SAMPLE (they are skipped) or rows listed above.</p>
                    <ul class="small mb-0">
                        @foreach(array_slice($lastRun->mismatches, 0, 50) as $m)
                            <li><span class="font-monospace">{{ $m['item_code'] }}</span>: sheet {{ $m['sheet_on_hand'] }}, database {{ $m['db_on_hand'] }}</li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @endif

        <div class="asvi-card">
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead>
                        <tr>
                            <th>Started</th>
                            <th>Trigger</th>
                            <th>Status</th>
                            <th class="text-end">Items new / changed</th>
                            <th class="text-end">Rows new / changed / removed</th>
                            <th class="text-end">Skipped rows</th>
                            <th>Message</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($syncRuns as $run)
                            <tr>
                                <td class="text-nowrap">{{ $run->started_at?->format('M j, Y H:i:s') }}</td>
                                <td class="text-capitalize">{{ $run->trigger }}</td>
                                <td>
                                    <span class="badge {{ $run->status === 'success' ? 'bg-success' : ($run->status === 'failed' ? 'bg-danger' : 'bg-secondary') }}">{{ ucfirst($run->status) }}</span>
                                </td>
                                <td class="asvi-num">{{ ($run->counts['items_created'] ?? 0) }} / {{ ($run->counts['items_updated'] ?? 0) }}</td>
                                <td class="asvi-num">{{ ($run->counts['movements_created'] ?? 0) }} / {{ ($run->counts['movements_updated'] ?? 0) }} / {{ ($run->counts['movements_deleted'] ?? 0) }}</td>
                                <td class="asvi-num">{{ count($run->errors ?? []) }}</td>
                                <td class="small">{{ $run->message }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center text-muted py-4">No sync has run yet. Press Sync now.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

    @else
        <div class="asvi-page-header">
            <div>
                <h2>System information</h2>
                <p>Application metadata</p>
            </div>
        </div>

        <div class="asvi-card p-3" style="max-width: 560px;">
            <dl class="row small mb-0">
                <dt class="col-sm-4 text-muted">Company</dt>
                <dd class="col-sm-8 fw-semibold">Apollo Solar Ventures Inc.</dd>

                <dt class="col-sm-4 text-muted">Application</dt>
                <dd class="col-sm-8 fw-semibold">{{ config('app.name') }}</dd>

                <dt class="col-sm-4 text-muted">Laravel Version</dt>
                <dd class="col-sm-8 font-monospace">{{ app()->version() }}</dd>

                <dt class="col-sm-4 text-muted">PHP Version</dt>
                <dd class="col-sm-8 font-monospace">{{ PHP_VERSION }}</dd>

                <dt class="col-sm-4 text-muted">Environment</dt>
                <dd class="col-sm-8 font-monospace mb-0">{{ config('app.env') }}</dd>
            </dl>
        </div>
    @endif
@endsection
