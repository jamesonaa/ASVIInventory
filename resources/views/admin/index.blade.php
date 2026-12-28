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

    @php
        // Presentation only: tab list with icons and counts, and per-role colours for the user list.
        $admTabs = [
            'users' => ['label' => 'Users', 'icon' => 'bi-people', 'count' => $users->count()],
            'roles' => ['label' => 'Roles', 'icon' => 'bi-shield-check', 'count' => $roles->count()],
            'projects' => ['label' => 'Projects', 'icon' => 'bi-buildings', 'count' => $projects->count()],
            'sync' => ['label' => 'Google Sheet Sync', 'icon' => 'bi-arrow-repeat', 'count' => null],
            'import' => ['label' => 'Historical Import', 'icon' => 'bi-upload', 'count' => null],
            'system' => ['label' => 'System Info', 'icon' => 'bi-info-circle', 'count' => null],
        ];
        $admRoleTone = [
            \App\Models\Role::SLUG_ADMIN => 'navy',
            \App\Models\Role::SLUG_STAFF => 'slate',
            \App\Models\Role::SLUG_CREW_LEAD => 'gold',
            \App\Models\Role::SLUG_WAREHOUSE => 'teal',
        ];
        $admInitials = fn ($name) => collect(preg_split('/\s+/', trim((string) $name)))
            ->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('') ?: '?';
    @endphp

    <div class="adm-head">
        <div>
            <div class="asvi-page-context">Settings</div>
            <h2 class="h1 mb-0">Admin Settings</h2>
            <p class="adm-head-sub">Manage who can sign in, what each role can do, projects, and data syncing.</p>
        </div>
    </div>

    <nav class="adm-tabs" aria-label="Admin settings sections">
        @foreach($admTabs as $tabKey => $t)
            <a href="{{ route('admin.index', ['tab' => $tabKey]) }}"
               data-adm-tab="{{ $tabKey }}"
               class="adm-tab {{ $tab === $tabKey ? 'is-active' : '' }}"
               @if($tab === $tabKey) aria-current="page" @endif>
                <i class="bi {{ $t['icon'] }}" aria-hidden="true"></i>
                <span>{{ $t['label'] }}</span>
                @if(! is_null($t['count']))
                    <span class="adm-tab-count">{{ $t['count'] }}</span>
                @endif
            </a>
        @endforeach
    </nav>

    <section class="adm-pane" id="adm-pane-users" data-adm-pane="users" @if($tab !== 'users') hidden @endif>
        @php
            $admActive = $users->where('is_active', true)->count();
            $admInactive = $users->count() - $admActive;
        @endphp

        <div class="adm-card">
            <div class="adm-card-head">
                <div class="me-auto">
                    <h3 class="adm-card-title">User accounts</h3>
                    <div class="adm-card-meta">
                        <span>{{ $users->count() }} total</span>
                        <span class="adm-meta-dot" aria-hidden="true"></span>
                        <span><span class="asvi-dot asvi-dot-success me-1"></span>{{ $admActive }} active</span>
                        @if($admInactive)
                            <span class="adm-meta-dot" aria-hidden="true"></span>
                            <span><span class="asvi-dot asvi-dot-muted me-1"></span>{{ $admInactive }} inactive</span>
                        @endif
                    </div>
                </div>

                {{-- Client-side filters: they only hide rows already on the page. --}}
                <div class="adm-tools" data-adm-filters>
                    <label class="adm-search">
                        <i class="bi bi-search" aria-hidden="true"></i>
                        <span class="visually-hidden">Search users</span>
                        <input type="search" class="form-control" placeholder="Search name or email…" data-adm-search autocomplete="off">
                    </label>
                    <label class="visually-hidden" for="admRoleFilter">Filter by role</label>
                    <select id="admRoleFilter" class="form-select adm-select" data-adm-role>
                        <option value="">All roles</option>
                        @foreach($roles as $role)
                            <option value="{{ $role->slug }}">{{ $role->name }}</option>
                        @endforeach
                    </select>
                    <div class="adm-seg" role="group" aria-label="Filter by status">
                        <button type="button" class="is-active" data-adm-status="" aria-pressed="true">All</button>
                        <button type="button" data-adm-status="active" aria-pressed="false">Active</button>
                        <button type="button" data-adm-status="inactive" aria-pressed="false">Inactive</button>
                    </div>
                    <button type="button" class="btn btn-asvi-primary adm-new-btn" data-bs-toggle="modal" data-bs-target="#addUserModal">
                        <i class="bi bi-plus-lg me-1"></i>New user
                    </button>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table adm-table mb-0">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th class="d-none d-md-table-cell">Email</th>
                            <th class="d-none d-sm-table-cell">Role</th>
                            <th class="d-none d-sm-table-cell">Status</th>
                            <th class="text-end d-none d-sm-table-cell">Transactions</th>
                            <th class="text-end"><span class="visually-hidden">Action</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($users as $u)
                            @php $tone = $admRoleTone[$u->role?->slug] ?? 'slate'; @endphp
                            <tr class="{{ ! $u->is_active ? 'is-inactive' : '' }}"
                                data-adm-row
                                data-search="{{ mb_strtolower($u->name . ' ' . $u->email) }}"
                                data-role="{{ $u->role?->slug }}"
                                data-status="{{ $u->is_active ? 'active' : 'inactive' }}">
                                <td>
                                    <div class="adm-user">
                                        <span class="adm-avatar adm-tone-{{ $tone }}" aria-hidden="true">{{ $admInitials($u->name) }}</span>
                                        <div class="min-w-0">
                                            <div class="adm-user-name">
                                                {{ $u->name }}
                                                @if($u->id === auth()->id())
                                                    <span class="adm-you">You</span>
                                                @endif
                                            </div>
                                            <div class="adm-user-email d-md-none">{{ $u->email }}</div>
                                            <div class="adm-user-status d-sm-none">
                                                <span class="adm-role adm-role--sm adm-tone-{{ $tone }}">{{ $u->role->name ?? '—' }}</span>
                                                <span class="adm-status-dot {{ $u->is_active ? 'is-on' : 'is-off' }}" aria-hidden="true"></span>{{ $u->is_active ? 'Active' : 'Inactive' }}
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td class="d-none d-md-table-cell adm-email">{{ $u->email }}</td>
                                <td class="d-none d-sm-table-cell"><span class="adm-role adm-tone-{{ $tone }}">{{ $u->role->name ?? '—' }}</span>@if($u->access !== null)<span class="d-block small text-muted mt-1">Custom access</span>@endif</td>
                                <td class="d-none d-sm-table-cell">
                                    <span class="adm-status {{ $u->is_active ? 'is-on' : 'is-off' }}">
                                        <span class="adm-status-dot" aria-hidden="true"></span>{{ $u->is_active ? 'Active' : 'Inactive' }}
                                    </span>
                                </td>
                                <td class="text-end d-none d-sm-table-cell adm-num">{{ number_format($u->stock_transactions_count) }}</td>
                                <td class="text-end">
                                    <button type="button"
                                            class="btn adm-edit btn-edit-user"
                                            data-bs-toggle="modal"
                                            data-bs-target="#editUserModal"
                                            data-id="{{ $u->id }}"
                                            data-action="{{ route('admin.users.update', $u) }}"
                                            data-name="{{ $u->name }}"
                                            data-email="{{ $u->email }}"
                                            data-role-id="{{ $u->role_id }}"
                                            data-active="{{ $u->is_active ? '1' : '0' }}"
                                            data-access="{{ implode(' ', $u->areas()) }}"
                                            aria-label="Edit {{ $u->name }}">
                                        <i class="bi bi-pencil-square" aria-hidden="true"></i><span>Edit</span>
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                        <tr class="adm-empty" data-adm-empty hidden>
                            <td colspan="6">
                                <i class="bi bi-search d-block mb-1" aria-hidden="true"></i>
                                No users match your search or filters.
                                <button type="button" class="btn btn-link btn-sm p-0 align-baseline" data-adm-clear>Clear filters</button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="adm-card-foot" aria-live="polite" data-adm-count>Showing {{ $users->count() }} of {{ $users->count() }} users</div>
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
                            <option value="{{ $role->id }}" data-slug="{{ $role->slug }}" {{ $openAddUser && (string) old('role_id') === (string) $role->id ? 'selected' : '' }}>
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

                @include('admin._access', ['prefix' => 'add_a', 'role' => 'add_u_role', 'checked' => $openAddUser ? (array) old('access', []) : \App\Support\Access::defaultsFor($roles->first()?->slug)])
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
                            <option value="{{ $role->id }}" data-slug="{{ $role->slug }}" {{ $openEditUser && (string) old('role_id', $reopenUserObj?->role_id) === (string) $role->id ? 'selected' : '' }}>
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

                @include('admin._access', ['prefix' => 'edit_a', 'role' => 'edit_u_role', 'checked' => $openEditUser ? (array) (old('access_form') ? old('access', []) : ($reopenUserObj?->areas() ?? [])) : []])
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
                        const access = (btn.dataset.access || '').split(' ');
                        modal.querySelectorAll('[name="access[]"]').forEach(function (box) { box.checked = access.includes(box.value); });
                        lockForAdmin(modal.querySelector('[data-access-set]'));
                    });
                });

                // Access boxes: a role ticks its usual ones, and a box brings along the one it needs.
                function roleOf(set) {
                    return document.getElementById(set.dataset.accessRole).selectedOptions[0]?.dataset.slug || '';
                }
                function lockForAdmin(set) {
                    const admin = roleOf(set) === 'admin';
                    set.querySelectorAll('[name="access[]"]').forEach(function (box) {
                        box.disabled = admin;
                        if (admin) { box.checked = true; }
                    });
                    set.querySelector('[data-access-note]').textContent = admin
                        ? 'Admin always has everything, including Admin Settings.'
                        : 'Choosing a role ticks its usual boxes. Change any of them for this person.';
                }
                document.querySelectorAll('[data-access-set]').forEach(function (set) {
                    const boxes = Array.from(set.querySelectorAll('[name="access[]"]'));
                    document.getElementById(set.dataset.accessRole).addEventListener('change', function () {
                        const role = roleOf(set);
                        boxes.forEach(function (box) { box.checked = box.dataset.roles.split(' ').includes(role); });
                        lockForAdmin(set);
                    });
                    set.addEventListener('change', function (event) {
                        const box = event.target;
                        boxes.forEach(function (other) {
                            if (box.checked && other.value === box.dataset.needs) { other.checked = true; }
                            if (! box.checked && other.dataset.needs === box.value) { other.checked = false; }
                        });
                    });
                    lockForAdmin(set);
                });

            });
        </script>
        @endpush

    </section>

    <section class="adm-pane" id="adm-pane-roles" data-adm-pane="roles" @if($tab !== 'roles') hidden @endif>
        <div class="adm-section-head">
            <div>
                <h3 class="adm-card-title">Role permissions</h3>
                <p class="adm-section-sub">What each role can do. To change it for one person, edit that account under Users.</p>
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
                @php
                    $roleMatrix[$role->slug] ??= array_map(fn ($area) => \App\Support\Access::AREAS[$area]['label'].'.', \App\Support\Access::defaultsFor($role->slug));
                    $tone = $admRoleTone[$role->slug] ?? 'slate';
                    $members = $users->where('role_id', $role->id);
                @endphp
                <div class="col-12 col-md-6 col-xl-3">
                    <div class="adm-role-card adm-tone-{{ $tone }} h-100">
                        <div class="adm-role-card-head">
                            <span class="adm-role-icon adm-avatar adm-tone-{{ $tone }}" aria-hidden="true"><i class="bi bi-shield-check"></i></span>
                            <div class="min-w-0">
                                <h3 class="adm-role-name">{{ $role->name }}</h3>
                                <div class="adm-role-count">{{ $role->users_count }} {{ $role->users_count === 1 ? 'user' : 'users' }}</div>
                            </div>
                        </div>
                        @if($members->isNotEmpty())
                            <div class="adm-role-members" aria-label="Users with this role">
                                @foreach($members->take(5) as $m)
                                    <span class="adm-avatar adm-avatar--xs adm-tone-{{ $tone }}" title="{{ $m->name }}">{{ $admInitials($m->name) }}</span>
                                @endforeach
                                @if($members->count() > 5)
                                    <span class="adm-avatar adm-avatar--xs adm-avatar--more">+{{ $members->count() - 5 }}</span>
                                @endif
                            </div>
                        @endif
                        @if($role->description)
                            <p class="adm-role-desc">{{ $role->description }}</p>
                        @endif
                        @if(! empty($roleMatrix[$role->slug]))
                            <ul class="adm-perm-list">
                                @foreach($roleMatrix[$role->slug] as $perm)
                                    <li><i class="bi bi-check2" aria-hidden="true"></i><span>{{ $perm }}</span></li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </div>
            @endforeach
        </div>

    </section>

    <section class="adm-pane" id="adm-pane-projects" data-adm-pane="projects" @if($tab !== 'projects') hidden @endif>
        @php
            $projCounts = $projects->countBy('status');
        @endphp
        <div class="adm-card">
            <div class="adm-card-head">
                <div class="me-auto">
                    <h3 class="adm-card-title">Projects</h3>
                    <div class="adm-card-meta">
                        <span>{{ $projects->count() }} total</span>
                        @foreach(\App\Models\Project::STATUSES as $st)
                            <span class="adm-meta-dot" aria-hidden="true"></span>
                            <span><span class="adm-status-dot adm-proj-{{ $st }}"></span> {{ $projCounts[$st] ?? 0 }} {{ $st }}</span>
                        @endforeach
                    </div>
                </div>

                <div class="adm-tools" data-adm-filters data-adm-noun="projects">
                    <label class="adm-search">
                        <i class="bi bi-search" aria-hidden="true"></i>
                        <span class="visually-hidden">Search projects</span>
                        <input type="search" class="form-control" placeholder="Search code, name or location…" data-adm-search autocomplete="off">
                    </label>
                    <div class="adm-seg" role="group" aria-label="Filter by status">
                        <button type="button" class="is-active" data-adm-status="" aria-pressed="true">All</button>
                        @foreach(\App\Models\Project::STATUSES as $st)
                            <button type="button" data-adm-status="{{ $st }}" aria-pressed="false">{{ ucfirst($st) }}</button>
                        @endforeach
                    </div>
                    <button type="button" class="btn btn-asvi-primary adm-new-btn" data-bs-toggle="modal" data-bs-target="#addProjectModal">
                        <i class="bi bi-plus-lg me-1"></i>New project
                    </button>
                </div>
            </div>

            <div class="table-responsive">
                <table class="table adm-table mb-0">
                    <thead>
                        <tr>
                            <th>Project</th>
                            <th class="d-none d-lg-table-cell">Location</th>
                            <th class="d-none d-sm-table-cell">Status</th>
                            <th class="d-none d-md-table-cell">Dates</th>
                            <th class="text-end"><span class="visually-hidden">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($projects as $proj)
                            <tr data-adm-row
                                data-search="{{ mb_strtolower($proj->code . ' ' . $proj->name . ' ' . $proj->location) }}"
                                data-status="{{ $proj->status }}">
                                <td>
                                    <div class="adm-proj-code">{{ $proj->code }}</div>
                                    <div class="adm-user-name text-wrap">{{ $proj->name }}</div>
                                    <div class="adm-user-email d-lg-none">{{ $proj->location ?: 'No location' }}</div>
                                    <div class="adm-user-status d-sm-none">
                                        <span class="adm-status adm-status--sm adm-proj-{{ $proj->status }}"><span class="adm-status-dot"></span>{{ ucfirst($proj->status) }}</span>
                                    </div>
                                </td>
                                <td class="d-none d-lg-table-cell adm-email">{{ $proj->location ?: '—' }}</td>
                                <td class="d-none d-sm-table-cell">
                                    <span class="adm-status adm-proj-{{ $proj->status }}"><span class="adm-status-dot" aria-hidden="true"></span>{{ ucfirst($proj->status) }}</span>
                                </td>
                                <td class="d-none d-md-table-cell text-nowrap adm-dates">
                                    {{ $proj->start_date?->format('M j, Y') ?? '—' }} <i class="bi bi-arrow-right mx-1" aria-hidden="true"></i> {{ $proj->end_date?->format('M j, Y') ?? '—' }}
                                </td>
                                <td class="text-end text-nowrap">
                                    <button type="button"
                                            class="btn adm-edit btn-edit-project"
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
                                            data-description="{{ $proj->description ?? '' }}"
                                            aria-label="Edit {{ $proj->code }}">
                                        <i class="bi bi-pencil-square" aria-hidden="true"></i><span>Edit</span>
                                    </button>
                                    <button type="button"
                                            class="btn adm-delete"
                                            data-bs-toggle="modal"
                                            data-bs-target="#asviDeleteModal"
                                            data-delete-action="{{ route('admin.projects.destroy', $proj) }}"
                                            data-delete-name="[{{ $proj->code }}] {{ $proj->name }}"
                                            data-delete-warning="Projects with material requests, delivery receipts, or transactions cannot be deleted; mark status as Finished instead."
                                            aria-label="Delete {{ $proj->code }}" title="Delete">
                                        <i class="bi bi-trash3" aria-hidden="true"></i>
                                    </button>
                                </td>
                            </tr>
                        @endforeach
                        <tr class="adm-empty" data-adm-empty hidden>
                            <td colspan="5">
                                <i class="bi bi-search d-block mb-1" aria-hidden="true"></i>
                                No projects match your search or filters.
                                <button type="button" class="btn btn-link btn-sm p-0 align-baseline" data-adm-clear>Clear filters</button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="adm-card-foot" aria-live="polite" data-adm-count>Showing {{ $projects->count() }} of {{ $projects->count() }} projects</div>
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

    </section>

    <section class="adm-pane" id="adm-pane-import" data-adm-pane="import" @if($tab !== 'import') hidden @endif>
        <div class="adm-section-head">
            <div>
                <h3 class="adm-card-title">Historical CSV Import</h3>
                <p class="adm-section-sub">Bring in older records in three steps. Nothing is saved until you confirm, and then all rows are saved together.</p>
            </div>
        </div>

        <div class="adm-steps">
            <div class="adm-step">
                <span class="adm-step-num">1</span>
                <div class="adm-step-body">
                    <div class="adm-step-title">Download a template</div>
                    <div class="adm-step-text">Fill it in with the right columns.</div>
                    <div class="d-flex flex-wrap gap-2 mt-2">
                        @foreach(['projects', 'items', 'receipts', 'releases'] as $tpl)
                            <a href="{{ route('admin.import.template', $tpl) }}" class="btn adm-chip-btn">
                                <i class="bi bi-download me-1"></i>{{ ucfirst($tpl) }} CSV
                            </a>
                        @endforeach
                    </div>
                </div>
            </div>
            <div class="adm-step">
                <span class="adm-step-num">2</span>
                <div class="adm-step-body">
                    <div class="adm-step-title">Upload and check</div>
                    <div class="adm-step-text">Every row is checked for errors first.</div>
                    <button type="button" class="btn btn-asvi-primary adm-new-btn mt-2" data-bs-toggle="modal" data-bs-target="#importCsvModal">
                        <i class="bi bi-upload me-1"></i>Upload CSV
                    </button>
                </div>
            </div>
            <div class="adm-step {{ $importPreview ? 'is-ready' : '' }}">
                <span class="adm-step-num">3</span>
                <div class="adm-step-body">
                    <div class="adm-step-title">Review and confirm</div>
                    <div class="adm-step-text">{{ $importPreview ? 'Your preview is ready below.' : 'The preview appears below after uploading.' }}</div>
                </div>
            </div>
        </div>

        <div class="adm-card mb-3">
            <div class="adm-card-head">
                <h3 class="adm-card-title me-auto">Validation preview</h3>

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
                <div class="adm-empty-state">
                    <i class="bi bi-file-earmark-spreadsheet" aria-hidden="true"></i>
                    <div>Upload a CSV file to preview rows and check for errors before committing.</div>
                </div>
            @else
                <div class="table-responsive" style="max-height: 440px; overflow-y: auto;">
                    <table class="table adm-table adm-table--compact mb-0">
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

        <div class="adm-card">
            <div class="adm-card-head">
                <h3 class="adm-card-title me-auto">Recent import log</h3>
            </div>
            @if($importLogs->isEmpty())
                <div class="adm-empty-state">
                    <i class="bi bi-clock-history" aria-hidden="true"></i>
                    <div>No historical imports committed yet.</div>
                </div>
            @else
                <div class="table-responsive">
                    <table class="table adm-table mb-0">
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

    </section>

    <section class="adm-pane" id="adm-pane-sync" data-adm-pane="sync" @if($tab !== 'sync') hidden @endif>
        @php
            $lastRun = $syncRuns->first();
            $lastOk = \App\Models\SheetSyncRun::latestSuccessful();
            $runTone = fn ($status) => match ($status) { 'success' => 'is-on', 'failed' => 'is-bad', default => 'is-off' };
        @endphp

        <div class="adm-section-head">
            <div>
                <h3 class="adm-card-title">Google Sheet Sync</h3>
                <p class="adm-section-sub">The ASVI Inventory Ledger Google Sheet is the master copy. The database updates from it right away when stock is received or dispatched, when you press Sync now, and automatically when someone opens the dashboard, Inventory List or Project Materials and the last sync is more than 2 minutes old. There is no fixed 1 AM / 1 PM schedule any more.</p>
            </div>
        </div>

        <div class="adm-sync-hero">
            <div class="adm-sync-icon {{ $lastRun ? $runTone($lastRun->status) : 'is-off' }}" aria-hidden="true"><i class="bi bi-arrow-repeat"></i></div>
            <div class="adm-sync-facts">
                <div>
                    <div class="adm-fact-label">Last successful sync</div>
                    <div class="adm-fact-value">{{ $lastOk?->finished_at?->format('M j, Y H:i:s') ?? 'Never' }}</div>
                    @if($lastOk?->finished_at)
                        <div class="adm-fact-note">{{ $lastOk->finished_at->diffForHumans() }}</div>
                    @endif
                </div>
                <div>
                    <div class="adm-fact-label">Sheet</div>
                    <div class="adm-fact-value"><a href="https://docs.google.com/spreadsheets/d/{{ config('google_sheets.spreadsheet_id') }}/edit" target="_blank" rel="noopener">ASVI Inventory Ledger <i class="bi bi-box-arrow-up-right small" aria-hidden="true"></i></a></div>
                </div>
                <div>
                    <div class="adm-fact-label">App edits locked</div>
                    <div class="adm-fact-value">{{ config('inventory.sheet_is_master') ? 'Yes: stock and catalog changes are made in the sheet' : 'No (INVENTORY_SHEET_IS_MASTER=false)' }}</div>
                </div>
            </div>
            <form method="POST" action="{{ route('admin.sheet-sync.run') }}" class="adm-sync-action">
                @csrf
                <button type="submit" class="btn btn-asvi-primary adm-new-btn"><i class="bi bi-arrow-repeat me-1"></i>Sync now</button>
            </form>
        </div>

        @if($lastRun && ($lastRun->errors || $lastRun->mismatches))
            <div class="adm-card adm-card--warn mb-3">
                <div class="adm-card-body">
                    @if($lastRun->errors)
                        <h4 class="adm-warn-title"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>Sheet rows skipped in the latest run ({{ count($lastRun->errors) }})</h4>
                        <ul class="small mb-3">
                            @foreach(array_slice($lastRun->errors, 0, 50) as $e)
                                <li><strong>{{ $e['tab'] }} row {{ $e['row'] }}:</strong> {{ $e['message'] }}</li>
                            @endforeach
                        </ul>
                    @endif
                    @if($lastRun->mismatches)
                        <h4 class="adm-warn-title"><i class="bi bi-arrow-left-right me-1" aria-hidden="true"></i>Items whose On Hand differs from the sheet's Stock On Hand tab ({{ count($lastRun->mismatches) }})</h4>
                        <p class="small text-muted mb-1">Usually caused by rows marked SAMPLE (they are skipped) or rows listed above.</p>
                        <ul class="small mb-0">
                            @foreach(array_slice($lastRun->mismatches, 0, 50) as $m)
                                <li><span class="font-monospace">{{ $m['item_code'] }}</span>: sheet {{ $m['sheet_on_hand'] }}, database {{ $m['db_on_hand'] }}</li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>
        @endif

        <div class="adm-card">
            <div class="adm-card-head">
                <div class="me-auto">
                    <h3 class="adm-card-title">Sync history</h3>
                    <div class="adm-card-meta">Last {{ $syncRuns->count() }} runs</div>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table adm-table adm-table--compact mb-0">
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
                                    <span class="adm-status {{ $runTone($run->status) }}"><span class="adm-status-dot" aria-hidden="true"></span>{{ ucfirst($run->status) }}</span>
                                </td>
                                <td class="text-end adm-num">{{ ($run->counts['items_created'] ?? 0) }} / {{ ($run->counts['items_updated'] ?? 0) }}</td>
                                <td class="text-end adm-num">{{ ($run->counts['movements_created'] ?? 0) }} / {{ ($run->counts['movements_updated'] ?? 0) }} / {{ ($run->counts['movements_deleted'] ?? 0) }}</td>
                                <td class="text-end adm-num">{{ count($run->errors ?? []) }}</td>
                                <td class="small adm-msg">{{ $run->message }}</td>
                            </tr>
                        @empty
                            <tr class="adm-empty"><td colspan="7">No sync has run yet. Press Sync now.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

    </section>

    <section class="adm-pane" id="adm-pane-system" data-adm-pane="system" @if($tab !== 'system') hidden @endif>
        <div class="adm-section-head">
            <div>
                <h3 class="adm-card-title">System information</h3>
                <p class="adm-section-sub">Application details, useful when reporting a problem.</p>
            </div>
        </div>

        <div class="adm-sys-grid">
            @foreach([
                ['bi-building', 'Company', 'Apollo Solar Ventures Inc.', false],
                ['bi-box-seam', 'Application', config('app.name'), false],
                ['bi-layers', 'Laravel Version', app()->version(), true],
                ['bi-filetype-php', 'PHP Version', PHP_VERSION, true],
                ['bi-hdd-network', 'Environment', config('app.env'), true],
            ] as [$icon, $label, $value, $mono])
                <div class="adm-sys-item">
                    <span class="adm-sys-icon" aria-hidden="true"><i class="bi {{ $icon }}"></i></span>
                    <div class="min-w-0">
                        <div class="adm-fact-label">{{ $label }}</div>
                        <div class="adm-fact-value {{ $mono ? 'font-monospace' : '' }}">{{ $value }}</div>
                    </div>
                </div>
            @endforeach
        </div>
    </section>
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        // ----- Tabs: switch sections on the page, without reloading -----
        // Every section is already on the page (the controller sends all of their data), so a tab
        // click just shows its section. The URL keeps ?tab=... so links, refresh and redirects still work.
        const tabBar = document.querySelector('.adm-tabs');
        const tabLinks = document.querySelectorAll('[data-adm-tab]');
        const panes = document.querySelectorAll('[data-adm-pane]');
        const barStart = tabBar ? tabBar.getBoundingClientRect().top + window.scrollY : 0;
        const stickyTop = tabBar ? parseFloat(getComputedStyle(tabBar).top) || 0 : 0;

        const showTab = function (key, push) {
            if (!document.querySelector('[data-adm-pane="' + key + '"]')) return;
            panes.forEach(function (p) { p.hidden = p.dataset.admPane !== key; });
            tabLinks.forEach(function (a) {
                const on = a.dataset.admTab === key;
                a.classList.toggle('is-active', on);
                if (on) a.setAttribute('aria-current', 'page'); else a.removeAttribute('aria-current');
            });
            // If the page was scrolled past the tab bar, keep the bar exactly where it is on screen.
            if (window.scrollY > barStart - stickyTop) window.scrollTo(0, barStart - stickyTop);
            const active = document.querySelector('.adm-tab.is-active');
            if (active) active.scrollIntoView({ block: 'nearest', inline: 'center' });
            if (push) {
                const url = new URL(window.location.href);
                url.searchParams.set('tab', key);
                url.searchParams.delete('edit_user');
                url.searchParams.delete('edit_project');
                history.pushState({ admTab: key }, '', url);
            }
        };

        tabLinks.forEach(function (a) {
            a.addEventListener('click', function (event) {
                if (event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
                event.preventDefault();
                if (!a.classList.contains('is-active')) showTab(a.dataset.admTab, true);
            });
        });
        window.addEventListener('popstate', function () {
            showTab(new URL(window.location.href).searchParams.get('tab') || 'users', false);
        });
        const firstActive = document.querySelector('.adm-tab.is-active');
        if (firstActive) firstActive.scrollIntoView({ block: 'nearest', inline: 'center' });

        // ----- List filters (search, role, status) on the Users and Projects tabs -----
        // They only show/hide rows already on the page; nothing is sent to the server.
        document.querySelectorAll('[data-adm-filters]').forEach(function (tools) {
            const card = tools.closest('.adm-card');
            const noun = tools.dataset.admNoun || 'users';
            const search = tools.querySelector('[data-adm-search]');
            const role = tools.querySelector('[data-adm-role]');
            const statusBtns = tools.querySelectorAll('[data-adm-status]');
            const rows = card.querySelectorAll('[data-adm-row]');
            const empty = card.querySelector('[data-adm-empty]');
            const count = card.querySelector('[data-adm-count]');
            let status = '';

            const apply = function () {
                const q = search.value.trim().toLowerCase();
                let shown = 0;
                rows.forEach(function (row) {
                    const ok = (!q || row.dataset.search.includes(q))
                        && (!role || !role.value || row.dataset.role === role.value)
                        && (!status || row.dataset.status === status);
                    row.hidden = !ok;
                    if (ok) shown++;
                });
                empty.hidden = shown > 0;
                count.textContent = 'Showing ' + shown + ' of ' + rows.length + ' ' + noun;
            };
            const setStatus = function (value) {
                status = value;
                statusBtns.forEach(function (b) {
                    const on = b.dataset.admStatus === value;
                    b.classList.toggle('is-active', on);
                    b.setAttribute('aria-pressed', on ? 'true' : 'false');
                });
                apply();
            };

            search.addEventListener('input', apply);
            if (role) role.addEventListener('change', apply);
            statusBtns.forEach(function (b) { b.addEventListener('click', function () { setStatus(b.dataset.admStatus); }); });
            card.querySelector('[data-adm-clear]').addEventListener('click', function () {
                search.value = '';
                if (role) role.value = '';
                setStatus('');
                search.focus();
            });
        });
    });
</script>
@endpush
