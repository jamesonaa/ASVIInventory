<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReceiveStock\StoreOpeningBalanceRequest;
use App\Http\Requests\ReceiveStock\StoreReceiptRequest;
use App\Models\DeliveryReceipt;
use App\Models\Item;
use App\Models\Project;
use App\Models\Role;
use App\Models\StockTransaction;
use App\Models\Supplier;
use App\Models\SupplierReceipt;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ReceiveStockController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('manage-stock');

        $tab = $request->string('tab')->toString() === 'opening' ? 'opening' : 'delivery';

        $items = Item::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'sku', 'name', 'unit', 'current_stock', 'reserved_stock']);

        $recentReceipts = SupplierReceipt::query()
            ->with([
                'supplier:id,name',
                'project:id,name,code',
                'user:id,name',
                'stockTransactions' => fn ($q) => $q->where('type', StockTransaction::TYPE_RECEIVE)->with('item:id,sku,name,unit'),
            ])
            ->latest('received_date')
            ->latest('id')
            ->limit(25)
            ->get();

        $crewLeads = User::query()
            ->where('is_active', true)
            ->whereHas('role', fn ($q) => $q->where('slug', Role::SLUG_CREW_LEAD))
            ->orderBy('name')
            ->get();

        return view('receive-stock.index', [
            'tab' => $tab,
            'suppliers' => Supplier::query()->where('is_active', true)->orderBy('name')->get(),
            'projects' => Project::query()->where('status', '!=', Project::STATUS_FINISHED)->orderBy('name')->get(),
            'crewLeads' => $crewLeads,
            'items' => $items,
            'recentReceipts' => $recentReceipts,
        ]);
    }

    public function storeDelivery(StoreReceiptRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $isDirectPurchase = $request->boolean('is_direct_purchase');

        try {
            $result = DB::transaction(function () use ($validated, $isDirectPurchase, $request): array {
                $receipt = SupplierReceipt::query()->create([
                    'supplier_id' => $validated['supplier_id'],
                    'project_id' => $isDirectPurchase ? $validated['project_id'] : null,
                    'user_id' => $request->user()->id,
                    'dr_number' => $validated['dr_number'],
                    'received_date' => $validated['received_date'],
                    'is_opening_balance' => false,
                    'is_direct_purchase' => $isDirectPurchase,
                    'remarks' => $validated['remarks'] ?? null,
                ]);

                $deliveryReceipt = null;
                if ($isDirectPurchase) {
                    $releasedToUser = ! empty($validated['released_to_user_id'])
                        ? User::query()->find($validated['released_to_user_id'])
                        : null;

                    $deliveryReceipt = DeliveryReceipt::query()->create([
                        'dr_number' => DeliveryReceipt::generateNextNumber(),
                        'project_id' => $validated['project_id'],
                        'supplier_receipt_id' => $receipt->id,
                        'released_by' => $request->user()->id,
                        'released_to_user_id' => $releasedToUser?->id,
                        'released_to_name' => $validated['released_to_name'] ?? $releasedToUser?->name,
                        'is_direct_purchase' => true,
                        'released_date' => $validated['received_date'],
                        'status' => DeliveryReceipt::STATUS_ISSUED,
                        'notes' => $validated['remarks'] ?? null,
                    ]);
                }

                foreach ($validated['lines'] as $line) {
                    $item = Item::query()->where('is_active', true)->findOrFail($line['item_id']);
                    $qty = round((float) $line['quantity'], 2);
                    $unitCost = isset($line['unit_cost']) && $line['unit_cost'] !== ''
                        ? round((float) $line['unit_cost'], 2)
                        : null;

                    $item->recordTransaction([
                        'type' => StockTransaction::TYPE_RECEIVE,
                        'quantity' => $qty,
                        'user_id' => $request->user()->id,
                        'supplier_id' => $validated['supplier_id'],
                        'project_id' => $isDirectPurchase ? $validated['project_id'] : null,
                        'supplier_receipt_id' => $receipt->id,
                        'unit_cost' => $unitCost,
                        'transaction_date' => $validated['received_date'],
                        'reference' => $validated['dr_number'],
                        'notes' => $validated['remarks'] ?? null,
                        'is_opening_balance' => false,
                    ]);

                    if ($deliveryReceipt !== null) {
                        $deliveryReceipt->items()->create([
                            'item_id' => $item->id,
                            'quantity' => $qty,
                        ]);

                        $item->recordTransaction([
                            'type' => StockTransaction::TYPE_ISSUE,
                            'quantity' => $qty,
                            'user_id' => $request->user()->id,
                            'project_id' => $validated['project_id'],
                            'supplier_receipt_id' => $receipt->id,
                            'delivery_receipt_id' => $deliveryReceipt->id,
                            'unit_cost' => $unitCost,
                            'transaction_date' => $validated['received_date'],
                            'reference' => $deliveryReceipt->dr_number,
                            'notes' => "Direct purchase from supplier DR {$validated['dr_number']}.",
                        ]);
                    }
                }

                return [$receipt, $deliveryReceipt];
            });
        } catch (QueryException $e) {
            if (str_contains(strtolower($e->getMessage()), 'unique') || $e->getCode() === '23000') {
                return back()
                    ->withInput()
                    ->withErrors(['dr_number' => 'This DR / Invoice number has already been posted for the selected supplier.']);
            }

            throw $e;
        }

        [$receipt, $deliveryReceipt] = $result;

        $message = $deliveryReceipt
            ? "Direct purchase posted: supplier DR [{$receipt->dr_number}] received and issued via [{$deliveryReceipt->dr_number}]."
            : "Supplier receipt [{$receipt->dr_number}] posted into main store stock.";

        return redirect()->route('receive-stock.index')
            ->with('success', $message);
    }

    public function storeOpeningBalance(StoreOpeningBalanceRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        DB::transaction(function () use ($validated, $request): void {
            $receipt = SupplierReceipt::query()->create([
                'supplier_id' => null,
                'project_id' => null,
                'user_id' => $request->user()->id,
                'dr_number' => null,
                'received_date' => $validated['received_date'],
                'is_opening_balance' => true,
                'is_direct_purchase' => false,
                'remarks' => $validated['remarks'] ?? 'Opening balance batch entry.',
            ]);

            foreach ($validated['lines'] as $line) {
                $item = Item::query()->where('is_active', true)->findOrFail($line['item_id']);
                $qty = round((float) $line['quantity'], 2);
                $unitCost = isset($line['unit_cost']) && $line['unit_cost'] !== ''
                    ? round((float) $line['unit_cost'], 2)
                    : null;

                $item->recordTransaction([
                    'type' => StockTransaction::TYPE_RECEIVE,
                    'quantity' => $qty,
                    'user_id' => $request->user()->id,
                    'supplier_receipt_id' => $receipt->id,
                    'unit_cost' => $unitCost,
                    'transaction_date' => $validated['received_date'],
                    'reference' => 'OPENING-BALANCE',
                    'notes' => $validated['remarks'] ?? 'Opening balance batch entry.',
                    'is_opening_balance' => true,
                ]);
            }
        });

        return redirect()->route('receive-stock.index', ['tab' => 'opening'])
            ->with('success', 'Opening balance entries posted successfully.');
    }
}
