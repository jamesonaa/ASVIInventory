<?php

namespace App\Http\Controllers;

use App\Models\SheetSyncRun;
use App\Services\Ledger\LedgerSource;
use App\Services\Ledger\LedgerSyncService;
use App\Http\Requests\Admin\PreviewImportRequest;
use App\Http\Requests\Admin\StoreProjectRequest;
use App\Http\Requests\Admin\StoreUserRequest;
use App\Http\Requests\Admin\UpdateProjectRequest;
use App\Http\Requests\Admin\UpdateUserRequest;
use App\Models\ImportLog;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use App\Services\HistoricalImportService;
use App\Support\Access;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AdminSettingsController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('access-admin');

        $tab = $request->string('tab')->toString();
        if (! in_array($tab, ['users', 'roles', 'projects', 'sync', 'import', 'system'], true)) {
            $tab = 'users';
        }

        $users = User::query()
            ->with('role')
            ->withCount('stockTransactions')
            ->orderBy('name')
            ->get();

        $roles = Role::query()->withCount('users')->orderBy('id')->get();

        $projects = Project::query()
            ->withCount(['materialRequests', 'deliveryReceipts', 'stockTransactions', 'supplierReceipts'])
            ->latest('id')
            ->get();

        $editUser = $request->integer('edit_user') > 0
            ? User::query()->find($request->integer('edit_user'))
            : null;

        $editProject = $request->integer('edit_project') > 0
            ? Project::query()->find($request->integer('edit_project'))
            : null;

        return view('admin.index', [
            'tab' => $tab,
            'users' => $users,
            'roles' => $roles,
            'projects' => $projects,
            'editUser' => $editUser,
            'editProject' => $editProject,
            'importPreview' => session('historical_import_preview'),
            'importLogs' => ImportLog::query()->with('user')->latest()->limit(15)->get(),
            'syncRuns' => SheetSyncRun::query()->latest('started_at')->latest('id')->limit(20)->get(),
        ]);
    }

    public function storeUser(StoreUserRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $user = User::query()->create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'role_id' => $validated['role_id'],
            'access' => $request->boolean('access_form')
                ? Access::toStore(Role::query()->findOrFail($validated['role_id'])->slug, $validated['access'] ?? [])
                : null,
            'password' => $validated['password'],
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()->route('admin.index', ['tab' => 'users'])
            ->with('success', "User [{$user->email}] created.");
    }

    public function updateUser(UpdateUserRequest $request, User $user): RedirectResponse
    {
        Gate::authorize('access-admin');

        $validated = $request->validated();
        $newRole = Role::query()->findOrFail($validated['role_id']);
        $newActive = $request->boolean('is_active');
        $actor = $request->user();

        if ($actor->id === $user->id) {
            if (! $newActive) {
                return redirect()->back()->withInput()
                    ->with('error', 'You cannot deactivate your own account.');
            }
            if ($newRole->slug !== Role::SLUG_ADMIN) {
                return redirect()->back()->withInput()
                    ->with('error', 'You cannot demote your own Admin role.');
            }
        }

        $isCurrentlyActiveAdmin = $user->isAdmin() && $user->is_active;
        $willRemainActiveAdmin = $newRole->slug === Role::SLUG_ADMIN && $newActive;

        if ($isCurrentlyActiveAdmin && ! $willRemainActiveAdmin) {
            $otherActiveAdmins = User::query()
                ->where('id', '!=', $user->id)
                ->where('is_active', true)
                ->whereHas('role', fn ($q) => $q->where('slug', Role::SLUG_ADMIN))
                ->count();

            if ($otherActiveAdmins === 0) {
                return redirect()->back()->withInput()
                    ->with('error', 'Cannot deactivate or demote the last active Admin account.');
            }
        }

        $payload = [
            'name' => $validated['name'],
            'email' => $validated['email'],
            'role_id' => $newRole->id,
            'is_active' => $newActive,
        ];

        if ($request->boolean('access_form')) {
            $payload['access'] = Access::toStore($newRole->slug, $validated['access'] ?? []);
        } elseif ($newRole->id !== $user->role_id) {
            $payload['access'] = null; // the boxes belonged to the old role
        }

        if (! empty($validated['password'])) {
            $payload['password'] = $validated['password'];
        }

        $user->update($payload);

        return redirect()->route('admin.index', ['tab' => 'users'])
            ->with('success', "User [{$user->email}] updated.");
    }

    public function storeProject(StoreProjectRequest $request): RedirectResponse
    {
        $project = Project::query()->create($request->validated());

        return redirect()->route('admin.index', ['tab' => 'projects'])
            ->with('success', "Project [{$project->code}] {$project->name} created.");
    }

    public function updateProject(UpdateProjectRequest $request, Project $project): RedirectResponse
    {
        $project->update($request->validated());

        return redirect()->route('admin.index', ['tab' => 'projects'])
            ->with('success', "Project [{$project->code}] {$project->name} updated.");
    }

    public function destroyProject(Project $project): RedirectResponse
    {
        Gate::authorize('access-admin');

        $hasHistory = $project->materialRequests()->exists()
            || $project->deliveryReceipts()->exists()
            || $project->stockTransactions()->exists()
            || $project->supplierReceipts()->exists();

        if ($hasHistory) {
            return redirect()->route('admin.index', ['tab' => 'projects'])
                ->with('error', "Cannot delete project [{$project->code}] because it has material requests, delivery receipts, or transactions. Set its status to Finished instead.");
        }

        $label = "[{$project->code}] {$project->name}";
        $project->delete();

        return redirect()->route('admin.index', ['tab' => 'projects'])
            ->with('success', "Project {$label} deleted.");
    }

    public function downloadImportTemplate(string $type): StreamedResponse
    {
        Gate::authorize('access-admin');

        $templates = HistoricalImportService::templates();
        abort_unless(isset($templates[$type]), 404);

        $headers = $templates[$type];

        return response()->streamDownload(function () use ($headers): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, $headers);
            fclose($out);
        }, "asvi-import-{$type}-template.csv", [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function previewImport(PreviewImportRequest $request, HistoricalImportService $service): RedirectResponse
    {
        try {
            $preview = $service->preview(
                $request->string('import_type')->toString(),
                $request->file('csv_file')
            );
        } catch (InvalidArgumentException $e) {
            return redirect()->route('admin.index', ['tab' => 'import'])
                ->with('error', $e->getMessage());
        }

        session()->put('historical_import_preview', $preview);

        return redirect()->route('admin.index', ['tab' => 'import'])
            ->with('info', "Preview ready: {$preview['valid_count']} valid row(s), {$preview['error_count']} error(s). Nothing has been saved yet.");
    }

    public function commitImport(Request $request, HistoricalImportService $service): RedirectResponse
    {
        Gate::authorize('access-admin');

        $preview = session('historical_import_preview');
        if (! is_array($preview)) {
            return redirect()->route('admin.index', ['tab' => 'import'])
                ->with('error', 'No validated import preview found. Upload and preview a CSV first.');
        }

        try {
            $log = $service->commit($preview, $request->user());
        } catch (InvalidArgumentException $e) {
            return redirect()->route('admin.index', ['tab' => 'import'])
                ->with('error', $e->getMessage());
        }

        session()->forget('historical_import_preview');

        return redirect()->route('admin.index', ['tab' => 'import'])
            ->with('success', "Historical import committed: {$log->rows_imported} {$log->import_type} row(s) imported.");
    }

    public function runSheetSync(LedgerSyncService $service, LedgerSource $source): RedirectResponse
    {
        Gate::authorize('access-admin');

        $run = $service->run($source, SheetSyncRun::TRIGGER_MANUAL);
        $redirect = redirect()->route('admin.index', ['tab' => 'sync']);

        if ($run->status === SheetSyncRun::STATUS_FAILED) {
            return $redirect->with('error', 'Sync failed: '.$run->message);
        }

        $c = $run->counts;
        $summary = sprintf(
            'Synced from the Google Sheet: %d new and %d changed items, %d new, %d changed and %d removed stock rows.',
            $c['items_created'], $c['items_updated'], $c['movements_created'], $c['movements_updated'], $c['movements_deleted']
        );
        if ($run->errors) {
            $summary .= ' '.count($run->errors).' sheet row(s) were skipped; see the list below.';
        }

        return $redirect->with('success', $summary);
    }
}
