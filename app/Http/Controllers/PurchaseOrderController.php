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
            'suppliers' => Supplier::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'contact_person', 'phone', 'address']),
            'items' => Item::query()->where('is_active', true)->orderBy('sku')->get(['id', 'sku', 'name', 'unit']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['po_number' => strtoupper(trim((string) $request->input('po_number')))]);

        $text = ['required', 'string', 'max:255'];
        $data = $request->validate([
            // Tracking details (form ASVI-PO-01)
            'po_number' => ['required', 'string', 'max:60', 'regex:/^[A-Za-z0-9\-\/ #.]+$/', Rule::unique('purchase_orders', 'po_number')],
            'job_order_no' => ['required', 'string', 'max:60'],
            'pr_no' => ['nullable', 'string', 'max:60'],
            'order_date' => ['required', 'date', 'before_or_equal:today'],
            'supplier_id' => ['required', 'integer', Rule::exists('suppliers', 'id')],
            'supplier_contact_person' => ['required', 'string', 'max:120'],
            'supplier_contact_mobile' => ['required', 'string', 'max:40', 'regex:/^[0-9+()\-\s\/]{7,40}$/'],
            'supplier_address' => $text,
            'quotation_no' => ['nullable', 'string', 'max:60'],
            'quotation_date' => ['nullable', 'date', 'before_or_equal:order_date'],
            'deliver_to' => $text,
            'expected_date' => ['required', 'date', 'after_or_equal:order_date'],
            'payment_terms' => ['required', 'string', 'max:100'],
            'cheque_no' => ['nullable', 'string', 'max:60'],
            'cheque_date' => ['nullable', 'date', 'required_with:cheque_no'],
            'site_contact' => ['required', 'string', 'max:150'],
            'approved_by_name' => ['required', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
            'lines' => ['required', 'array', 'min:1', 'max:100'],
            'lines.*.item' => ['nullable', 'string', 'max:300'],
            'lines.*.qty' => ['nullable', 'numeric', 'gt:0', 'max:9999999'],
            'lines.*.price' => ['nullable', 'numeric', 'gt:0', 'max:999999999'],
        ], [
            'po_number.unique' => 'This PO number is already in the system.',
            'order_date.before_or_equal' => 'The date issued cannot be in the future.',
            'expected_date.required' => 'Enter the agreed delivery date.',
            'expected_date.after_or_equal' => 'The agreed delivery date cannot be before the date issued.',
            'quotation_date.before_or_equal' => 'The quotation date cannot be after the date issued.',
            'cheque_date.required_with' => 'Enter the cheque date for this cheque number.',
            'supplier_contact_mobile.regex' => 'Enter a valid mobile number (digits, spaces, + and - only).',
            'approved_by_name.required' => 'Enter who approved this PO (President).',
        ], [
            'job_order_no' => 'Job Order No.',
            'order_date' => 'date issued',
            'supplier_contact_person' => 'supplier contact person',
            'supplier_contact_mobile' => 'supplier mobile no.',
            'deliver_to' => 'deliver to (final delivery site)',
            'site_contact' => 'site contact (technical team)',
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
            $price = $line['price'] ?? null;
            if ($price === null || $price === '' || (float) $price <= 0) {
                $errors["lines.{$i}.price"] = "Line {$n}: enter the unit price (PHP).";

                continue;
            }
            $lines[$item->id] = ['qty' => $qty, 'price' => round((float) $price, 2)];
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
                'job_order_no' => strtoupper(trim($data['job_order_no'])),
                'pr_no' => $this->clean($data['pr_no'] ?? null),
                'supplier_id' => $data['supplier_id'],
                'supplier_contact_person' => trim($data['supplier_contact_person']),
                'supplier_contact_mobile' => trim($data['supplier_contact_mobile']),
                'supplier_address' => trim($data['supplier_address']),
                'quotation_no' => $this->clean($data['quotation_no'] ?? null),
                'quotation_date' => $data['quotation_date'] ?? null,
                'deliver_to' => trim($data['deliver_to']),
                'order_date' => $data['order_date'],
                'expected_date' => $data['expected_date'],
                'payment_terms' => trim($data['payment_terms']),
                'cheque_no' => $this->clean($data['cheque_no'] ?? null),
                'cheque_date' => $data['cheque_date'] ?? null,
                'site_contact' => trim($data['site_contact']),
                'approved_by_name' => trim($data['approved_by_name']),
                'notes' => $this->clean($data['notes'] ?? null),
                'status' => PurchaseOrder::STATUS_OPEN,
                'created_by' => $request->user()->id,
            ]);
            foreach ($lines as $itemId => $line) {
                $po->items()->create(['item_id' => $itemId, 'quantity_ordered' => $line['qty'], 'unit_price' => $line['price']]);
            }

            return $po;
        });

        return redirect()->route('purchase-orders.show', $po)->with('success', "PO {$po->po_number} saved. The warehouse can now receive it.");
    }

    public function show(PurchaseOrder $purchaseOrder): View
    {
        $purchaseOrder->load(['supplier', 'creator', 'items.item', 'receipts' => fn ($q) => $q->orderBy('received_date')->orderBy('id'), 'receipts.receiver', 'receipts.lines.item']);

        return view('purchase-orders.show', ['po' => $purchaseOrder]);
    }

    /** Printable copy laid out like form ASVI-PO-01, with the receiving record filled in from the system. */
    public function print(PurchaseOrder $purchaseOrder): View
    {
        $purchaseOrder->load(['supplier', 'creator', 'items.item', 'receipts' => fn ($q) => $q->orderBy('received_date')->orderBy('id'), 'receipts.receiver', 'receipts.lines']);

        return view('purchase-orders.print', ['po' => $purchaseOrder]);
    }

    private function clean(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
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
