<?php

namespace App\Http\Controllers;

use App\Models\Delivery;
use App\Models\DeliveryItem;
use App\Models\Item;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseOrderReceipt;
use App\Models\SheetSyncRun;
use App\Models\User;
use App\Services\Ledger\LedgerSource;
use App\Services\Ledger\LedgerSyncService;
use App\Services\Purchasing\PurchaseOrderReceiver;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use RuntimeException;

/**
 * Warehouse staff screens: the dashboard (Incoming / Count / Outgoing) and Receive from a Purchase Order.
 */
class WarehouseController extends Controller
{
    public function dashboard(Request $request): View
    {
        $incomingLines = PurchaseOrderItem::query()
            ->whereHas('purchaseOrder', fn ($q) => $q->incoming())
            ->whereColumn('quantity_received', '<', 'quantity_ordered')
            ->get();

        $stock = Item::query()->where('is_active', true)
            ->selectRaw('SUM(CASE WHEN current_stock > 0 THEN 1 ELSE 0 END) as in_stock')
            ->selectRaw('COALESCE(SUM(CASE WHEN current_stock > 0 THEN current_stock ELSE 0 END), 0) as units')
            ->first();

        return view('warehouse.dashboard', [
            'incoming' => [
                'pos' => PurchaseOrder::query()->incoming()->count(),
                'lines' => $incomingLines->count(),
                'units' => $incomingLines->sum(fn (PurchaseOrderItem $l) => $l->remaining()),
            ],
            'current' => [
                'items' => (int) ($stock->in_stock ?? 0),
                'units' => (float) ($stock->units ?? 0),
            ],
            'outgoing' => [
                'count' => Delivery::query()->outgoing()->count(),
                'unscheduled' => Delivery::query()->where('status', Delivery::STATUS_PENDING)->count(),
                'units' => (float) DeliveryItem::query()->whereHas('delivery', fn ($q) => $q->outgoing())->sum('quantity'),
            ],
            'recent' => PurchaseOrderReceipt::query()
                ->with(['purchaseOrder', 'receiver'])
                ->withCount('lines')
                ->latest('id')
                ->limit(5)
                ->get(),
        ]);
    }

    public function receiveIndex(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));

        $orders = PurchaseOrder::query()
            ->incoming()
            ->with('supplier')
            ->withCount('items')
            ->when($search !== '', fn ($q) => $q->where('po_number', 'like', '%'.$search.'%'))
            ->orderBy('order_date')
            ->orderBy('id')
            ->get();

        return view('warehouse.receive-index', ['orders' => $orders, 'search' => $search]);
    }

    public function receiveShow(PurchaseOrder $purchaseOrder): View|RedirectResponse
    {
        if (! $purchaseOrder->isReceivable()) {
            return redirect()->route('warehouse.receive.index')
                ->with('error', "PO {$purchaseOrder->po_number} is {$purchaseOrder->statusLabel()}; there is nothing left to receive.");
        }

        $purchaseOrder->load(['supplier', 'items.item']);

        return view('warehouse.receive-show', [
            'po' => $purchaseOrder,
            'formKey' => (string) Str::uuid(),
        ]);
    }

    public function receiveStore(Request $request, PurchaseOrder $purchaseOrder, PurchaseOrderReceiver $receiver, LedgerSyncService $sync, LedgerSource $source): RedirectResponse
    {
        $data = $request->validate([
            'form_key' => ['required', 'string', 'max:64'],
            'supplier_dr_no' => ['required', 'string', 'max:60'],
            'received' => ['array'],
            'received.*' => ['nullable', 'integer'],
            'qty' => ['array'],
            'qty.*' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'comment' => ['nullable', 'string', 'max:500'],
            'scan_confirmed' => ['nullable', 'boolean'],
        ]);

        // Only ticked lines count.
        $ticked = array_map('intval', array_values($data['received'] ?? []));
        $quantities = [];
        foreach ($data['qty'] ?? [] as $lineId => $qty) {
            if (in_array((int) $lineId, $ticked, true)) {
                $quantities[(int) $lineId] = (float) $qty;
            }
        }

        /** @var User $user */
        $user = $request->user();

        try {
            $result = $receiver->receive($purchaseOrder, $user, $quantities, $data['comment'] ?? null, (bool) ($data['scan_confirmed'] ?? false), $data['form_key'], $data['supplier_dr_no']);
        } catch (RuntimeException $e) {
            return back()->withInput()->with('error', 'Nothing was saved: the Google Sheet could not be updated. '.$e->getMessage());
        }

        if ($result['duplicate']) {
            return redirect()->route('warehouse.dashboard')
                ->with('success', "This receipt for PO {$purchaseOrder->po_number} was already saved.");
        }

        $lines = $result['receipt']->lines()->count();
        $message = "Received {$lines} item".($lines === 1 ? '' : 's')." from PO {$purchaseOrder->po_number}. Added to the Google Sheet (Deliveries).";

        // Pull the new rows back so the stock count updates now.
        $run = $sync->run($source, SheetSyncRun::TRIGGER_MANUAL);
        if ($run->status === SheetSyncRun::STATUS_FAILED) {
            $message .= ' Stock on hand will update at the next sync (it runs again within a couple of minutes when the dashboard is open), or when an admin presses Sync now.';
        } else {
            $message .= ' Stock on hand is updated.';
        }

        return redirect()->route('warehouse.dashboard')->with('success', $message)->with('stock_changed', true);
    }
}
