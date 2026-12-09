<?php

namespace App\Http\Controllers;

use App\Http\Requests\Transactions\ReverseTransactionRequest;
use App\Models\Item;
use App\Models\Project;
use App\Models\StockTransaction;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TransactionHistoryController extends Controller
{
    private function applyFilters(Builder $query, Request $request): void
    {
        $search = trim($request->string('q')->toString());
        $projectId = $request->integer('project_id');
        $type = $request->string('type')->toString();
        $fromDate = $request->string('from_date')->toString();
        $toDate = $request->string('to_date')->toString();

        $query->when($search !== '', function (Builder $builder) use ($search): void {
            $builder->where(function (Builder $sub) use ($search): void {
                $sub->where('reference', 'like', "%{$search}%")
                    ->orWhere('notes', 'like', "%{$search}%")
                    ->orWhereHas('item', fn (Builder $iq) => $iq->where('name', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%"))
                    ->orWhereHas('project', fn (Builder $pq) => $pq->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('supplier', fn (Builder $sq) => $sq->where('name', 'like', "%{$search}%"))
                    ->orWhereHas('user', fn (Builder $uq) => $uq->where('name', 'like', "%{$search}%"));
            });
        })
            ->when($projectId > 0, fn (Builder $b) => $b->where('project_id', $projectId))
            ->when(in_array($type, StockTransaction::TYPES, true), fn (Builder $b) => $b->where('type', $type))
            ->when($fromDate !== '', fn (Builder $b) => $b->whereDate(DB::raw('COALESCE(transaction_date, DATE(created_at))'), '>=', $fromDate))
            ->when($toDate !== '', fn (Builder $b) => $b->whereDate(DB::raw('COALESCE(transaction_date, DATE(created_at))'), '<=', $toDate));
    }

    /**
     * Neutralize spreadsheet formula-injection prefixes (=, +, -, @, tab, CR).
     */
    public static function sanitizeCsvCell(mixed $value): string
    {
        $str = (string) ($value ?? '');
        if ($str !== '' && preg_match('/^[=+\-@\t\r]/', $str)) {
            return "'".$str;
        }

        return $str;
    }

    public function index(Request $request): View
    {
        Gate::authorize('manage-stock');

        $perPage = in_array($request->integer('per_page'), [10, 25, 50, 100], true)
            ? $request->integer('per_page')
            : 25;

        $query = StockTransaction::query()
            ->with(['item', 'user', 'supplier', 'project', 'reverser']);

        $this->applyFilters($query, $request);

        $transactions = $query
            ->latest('id')
            ->paginate($perPage)
            ->withQueryString();

        return view('transaction-history.index', [
            'transactions' => $transactions,
            'projects' => Project::query()->orderBy('name')->get(),
            'types' => StockTransaction::TYPES,
            'search' => trim($request->string('q')->toString()),
            'projectId' => $request->integer('project_id'),
            'type' => $request->string('type')->toString(),
            'fromDate' => $request->string('from_date')->toString(),
            'toDate' => $request->string('to_date')->toString(),
            'perPage' => $perPage,
        ]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        Gate::authorize('manage-stock');

        $query = StockTransaction::query()
            ->with(['item', 'user', 'supplier', 'project']);
        $this->applyFilters($query, $request);
        $rows = $query->latest('id')->get();

        $filename = 'asvi-transactions-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($rows): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [
                'Date',
                'Reference',
                'Type',
                'Item Code',
                'Item Name',
                'Signed Qty',
                'Unit',
                'Balance After',
                'Project / Supplier',
                'Unit Cost',
                'Recorded By',
                'Handled By',
                'Reason',
                'Sheet Tab',
                'Sheet Row',
                'Notes',
                'Reversed',
            ]);

            foreach ($rows as $tx) {
                $signedQty = match ($tx->type) {
                    StockTransaction::TYPE_ISSUE => -abs((float) $tx->quantity),
                    default => (float) $tx->quantity,
                };

                fputcsv($handle, [
                    self::sanitizeCsvCell(($tx->transaction_date ?? $tx->created_at)?->format('Y-m-d')),
                    self::sanitizeCsvCell($tx->reference ?? 'TX-'.$tx->id),
                    self::sanitizeCsvCell(strtoupper($tx->type)),
                    self::sanitizeCsvCell($tx->item->sku ?? ''),
                    self::sanitizeCsvCell($tx->item->name ?? ''),
                    $signedQty,
                    self::sanitizeCsvCell($tx->item->unit ?? ''),
                    (float) $tx->balance_after,
                    self::sanitizeCsvCell($tx->project->name ?? $tx->supplier->name ?? ''),
                    $tx->unit_cost !== null ? (float) $tx->unit_cost : '',
                    self::sanitizeCsvCell($tx->user->name ?? ''),
                    self::sanitizeCsvCell($tx->handled_by ?? ''),
                    self::sanitizeCsvCell($tx->reason ?? ''),
                    self::sanitizeCsvCell($tx->sheet_tab ?? ''),
                    $tx->sheet_row ?? '',
                    self::sanitizeCsvCell($tx->notes ?? ''),
                    $tx->isReversed() ? 'Yes' : 'No',
                ]);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function reverse(ReverseTransactionRequest $request, StockTransaction $stockTransaction): RedirectResponse
    {
        Gate::authorize('access-admin');

        $reason = trim($request->string('reversal_reason')->toString());

        try {
            $result = DB::transaction(function () use ($stockTransaction, $request, $reason): string {
                $tx = StockTransaction::query()->lockForUpdate()->findOrFail($stockTransaction->id);

                if ($tx->isReversed()) {
                    return 'already_reversed';
                }

                if ($tx->reversed_transaction_id !== null) {
                    return 'cannot_reverse_reversal';
                }

                $item = Item::query()->withTrashed()->lockForUpdate()->findOrFail($tx->item_id);

                if ($tx->is_quarantine) {
                    $oppositeQty = -abs((float) $tx->quantity);
                } elseif ($tx->type === StockTransaction::TYPE_ISSUE) {
                    $oppositeQty = abs((float) $tx->quantity);
                } elseif (in_array($tx->type, [StockTransaction::TYPE_RECEIVE, StockTransaction::TYPE_RETURN], true)) {
                    $oppositeQty = -abs((float) $tx->quantity);
                } else {
                    $oppositeQty = -round((float) $tx->quantity, 2);
                }

                $item->recordTransaction([
                    'type' => StockTransaction::TYPE_ADJUSTMENT,
                    'quantity' => $oppositeQty,
                    'user_id' => $request->user()->id,
                    'project_id' => $tx->project_id,
                    'supplier_id' => $tx->supplier_id,
                    'transaction_date' => now()->toDateString(),
                    'reference' => 'REV-TX-'.$tx->id,
                    'notes' => "Reversal of TX #{$tx->id} ({$tx->type}): {$reason}",
                    'is_quarantine' => $tx->is_quarantine,
                    'reversed_transaction_id' => $tx->id,
                ]);

                $tx->update([
                    'reversed_by' => $request->user()->id,
                    'reversed_at' => now(),
                    'reversal_reason' => $reason,
                ]);

                return 'ok';
            });
        } catch (InvalidArgumentException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        if ($result === 'already_reversed') {
            return redirect()->back()->with('error', 'This transaction has already been reversed.');
        }

        if ($result === 'cannot_reverse_reversal') {
            return redirect()->back()->with('error', 'A reversal transaction cannot be reversed again.');
        }

        return redirect()->back()->with('success', "Transaction #{$stockTransaction->id} reversed with an offsetting adjustment.");
    }
}
