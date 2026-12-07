<?php

namespace App\Http\Controllers;

use App\Http\Requests\Returns\RejectCorrectionRequest;
use App\Http\Requests\Returns\StoreCorrectionRequest;
use App\Http\Requests\Returns\StoreSiteReturnRequest;
use App\Models\Item;
use App\Models\Project;
use App\Models\StockCorrectionRequest;
use App\Models\StockTransaction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use InvalidArgumentException;

class ReturnAdjustmentController extends Controller
{
    /**
     * @return array<int, string>
     */
    private function correctionReasons(): array
    {
        return [
            'Damaged in warehouse',
            'Miscount / Data entry discrepancy',
            'Lost or missing item',
            'Found unrecorded stock',
            'Other',
        ];
    }

    public function index(): View
    {
        Gate::authorize('manage-stock');

        $items = Item::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'sku', 'name', 'unit', 'current_stock', 'reserved_stock', 'quarantine_stock']);

        $pendingCorrections = StockCorrectionRequest::query()
            ->with(['item', 'requester'])
            ->where('status', StockCorrectionRequest::STATUS_PENDING)
            ->latest()
            ->get();

        $recentReturns = StockTransaction::query()
            ->with(['item', 'project'])
            ->where('type', StockTransaction::TYPE_RETURN)
            ->whereNull('reversed_at')
            ->latest()
            ->limit(10)
            ->get();

        return view('return-adjustment.index', [
            'projects' => Project::query()->orderBy('name')->get(),
            'items' => $items,
            'pendingCorrections' => $pendingCorrections,
            'recentReturns' => $recentReturns,
            'correctionReasons' => $this->correctionReasons(),
        ]);
    }

    public function storeReturn(StoreSiteReturnRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $condition = $validated['condition'];
        $isDefective = $condition === 'defective';
        $project = Project::query()->findOrFail($validated['project_id']);

        DB::transaction(function () use ($validated, $condition, $isDefective, $project, $request): void {
            foreach ($validated['lines'] as $line) {
                $item = Item::query()->where('is_active', true)->findOrFail($line['item_id']);
                $qty = round((float) $line['quantity'], 2);

                $item->recordTransaction([
                    'type' => StockTransaction::TYPE_RETURN,
                    'quantity' => $qty,
                    'user_id' => $request->user()->id,
                    'project_id' => $project->id,
                    'transaction_date' => $validated['returned_date'],
                    'reference' => 'RET-'.$project->code,
                    'notes' => $validated['remarks'] ?? ($isDefective ? 'Defective site return (quarantine).' : 'Unused site return to store.'),
                    'condition' => $condition,
                    'is_quarantine' => $isDefective,
                ]);
            }
        });

        $summary = $isDefective
            ? 'Defective return logged to quarantine stock (usable stock unchanged).'
            : 'Unused return posted back into main store stock.';

        return redirect()->route('return-adjustment.index')
            ->with('success', $summary);
    }

    public function storeCorrection(StoreCorrectionRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $correction = StockCorrectionRequest::query()->create([
            'item_id' => $validated['item_id'],
            'requested_by' => $request->user()->id,
            'direction' => $validated['direction'],
            'quantity' => round((float) $validated['quantity'], 2),
            'reason' => $validated['reason'],
            'notes' => $validated['notes'],
            'status' => StockCorrectionRequest::STATUS_PENDING,
        ]);

        return redirect()->route('return-adjustment.index')
            ->with('success', "Stock correction #{$correction->id} submitted for Admin approval.");
    }

    public function approveCorrection(Request $request, StockCorrectionRequest $correction): RedirectResponse
    {
        Gate::authorize('access-admin');

        try {
            $approved = DB::transaction(function () use ($correction, $request): bool {
                $lockedCorrection = StockCorrectionRequest::query()->lockForUpdate()->findOrFail($correction->id);

                if ($lockedCorrection->status !== StockCorrectionRequest::STATUS_PENDING) {
                    return false;
                }

                $item = Item::query()->withTrashed()->lockForUpdate()->findOrFail($lockedCorrection->item_id);
                $qty = round((float) $lockedCorrection->quantity, 2);
                $delta = $lockedCorrection->direction === StockCorrectionRequest::DIRECTION_REMOVE ? -$qty : $qty;

                $tx = $item->recordTransaction([
                    'type' => StockTransaction::TYPE_ADJUSTMENT,
                    'quantity' => $delta,
                    'user_id' => $request->user()->id,
                    'transaction_date' => now()->toDateString(),
                    'reference' => 'CORR-'.$lockedCorrection->id,
                    'notes' => "{$lockedCorrection->reason}: {$lockedCorrection->notes}",
                ]);

                $lockedCorrection->update([
                    'status' => StockCorrectionRequest::STATUS_APPROVED,
                    'reviewed_by' => $request->user()->id,
                    'reviewed_at' => now(),
                    'stock_transaction_id' => $tx->id,
                ]);

                return true;
            });
        } catch (InvalidArgumentException $e) {
            return redirect()->route('return-adjustment.index')
                ->with('error', $e->getMessage());
        }

        if (! $approved) {
            return redirect()->route('return-adjustment.index')
                ->with('error', 'This correction request has already been reviewed.');
        }

        return redirect()->route('return-adjustment.index')
            ->with('success', "Stock correction #{$correction->id} approved and posted.");
    }

    public function rejectCorrection(RejectCorrectionRequest $request, StockCorrectionRequest $correction): RedirectResponse
    {
        Gate::authorize('access-admin');

        $notes = trim($request->string('review_notes')->toString());

        $rejected = DB::transaction(function () use ($correction, $request, $notes): bool {
            $lockedCorrection = StockCorrectionRequest::query()->lockForUpdate()->findOrFail($correction->id);

            if ($lockedCorrection->status !== StockCorrectionRequest::STATUS_PENDING) {
                return false;
            }

            $lockedCorrection->update([
                'status' => StockCorrectionRequest::STATUS_REJECTED,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'review_notes' => $notes,
            ]);

            return true;
        });

        if (! $rejected) {
            return redirect()->route('return-adjustment.index')
                ->with('error', 'This correction request has already been reviewed.');
        }

        return redirect()->route('return-adjustment.index')
            ->with('success', "Stock correction #{$correction->id} rejected.");
    }
}
