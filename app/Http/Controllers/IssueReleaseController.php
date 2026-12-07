<?php

namespace App\Http\Controllers;

use App\Http\Requests\IssueRelease\RejectIssueDraftRequest;
use App\Http\Requests\IssueRelease\StoreIssueRequest;
use App\Http\Requests\IssueRelease\VoidDeliveryReceiptRequest;
use App\Models\DeliveryReceipt;
use App\Models\IssueDraft;
use App\Models\Item;
use App\Models\MaterialRequest;
use App\Models\MaterialRequestItem;
use App\Models\Project;
use App\Models\Role;
use App\Models\StockTransaction;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Illuminate\View\View;

class IssueReleaseController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('manage-stock');

        $readyRequests = MaterialRequest::query()
            ->with(['project', 'requester', 'crewLead', 'items.item'])
            ->whereIn('status', [
                MaterialRequest::STATUS_APPROVED,
                MaterialRequest::STATUS_PARTIALLY_ISSUED,
            ])
            ->orderBy('needed_date')
            ->orderBy('id')
            ->get();

        $selectedRequestId = $request->integer('request_id');
        $selectedRequest = $selectedRequestId > 0
            ? $readyRequests->firstWhere('id', $selectedRequestId)
            : null;

        $pendingIssues = IssueDraft::query()
            ->with([
                'project',
                'materialRequest',
                'creator',
                'releasedToUser',
                'items.item',
                'items.materialRequestItem',
            ])
            ->where('status', IssueDraft::STATUS_PENDING_APPROVAL)
            ->latest('id')
            ->get();

        $reviewIssueId = $request->integer('review_issue');
        $selectedReviewIssue = $reviewIssueId > 0
            ? $pendingIssues->firstWhere('id', $reviewIssueId)
            : null;

        $recentClosedDrafts = IssueDraft::query()
            ->with(['project', 'creator', 'rejector', 'canceller'])
            ->whereIn('status', [IssueDraft::STATUS_REJECTED, IssueDraft::STATUS_CANCELLED])
            ->latest('id')
            ->limit(10)
            ->get();

        $projectId = $request->integer('project_id');
        $search = trim($request->string('q')->toString());
        $perPage = in_array($request->integer('per_page'), [10, 25, 50, 100], true)
            ? $request->integer('per_page')
            : 25;

        // DR list contains only approved (issued) and voided receipts.
        $receipts = DeliveryReceipt::query()
            ->with(['project', 'materialRequest', 'releasedToUser', 'issuer', 'approver'])
            ->withCount('items')
            ->whereIn('status', [DeliveryReceipt::STATUS_ISSUED, DeliveryReceipt::STATUS_VOIDED])
            ->when($projectId > 0, fn ($q) => $q->where('project_id', $projectId))
            ->when($search !== '', function ($q) use ($search): void {
                $q->where(function ($sub) use ($search): void {
                    $sub->where('dr_number', 'like', "%{$search}%")
                        ->orWhere('released_to_name', 'like', "%{$search}%")
                        ->orWhereHas('materialRequest', fn ($mr) => $mr->where('request_number', 'like', "%{$search}%"))
                        ->orWhereHas('releasedToUser', fn ($u) => $u->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('issuer', fn ($u) => $u->where('name', 'like', "%{$search}%"));
                });
            })
            ->latest('released_date')
            ->latest('id')
            ->paginate($perPage)
            ->withQueryString();

        $items = Item::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'sku', 'name', 'unit', 'current_stock', 'reserved_stock']);

        $crewLeads = User::query()
            ->where('is_active', true)
            ->whereHas('role', fn ($q) => $q->where('slug', Role::SLUG_CREW_LEAD))
            ->orderBy('name')
            ->get();

        return view('issue-release.index', [
            'readyRequests' => $readyRequests,
            'selectedRequest' => $selectedRequest,
            'pendingIssues' => $pendingIssues,
            'selectedReviewIssue' => $selectedReviewIssue,
            'recentClosedDrafts' => $recentClosedDrafts,
            'receipts' => $receipts,
            'projects' => Project::query()->orderBy('name')->get(),
            'activeProjects' => Project::query()->where('status', '!=', Project::STATUS_FINISHED)->orderBy('name')->get(),
            'crewLeads' => $crewLeads,
            'items' => $items,
            'projectId' => $projectId,
            'search' => $search,
            'perPage' => $perPage,
        ]);
    }

    /**
     * Step 1: Save an Issue Draft (status = pending_approval).
     * Does NOT deduct stock, alter reservations, or generate a DR number.
     */
    public function store(StoreIssueRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $issueDraft = DB::transaction(function () use ($validated, $request): IssueDraft {
            $materialRequest = null;
            $projectId = $validated['project_id'] ?? null;
            $releasedToUserId = $validated['released_to_user_id'] ?? null;

            if (! empty($validated['material_request_id'])) {
                $materialRequest = MaterialRequest::query()
                    ->with('items')
                    ->lockForUpdate()
                    ->findOrFail($validated['material_request_id']);

                if (! in_array($materialRequest->status, [
                    MaterialRequest::STATUS_APPROVED,
                    MaterialRequest::STATUS_PARTIALLY_ISSUED,
                ], true)) {
                    throw ValidationException::withMessages([
                        'material_request_id' => 'Only approved or partially issued requests can be released.',
                    ]);
                }

                $projectId = $materialRequest->project_id;
                $releasedToUserId = $releasedToUserId ?? $materialRequest->crew_lead_id;
            }

            $linesToRelease = array_values(array_filter(
                $validated['lines'],
                fn (array $line): bool => round((float) $line['quantity'], 2) > 0
            ));

            if (count($linesToRelease) === 0) {
                throw ValidationException::withMessages([
                    'lines' => 'Enter a release quantity greater than 0 for at least one item.',
                ]);
            }

            $validatedLines = [];

            foreach ($linesToRelease as $idx => $line) {
                $qty = round((float) $line['quantity'], 2);
                $lockedItem = Item::query()->where('is_active', true)->lockForUpdate()->findOrFail($line['item_id']);

                $earliestDate = $lockedItem->earliestReceiptDate();
                if ($earliestDate !== null && $validated['released_date'] < $earliestDate) {
                    throw ValidationException::withMessages([
                        'released_date' => "Cannot backdate release to {$validated['released_date']}: [{$lockedItem->sku}] earliest receipt date is {$earliestDate}.",
                    ]);
                }

                $mrItem = null;
                if ($materialRequest !== null) {
                    $mrItem = MaterialRequestItem::query()
                        ->where('material_request_id', $materialRequest->id)
                        ->where('item_id', $lockedItem->id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    $remaining = round((float) $mrItem->quantity_requested - (float) $mrItem->quantity_issued, 2);
                    if ($qty > $remaining) {
                        throw ValidationException::withMessages([
                            "lines.{$idx}.quantity" => "Cannot release {$qty} {$lockedItem->unit} for [{$lockedItem->sku}]; only {$remaining} remaining on request.",
                        ]);
                    }

                    $effectiveAvailable = min(
                        (float) $lockedItem->current_stock,
                        round($lockedItem->available_stock + (float) $mrItem->quantity_reserved, 2)
                    );
                    if ($qty > $effectiveAvailable) {
                        throw ValidationException::withMessages([
                            "lines.{$idx}.quantity" => "Insufficient available stock for [{$lockedItem->sku}]. Available: ".Item::formatQuantity($effectiveAvailable, $lockedItem->unit)." {$lockedItem->unit}.",
                        ]);
                    }
                } else {
                    $available = $lockedItem->available_stock;
                    if ($qty > $available) {
                        throw ValidationException::withMessages([
                            "lines.{$idx}.quantity" => "Insufficient available stock for [{$lockedItem->sku}]. Available: ".Item::formatQuantity($available, $lockedItem->unit)." {$lockedItem->unit}.",
                        ]);
                    }
                }

                $validatedLines[] = [
                    'item_id' => $lockedItem->id,
                    'material_request_item_id' => $mrItem?->id,
                    'quantity' => $qty,
                ];
            }

            $releasedToUser = $releasedToUserId ? User::query()->find($releasedToUserId) : null;

            $draft = IssueDraft::query()->create([
                'project_id' => $projectId,
                'material_request_id' => $materialRequest?->id,
                'created_by' => $request->user()->id,
                'released_to_user_id' => $releasedToUser?->id,
                'released_to_name' => $validated['released_to_name'] ?? $releasedToUser?->name,
                'released_date' => $validated['released_date'],
                'status' => IssueDraft::STATUS_PENDING_APPROVAL,
                'notes' => $validated['notes'] ?? null,
            ]);

            foreach ($validatedLines as $lineData) {
                $draft->items()->create($lineData);
            }

            return $draft;
        });

        if ($request->user()->isAdmin()) {
            return redirect()->route('issue-release.index', ['review_issue' => $issueDraft->id])
                ->with('success', "Issue draft #{$issueDraft->id} saved. Review and click Approve & Create DR to post.");
        }

        return redirect()->route('issue-release.index')
            ->with('success', "Issue draft #{$issueDraft->id} saved and waiting for Admin approval.");
    }

    /**
     * Step 3: Approve a pending issue draft (Admin only).
     * Re-checks stock inside one DB transaction, generates DR-YYYY-NNNN,
     * creates the DeliveryReceipt + items, posts issue transactions, and clears reservations.
     */
    public function approveDraft(Request $request, IssueDraft $issueDraft): RedirectResponse
    {
        Gate::authorize('access-admin');

        try {
            $deliveryReceipt = DB::transaction(function () use ($issueDraft, $request): DeliveryReceipt {
                $lockedDraft = IssueDraft::query()
                    ->with(['items'])
                    ->lockForUpdate()
                    ->findOrFail($issueDraft->id);

                if ($lockedDraft->status !== IssueDraft::STATUS_PENDING_APPROVAL) {
                    throw new InvalidArgumentException("Issue draft #{$lockedDraft->id} is no longer pending approval.");
                }

                $materialRequest = null;
                if ($lockedDraft->material_request_id !== null) {
                    $materialRequest = MaterialRequest::query()
                        ->with('items')
                        ->lockForUpdate()
                        ->findOrFail($lockedDraft->material_request_id);

                    if (! in_array($materialRequest->status, [
                        MaterialRequest::STATUS_APPROVED,
                        MaterialRequest::STATUS_PARTIALLY_ISSUED,
                    ], true)) {
                        throw new InvalidArgumentException("Linked Material Request [{$materialRequest->request_number}] is no longer open for release.");
                    }
                }

                $releasedDate = $lockedDraft->released_date->toDateString();
                $preparedLines = [];

                foreach ($lockedDraft->items as $draftItem) {
                    $qty = round((float) $draftItem->quantity, 2);
                    $lockedItem = Item::query()->withTrashed()->lockForUpdate()->findOrFail($draftItem->item_id);

                    if ($lockedItem->trashed() || ! $lockedItem->is_active) {
                        throw new InvalidArgumentException("Cannot approve: [{$lockedItem->sku}] {$lockedItem->name} is inactive or removed.");
                    }

                    $earliestDate = $lockedItem->earliestReceiptDate();
                    if ($earliestDate !== null && $releasedDate < $earliestDate) {
                        throw new InvalidArgumentException("Cannot approve: release date {$releasedDate} is earlier than [{$lockedItem->sku}] earliest receipt date ({$earliestDate}).");
                    }

                    $mrItem = null;
                    if ($materialRequest !== null) {
                        $mrItem = MaterialRequestItem::query()
                            ->where('material_request_id', $materialRequest->id)
                            ->where('item_id', $lockedItem->id)
                            ->lockForUpdate()
                            ->first();

                        if (! $mrItem) {
                            throw new InvalidArgumentException("Cannot approve: [{$lockedItem->sku}] is no longer present on Material Request [{$materialRequest->request_number}].");
                        }

                        $remaining = round((float) $mrItem->quantity_requested - (float) $mrItem->quantity_issued, 2);
                        if ($qty > $remaining) {
                            throw new InvalidArgumentException("Cannot approve: [{$lockedItem->sku}] has only ".Item::formatQuantity($remaining, $lockedItem->unit)." {$lockedItem->unit} remaining on Material Request [{$materialRequest->request_number}].");
                        }

                        $effectiveAvailable = min(
                            (float) $lockedItem->current_stock,
                            round($lockedItem->available_stock + (float) $mrItem->quantity_reserved, 2)
                        );
                        if ($qty > $effectiveAvailable) {
                            throw new InvalidArgumentException("Cannot approve: insufficient available stock for [{$lockedItem->sku}] ({$lockedItem->name}). Available now: ".Item::formatQuantity($effectiveAvailable, $lockedItem->unit)." {$lockedItem->unit}, needed: ".Item::formatQuantity($qty, $lockedItem->unit).'.');
                        }
                    } else {
                        $available = $lockedItem->available_stock;
                        if ($qty > $available) {
                            throw new InvalidArgumentException("Cannot approve: insufficient available stock for [{$lockedItem->sku}] ({$lockedItem->name}). Available now: ".Item::formatQuantity($available, $lockedItem->unit)." {$lockedItem->unit}, needed: ".Item::formatQuantity($qty, $lockedItem->unit).'.');
                        }
                    }

                    $preparedLines[] = [
                        'item' => $lockedItem,
                        'mrItem' => $mrItem,
                        'qty' => $qty,
                    ];
                }

                $dr = DeliveryReceipt::query()->create([
                    'dr_number' => DeliveryReceipt::generateNextNumber(),
                    'project_id' => $lockedDraft->project_id,
                    'material_request_id' => $materialRequest?->id,
                    'released_by' => $lockedDraft->created_by,
                    'created_by' => $lockedDraft->created_by,
                    'approved_by' => $request->user()->id,
                    'released_to_user_id' => $lockedDraft->released_to_user_id,
                    'released_to_name' => $lockedDraft->released_to_name,
                    'is_direct_purchase' => false,
                    'released_date' => $releasedDate,
                    'status' => DeliveryReceipt::STATUS_ISSUED,
                    'approved_at' => now(),
                    'notes' => $lockedDraft->notes,
                ]);

                foreach ($preparedLines as $entry) {
                    /** @var Item $lockedItem */
                    $lockedItem = $entry['item'];
                    /** @var MaterialRequestItem|null $mrItem */
                    $mrItem = $entry['mrItem'];
                    $qty = $entry['qty'];

                    if ($mrItem !== null) {
                        $releaseReserve = min($qty, (float) $mrItem->quantity_reserved, (float) $lockedItem->reserved_stock);
                        if ($releaseReserve > 0) {
                            $lockedItem->reserved_stock = max(0, round((float) $lockedItem->reserved_stock - $releaseReserve, 2));
                            $lockedItem->save();
                            $mrItem->quantity_reserved = max(0, round((float) $mrItem->quantity_reserved - $releaseReserve, 2));
                        }

                        $mrItem->quantity_issued = round((float) $mrItem->quantity_issued + $qty, 2);
                        $mrItem->save();
                    }

                    $dr->items()->create([
                        'item_id' => $lockedItem->id,
                        'material_request_item_id' => $mrItem?->id,
                        'quantity' => $qty,
                    ]);

                    $lockedItem->recordTransaction([
                        'type' => StockTransaction::TYPE_ISSUE,
                        'quantity' => $qty,
                        'user_id' => $lockedDraft->created_by,
                        'project_id' => $lockedDraft->project_id,
                        'material_request_id' => $materialRequest?->id,
                        'delivery_receipt_id' => $dr->id,
                        'transaction_date' => $releasedDate,
                        'reference' => $dr->dr_number,
                        'notes' => $lockedDraft->notes ?? ($materialRequest ? "Released from {$materialRequest->request_number}" : 'Released from main store'),
                    ]);
                }

                if ($materialRequest !== null) {
                    $materialRequest->refresh();
                    $allIssued = $materialRequest->items->every(
                        fn (MaterialRequestItem $item): bool => (float) $item->quantity_issued >= (float) $item->quantity_requested
                    );
                    $materialRequest->update([
                        'status' => $allIssued
                            ? MaterialRequest::STATUS_ISSUED
                            : MaterialRequest::STATUS_PARTIALLY_ISSUED,
                    ]);
                }

                $now = now();
                $lockedDraft->update([
                    'status' => IssueDraft::STATUS_APPROVED,
                    'reviewed_by' => $request->user()->id,
                    'approved_by' => $request->user()->id,
                    'reviewed_at' => $now,
                    'approved_at' => $now,
                    'delivery_receipt_id' => $dr->id,
                ]);

                return $dr;
            });
        } catch (InvalidArgumentException $e) {
            return redirect()->route('issue-release.index')
                ->with('error', $e->getMessage());
        }

        return redirect()->route('issue-release.show', $deliveryReceipt)
            ->with('success', "Delivery Receipt [{$deliveryReceipt->dr_number}] approved and issued.");
    }

    /**
     * Step 4a: Reject a pending issue draft (Admin only, reason required).
     * Leaves stock, reservations, and DR numbering untouched.
     */
    public function rejectDraft(RejectIssueDraftRequest $request, IssueDraft $issueDraft): RedirectResponse
    {
        Gate::authorize('access-admin');

        $reason = trim($request->string('rejection_reason')->toString());

        $rejected = DB::transaction(function () use ($issueDraft, $request, $reason): bool {
            $lockedDraft = IssueDraft::query()->lockForUpdate()->findOrFail($issueDraft->id);

            if ($lockedDraft->status !== IssueDraft::STATUS_PENDING_APPROVAL) {
                return false;
            }

            $now = now();
            $lockedDraft->update([
                'status' => IssueDraft::STATUS_REJECTED,
                'reviewed_by' => $request->user()->id,
                'rejected_by' => $request->user()->id,
                'reviewed_at' => $now,
                'rejected_at' => $now,
                'rejection_reason' => $reason,
            ]);

            return true;
        });

        if (! $rejected) {
            return redirect()->route('issue-release.index')
                ->with('error', "Issue draft #{$issueDraft->id} is no longer pending approval.");
        }

        return redirect()->route('issue-release.index')
            ->with('success', "Issue draft #{$issueDraft->id} rejected.");
    }

    /**
     * Step 4b: Cancel a pending issue draft (Creator or Admin).
     * Leaves stock, reservations, and DR numbering untouched.
     */
    public function cancelDraft(Request $request, IssueDraft $issueDraft): RedirectResponse
    {
        Gate::authorize('manage-stock');

        $actor = $request->user();
        if (! $actor->isAdmin() && $issueDraft->created_by !== $actor->id) {
            abort(403, 'Only the creator or an Admin can cancel a pending issue draft.');
        }

        $cancelled = DB::transaction(function () use ($issueDraft, $actor): bool {
            $lockedDraft = IssueDraft::query()->lockForUpdate()->findOrFail($issueDraft->id);

            if ($lockedDraft->status !== IssueDraft::STATUS_PENDING_APPROVAL) {
                return false;
            }

            $lockedDraft->update([
                'status' => IssueDraft::STATUS_CANCELLED,
                'cancelled_by' => $actor->id,
                'cancelled_at' => now(),
            ]);

            return true;
        });

        if (! $cancelled) {
            return redirect()->route('issue-release.index')
                ->with('error', "Issue draft #{$issueDraft->id} is no longer pending approval.");
        }

        return redirect()->route('issue-release.index')
            ->with('success', "Issue draft #{$issueDraft->id} cancelled.");
    }

    public function show(DeliveryReceipt $deliveryReceipt): View
    {
        Gate::authorize('manage-stock');

        $deliveryReceipt->load([
            'project',
            'materialRequest',
            'supplierReceipt.supplier',
            'issuer',
            'creator',
            'approver',
            'releasedToUser',
            'voider',
            'items.item',
        ]);

        return view('issue-release.show', [
            'receipt' => $deliveryReceipt,
        ]);
    }

    public function void(VoidDeliveryReceiptRequest $request, DeliveryReceipt $deliveryReceipt): RedirectResponse
    {
        Gate::authorize('access-admin');

        $reason = trim($request->string('void_reason')->toString());

        $voided = DB::transaction(function () use ($deliveryReceipt, $request, $reason): bool {
            $lockedDr = DeliveryReceipt::query()
                ->with(['items.materialRequestItem', 'stockTransactions'])
                ->lockForUpdate()
                ->findOrFail($deliveryReceipt->id);

            if ($lockedDr->status === DeliveryReceipt::STATUS_VOIDED) {
                return false;
            }

            $lockedDr->update([
                'status' => DeliveryReceipt::STATUS_VOIDED,
                'voided_by' => $request->user()->id,
                'voided_at' => now(),
                'void_reason' => $reason,
            ]);

            foreach ($lockedDr->stockTransactions as $tx) {
                if ($tx->type === StockTransaction::TYPE_ISSUE && ! $tx->isReversed()) {
                    $item = Item::query()->withTrashed()->lockForUpdate()->findOrFail($tx->item_id);

                    $item->recordTransaction([
                        'type' => StockTransaction::TYPE_ADJUSTMENT,
                        'quantity' => abs((float) $tx->quantity),
                        'user_id' => $request->user()->id,
                        'project_id' => $lockedDr->project_id,
                        'delivery_receipt_id' => $lockedDr->id,
                        'material_request_id' => $lockedDr->material_request_id,
                        'transaction_date' => now()->toDateString(),
                        'reference' => 'VOID-'.$lockedDr->dr_number,
                        'notes' => "Voided DR {$lockedDr->dr_number}: {$reason}",
                        'reversed_transaction_id' => $tx->id,
                    ]);

                    $tx->update([
                        'reversed_by' => $request->user()->id,
                        'reversed_at' => now(),
                        'reversal_reason' => $reason,
                    ]);
                }
            }

            if ($lockedDr->material_request_id !== null) {
                $mr = MaterialRequest::query()->with('items')->lockForUpdate()->find($lockedDr->material_request_id);
                if ($mr) {
                    foreach ($lockedDr->items as $drItem) {
                        if ($drItem->materialRequestItem) {
                            $mrItem = MaterialRequestItem::query()->lockForUpdate()->find($drItem->materialRequestItem->id);
                            if ($mrItem) {
                                $newIssued = max(0, round((float) $mrItem->quantity_issued - (float) $drItem->quantity, 2));
                                $mrItem->update(['quantity_issued' => $newIssued]);

                                $item = Item::query()->lockForUpdate()->find($drItem->item_id);
                                if ($item && in_array($mr->status, [
                                    MaterialRequest::STATUS_APPROVED,
                                    MaterialRequest::STATUS_PARTIALLY_ISSUED,
                                    MaterialRequest::STATUS_ISSUED,
                                ], true)) {
                                    $reReserve = min((float) $drItem->quantity, $item->available_stock);
                                    if ($reReserve > 0) {
                                        $item->reserved_stock = round((float) $item->reserved_stock + $reReserve, 2);
                                        $item->save();
                                        $mrItem->update([
                                            'quantity_reserved' => round((float) $mrItem->quantity_reserved + $reReserve, 2),
                                        ]);
                                    }
                                }
                            }
                        }
                    }

                    $mr->refresh();
                    $anyIssued = $mr->items->some(fn (MaterialRequestItem $i): bool => (float) $i->quantity_issued > 0);
                    $mr->update([
                        'status' => $anyIssued
                            ? MaterialRequest::STATUS_PARTIALLY_ISSUED
                            : MaterialRequest::STATUS_APPROVED,
                    ]);
                }
            }

            return true;
        });

        if (! $voided) {
            return redirect()->back()
                ->with('error', "Delivery receipt [{$deliveryReceipt->dr_number}] is already voided.");
        }

        return redirect()->back()
            ->with('success', "Delivery receipt [{$deliveryReceipt->dr_number}] voided and stock restored.");
    }
}
