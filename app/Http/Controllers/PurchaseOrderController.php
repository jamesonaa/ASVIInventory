<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Admin and Warehouse Staff: copy Purchase Orders into the system so the warehouse can receive against them.
 */
class PurchaseOrderController extends Controller
{
    public function index(Request $request): View
    {
        $status = (string) $request->query('status', '');

        $orders = PurchaseOrder::query()
            ->with('supplier')
            ->withCount('items')
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->latest('order_date')
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('purchase-orders.index', ['orders' => $orders, 'status' => $status]);
    }

    public function create(): View
    {
        return view('purchase-orders.create', [
            'suppliers' => Supplier::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'items' => Item::query()->where('is_active', true)->orderBy('sku')->get(['id', 'sku', 'name', 'unit']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['po_number' => strtoupper(trim((string) $request->input('po_number')))]);

        $data = $request->validate([
            'po_number' => ['required', 'string', 'max:60', 'regex:/^[A-Za-z0-9\-\/ #.]+$/', Rule::unique('purchase_orders', 'po_number')],
            'supplier_id' => ['required', 'integer', Rule::exists('suppliers', 'id')],
            'order_date' => ['required', 'date', 'before_or_equal:today'],
            'expected_date' => ['nullable', 'date', 'after_or_equal:order_date'],
            'notes' => ['nullable', 'string', 'max:500'],
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.item' => ['nullable', 'string', 'max:300'],
            'lines.*.qty' => ['nullable', 'numeric', 'gt:0', 'max:9999999'],
        ], [
            'po_number.unique' => 'This PO number is already in the system.',
            'order_date.before_or_equal' => 'The PO date cannot be in the future.',
        ]);

        $bySku = Item::query()->where('is_active', true)->get(['id', 'sku', 'name', 'unit'])->keyBy(fn (Item $i) => strtoupper($i->sku));
        $lines = [];
        $errors = [];
        foreach ($data['lines'] as $i => $line) {
            $text = trim((string) ($line['item'] ?? ''));
            if ($text === '' && empty($line['qty'])) {
                continue;
            }
            $sku = strtoupper(trim(explode('|', $text)[0]));
            $item = $bySku->get($sku);
            $n = $i + 1;
            if ($item === null) {
                $errors["lines.{$i}.item"] = "Line {$n}: pick an item from the list.";

                continue;
            }
            $qty = round((float) ($line['qty'] ?? 0), 2);
            if ($qty <= 0) {
                $errors["lines.{$i}.qty"] = "Line {$n}: enter the quantity ordered.";

                continue;
            }
            if (! Item::allowsDecimals($item->unit) && floor($qty) !== $qty) {
                $errors["lines.{$i}.qty"] = "Line {$n}: whole numbers only ({$item->unit}).";

                continue;
            }
            if (isset($lines[$item->id])) {
                $errors["lines.{$i}.item"] = "Line {$n}: {$item->sku} is already on this PO; add the quantities together.";

                continue;
            }
            $lines[$item->id] = $qty;
        }
        if ($errors === [] && $lines === []) {
            $errors['lines'] = 'Add at least one item.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $po = DB::transaction(function () use ($data, $lines, $request): PurchaseOrder {
            $po = PurchaseOrder::query()->create([
                'po_number' => strtoupper(trim($data['po_number'])),
                'supplier_id' => $data['supplier_id'],
                'order_date' => $data['order_date'],
                'expected_date' => $data['expected_date'] ?? null,
                'notes' => $data['notes'] ?? null,
                'status' => PurchaseOrder::STATUS_OPEN,
                'created_by' => $request->user()->id,
            ]);
            foreach ($lines as $itemId => $qty) {
                $po->items()->create(['item_id' => $itemId, 'quantity_ordered' => $qty]);
            }

            return $po;
        });

        return redirect()->route('purchase-orders.show', $po)->with('success', "PO {$po->po_number} saved. The warehouse can now receive it.");
    }

    public function show(PurchaseOrder $purchaseOrder): View
    {
        $purchaseOrder->load(['supplier', 'creator', 'items.item', 'receipts.receiver', 'receipts.lines.item']);

        return view('purchase-orders.show', ['po' => $purchaseOrder]);
    }

    public function cancel(PurchaseOrder $purchaseOrder): RedirectResponse
    {
        if (! $purchaseOrder->isReceivable()) {
            return back()->with('error', "PO {$purchaseOrder->po_number} is already {$purchaseOrder->statusLabel()}.");
        }

        $purchaseOrder->update(['status' => PurchaseOrder::STATUS_CANCELLED]);

        return back()->with('success', "PO {$purchaseOrder->po_number} cancelled. Anything already received stays in stock.");
    }
}
