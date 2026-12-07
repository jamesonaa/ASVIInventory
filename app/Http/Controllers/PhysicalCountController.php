<?php

namespace App\Http\Controllers;

use App\Http\Requests\PhysicalCount\RejectPhysicalCountRequest;
use App\Http\Requests\PhysicalCount\StorePhysicalCountSessionRequest;
use App\Models\Category;
use App\Models\Item;
use App\Models\PhysicalCount;
use App\Models\PhysicalCountSession;
use App\Models\StockTransaction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

class PhysicalCountController extends Controller
{
    private function refreshSessionStatus(PhysicalCountSession $session): void
    {
        $session->refresh();
        $pendingCount = $session->counts()->where('approval_status', PhysicalCount::APPROVAL_PENDING)->count();
        $totalCount = $session->counts()->count();

        if ($pendingCount === 0) {
            $session->update(['status' => PhysicalCountSession::STATUS_COMPLETED]);
        } elseif ($pendingCount < $totalCount) {
            $session->update(['status' => PhysicalCountSession::STATUS_PARTIALLY_REVIEWED]);
        }
    }

    public function index(Request $request): View
    {
        Gate::authorize('manage-stock');

        $categoryId = $request->integer('category_id');

        // Blind count: deliberately select ONLY non-stock metadata so system qty is never sent to browser.
        $items = Item::query()
            ->with('category:id,name')
            ->where('is_active', true)
            ->when($categoryId > 0, fn ($q) => $q->where('category_id', $categoryId))
            ->orderBy('sku')
            ->get(['id', 'sku', 'name', 'category_id', 'unit']);

        $sessions = PhysicalCountSession::query()
            ->with(['category', 'conductor'])
            ->withCount([
                'counts',
                'counts as pending_variances_count' => fn ($q) => $q->where('approval_status', PhysicalCount::APPROVAL_PENDING),
            ])
            ->latest('id')
            ->paginate(10)
            ->withQueryString();

        return view('physical-count.index', [
            'items' => $items,
            'categories' => Category::query()->orderBy('name')->get(),
            'categoryId' => $categoryId,
            'sessions' => $sessions,
        ]);
    }

    public function store(StorePhysicalCountSessionRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $entered = [];
        foreach ($validated['counts'] as $itemId => $qty) {
            if ($qty !== null && $qty !== '') {
                $entered[(int) $itemId] = round((float) $qty, 2);
            }
        }

        if (count($entered) === 0) {
            throw ValidationException::withMessages([
                'counts' => 'Enter a counted quantity for at least one item.',
            ]);
        }

        $session = DB::transaction(function () use ($validated, $entered, $request): PhysicalCountSession {
            $sessionNumber = PhysicalCountSession::generateNextNumber();

            $session = PhysicalCountSession::query()->create([
                'session_number' => $sessionNumber,
                'count_date' => $validated['count_date'],
                'category_id' => $validated['category_id'] ?? null,
                'conducted_by' => $request->user()->id,
                'status' => PhysicalCountSession::STATUS_SUBMITTED,
                'notes' => $validated['notes'] ?? null,
            ]);

            $seq = 1;
            $hasPendingVariance = false;

            foreach ($entered as $itemId => $countedQty) {
                $item = Item::query()->where('is_active', true)->findOrFail($itemId);
                $systemQty = round((float) $item->current_stock, 2);
                $variance = round($countedQty - $systemQty, 2);
                $isZeroVariance = $variance === 0.0;

                if (! $isZeroVariance) {
                    $hasPendingVariance = true;
                }

                PhysicalCount::query()->create([
                    'count_number' => $sessionNumber.'-'.str_pad((string) $seq++, 3, '0', STR_PAD_LEFT),
                    'physical_count_session_id' => $session->id,
                    'item_id' => $item->id,
                    'counted_by' => $request->user()->id,
                    'system_quantity' => $systemQty,
                    'counted_quantity' => $countedQty,
                    'variance' => $variance,
                    'status' => $isZeroVariance ? PhysicalCount::STATUS_RECONCILED : PhysicalCount::STATUS_DRAFT,
                    'approval_status' => $isZeroVariance ? PhysicalCount::APPROVAL_APPROVED : PhysicalCount::APPROVAL_PENDING,
                    'counted_at' => now(),
                ]);
            }

            if (! $hasPendingVariance) {
                $session->update(['status' => PhysicalCountSession::STATUS_COMPLETED]);
            }

            return $session;
        });

        return redirect()->route('physical-count.show', $session)
            ->with('success', "Physical count session [{$session->session_number}] submitted.");
    }

    public function show(PhysicalCountSession $session): View
    {
        Gate::authorize('manage-stock');

        $session->load(['category', 'conductor', 'counts.item', 'counts.reviewer']);

        // Flag any count lines where stock has moved after counted_at.
        $movedCountIds = [];
        foreach ($session->counts as $count) {
            if ($count->approval_status === PhysicalCount::APPROVAL_PENDING) {
                $moved = StockTransaction::query()
                    ->where('item_id', $count->item_id)
                    ->where('created_at', '>', $count->counted_at)
                    ->whereNull('reversed_at')
                    ->exists();
                if ($moved) {
                    $movedCountIds[] = $count->id;
                }
            }
        }

        return view('physical-count.show', [
            'session' => $session,
            'movedCountIds' => $movedCountIds,
        ]);
    }

    public function approve(Request $request, PhysicalCount $physicalCount): RedirectResponse
    {
        Gate::authorize('access-admin');

        try {
            $approved = DB::transaction(function () use ($physicalCount, $request): bool {
                $count = PhysicalCount::query()->with('session')->lockForUpdate()->findOrFail($physicalCount->id);

                if ($count->approval_status !== PhysicalCount::APPROVAL_PENDING) {
                    return false;
                }

                $item = Item::query()->withTrashed()->lockForUpdate()->findOrFail($count->item_id);
                $variance = round((float) $count->variance, 2);

                $tx = $item->recordTransaction([
                    'type' => StockTransaction::TYPE_COUNT,
                    'quantity' => $variance,
                    'user_id' => $request->user()->id,
                    'transaction_date' => $count->session?->count_date?->toDateString() ?? now()->toDateString(),
                    'reference' => $count->count_number,
                    'notes' => "Physical count variance approved ({$count->session?->session_number})",
                ]);

                $count->update([
                    'status' => PhysicalCount::STATUS_RECONCILED,
                    'approval_status' => PhysicalCount::APPROVAL_APPROVED,
                    'reviewed_by' => $request->user()->id,
                    'reviewed_at' => now(),
                    'stock_transaction_id' => $tx->id,
                ]);

                if ($count->session) {
                    $this->refreshSessionStatus($count->session);
                }

                return true;
            });
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        if (! $approved) {
            return redirect()->back()->with('error', 'This count variance has already been reviewed.');
        }

        return redirect()->back()
            ->with('success', "Count [{$physicalCount->count_number}] approved and adjustment posted.");
    }

    public function reject(RejectPhysicalCountRequest $request, PhysicalCount $physicalCount): RedirectResponse
    {
        Gate::authorize('access-admin');

        $notes = trim($request->string('review_notes')->toString());

        $rejected = DB::transaction(function () use ($physicalCount, $request, $notes): bool {
            $count = PhysicalCount::query()->with('session')->lockForUpdate()->findOrFail($physicalCount->id);

            if ($count->approval_status !== PhysicalCount::APPROVAL_PENDING) {
                return false;
            }

            $count->update([
                'approval_status' => PhysicalCount::APPROVAL_REJECTED,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'review_notes' => $notes,
            ]);

            if ($count->session) {
                $this->refreshSessionStatus($count->session);
            }

            return true;
        });

        if (! $rejected) {
            return redirect()->back()->with('error', 'This count variance has already been reviewed.');
        }

        return redirect()->back()
            ->with('success', "Count [{$physicalCount->count_number}] rejected for recount.");
    }
}
