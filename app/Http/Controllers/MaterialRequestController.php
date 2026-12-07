<?php

namespace App\Http\Controllers;

use App\Http\Requests\MaterialRequests\RejectMaterialRequestRequest;
use App\Http\Requests\MaterialRequests\StoreMaterialRequestRequest;
use App\Models\Item;
use App\Models\MaterialRequest;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class MaterialRequestController extends Controller
{
    private function scopeForUser(Builder $query, User $user): void
    {
        if ($user->hasRole(Role::SLUG_CREW_LEAD) && ! $user->isAdmin()) {
            $query->where(function (Builder $sub) use ($user): void {
                $sub->where('requested_by', $user->id)
                    ->orWhere('crew_lead_id', $user->id);
            });
        }
    }

    private function releaseRequestReservations(MaterialRequest $mr): void
    {
        foreach ($mr->items as $mrItem) {
            if ((float) $mrItem->quantity_reserved > 0) {
                $item = Item::query()->withTrashed()->lockForUpdate()->find($mrItem->item_id);
                if ($item) {
                    $release = min((float) $mrItem->quantity_reserved, (float) $item->reserved_stock);
                    $item->reserved_stock = max(0, round((float) $item->reserved_stock - $release, 2));
                    $item->save();
                }

                $mrItem->update(['quantity_reserved' => 0]);
            }
        }
    }

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', MaterialRequest::class);

        $user = $request->user();
        $tab = $request->string('tab')->toString();
        if (! in_array($tab, ['open', 'finished', 'all'], true)) {
            $tab = 'open';
        }

        $baseQuery = MaterialRequest::query();
        $this->scopeForUser($baseQuery, $user);

        $openCount = (clone $baseQuery)->whereIn('status', MaterialRequest::OPEN_STATUSES)->count();
        $finishedCount = (clone $baseQuery)->whereIn('status', MaterialRequest::FINISHED_STATUSES)->count();
        $allCount = (clone $baseQuery)->count();

        $requestsQuery = MaterialRequest::query()
            ->with(['project', 'requester', 'crewLead'])
            ->withCount('items');
        $this->scopeForUser($requestsQuery, $user);

        if ($tab === 'open') {
            $requestsQuery->whereIn('status', MaterialRequest::OPEN_STATUSES);
        } elseif ($tab === 'finished') {
            $requestsQuery->whereIn('status', MaterialRequest::FINISHED_STATUSES);
        }

        $requests = $requestsQuery->latest('id')->paginate(15)->withQueryString();

        $crewLeads = User::query()
            ->where('is_active', true)
            ->whereHas('role', fn ($q) => $q->where('slug', Role::SLUG_CREW_LEAD))
            ->orderBy('name')
            ->get();

        $items = Item::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'sku', 'name', 'unit', 'current_stock', 'reserved_stock']);

        return view('material-requests.index', [
            'tab' => $tab,
            'requests' => $requests,
            'counts' => [
                'open' => $openCount,
                'finished' => $finishedCount,
                'all' => $allCount,
            ],
            'projects' => Project::query()->where('status', '!=', Project::STATUS_FINISHED)->orderBy('name')->get(),
            'crewLeads' => $crewLeads,
            'items' => $items,
        ]);
    }

    public function store(StoreMaterialRequestRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $project = Project::query()->findOrFail($validated['project_id']);

        $mr = DB::transaction(function () use ($validated, $project, $request): MaterialRequest {
            $mr = MaterialRequest::query()->create([
                'request_number' => MaterialRequest::generateNextNumber(),
                'project_id' => $project->id,
                'project_site' => $project->name,
                'requested_by' => $request->user()->id,
                'crew_lead_id' => $validated['crew_lead_id'] ?? null,
                'status' => MaterialRequest::STATUS_PENDING,
                'needed_date' => $validated['needed_date'],
                'notes' => $validated['notes'] ?? null,
            ]);

            foreach ($validated['lines'] as $line) {
                $qty = round((float) $line['quantity'], 2);

                $mr->items()->create([
                    'item_id' => $line['item_id'],
                    'quantity_requested' => $qty,
                    'quantity_reserved' => 0,
                    'quantity_issued' => 0,
                ]);
            }

            return $mr;
        });

        return redirect()->route('material-requests.show', $mr)
            ->with('success', "Material request [{$mr->request_number}] submitted for Admin approval.");
    }

    public function show(MaterialRequest $materialRequest): View
    {
        Gate::authorize('view', $materialRequest);

        $materialRequest->load([
            'project',
            'requester',
            'crewLead',
            'approver',
            'rejector',
            'items.item',
            'deliveryReceipts.issuer',
        ]);

        return view('material-requests.show', [
            'materialRequest' => $materialRequest,
        ]);
    }

    public function approve(Request $request, MaterialRequest $materialRequest): RedirectResponse
    {
        Gate::authorize('approve', $materialRequest);

        $approved = DB::transaction(function () use ($materialRequest, $request): bool {
            $mr = MaterialRequest::query()->with('items')->lockForUpdate()->findOrFail($materialRequest->id);

            if ($mr->status !== MaterialRequest::STATUS_PENDING) {
                return false;
            }

            foreach ($mr->items as $mrItem) {
                $lockedItem = Item::query()->withTrashed()->lockForUpdate()->findOrFail($mrItem->item_id);
                $toReserve = min((float) $mrItem->quantity_requested, $lockedItem->available_stock);

                if ($toReserve > 0) {
                    $lockedItem->reserved_stock = round((float) $lockedItem->reserved_stock + $toReserve, 2);
                    $lockedItem->save();
                }

                $mrItem->update(['quantity_reserved' => $toReserve]);
            }

            $mr->update([
                'status' => MaterialRequest::STATUS_APPROVED,
                'approved_by' => $request->user()->id,
                'approved_at' => now(),
            ]);

            return true;
        });

        if (! $approved) {
            return redirect()->back()
                ->with('error', 'Only pending material requests can be approved.');
        }

        return redirect()->route('material-requests.show', $materialRequest)
            ->with('success', "Material request [{$materialRequest->request_number}] approved and available stock reserved.");
    }

    public function reject(RejectMaterialRequestRequest $request, MaterialRequest $materialRequest): RedirectResponse
    {
        Gate::authorize('reject', $materialRequest);

        $reason = trim($request->string('rejection_reason')->toString());

        $rejected = DB::transaction(function () use ($materialRequest, $request, $reason): bool {
            $mr = MaterialRequest::query()->with('items')->lockForUpdate()->findOrFail($materialRequest->id);

            $hasIssued = $mr->items->some(fn ($i): bool => (float) $i->quantity_issued > 0);
            if ($hasIssued || ! in_array($mr->status, [MaterialRequest::STATUS_PENDING, MaterialRequest::STATUS_APPROVED], true)) {
                return false;
            }

            $this->releaseRequestReservations($mr);

            $mr->update([
                'status' => MaterialRequest::STATUS_REJECTED,
                'rejected_by' => $request->user()->id,
                'rejected_at' => now(),
                'rejection_reason' => $reason,
            ]);

            return true;
        });

        if (! $rejected) {
            return redirect()->back()
                ->with('error', 'This request can no longer be rejected.');
        }

        return redirect()->route('material-requests.show', $materialRequest)
            ->with('success', "Material request [{$materialRequest->request_number}] rejected.");
    }

    public function cancel(Request $request, MaterialRequest $materialRequest): RedirectResponse
    {
        Gate::authorize('cancel', $materialRequest);

        $cancelled = DB::transaction(function () use ($materialRequest, $request): bool {
            $mr = MaterialRequest::query()->with('items')->lockForUpdate()->findOrFail($materialRequest->id);

            $allowedStatuses = $request->user()->isAdmin()
                ? [MaterialRequest::STATUS_PENDING, MaterialRequest::STATUS_APPROVED]
                : [MaterialRequest::STATUS_PENDING];

            $hasIssued = $mr->items->some(fn ($i): bool => (float) $i->quantity_issued > 0);
            if ($hasIssued || ! in_array($mr->status, $allowedStatuses, true)) {
                return false;
            }

            $this->releaseRequestReservations($mr);

            $mr->update([
                'status' => MaterialRequest::STATUS_CANCELLED,
            ]);

            return true;
        });

        if (! $cancelled) {
            return redirect()->back()
                ->with('error', 'Only unissued pending requests (or unissued approved requests for Admin) can be cancelled.');
        }

        return redirect()->route('material-requests.show', $materialRequest)
            ->with('success', "Material request [{$materialRequest->request_number}] cancelled.");
    }
}
