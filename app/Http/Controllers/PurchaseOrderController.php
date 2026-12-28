<?php

namespace App\Http\Controllers;

use App\Models\Item;
use App\Models\PurchaseOrder;
use App\Models\Rfq;
use App\Models\RfqLine;
use App\Models\Supplier;
use App\Services\Bom\BomMatcher;
use App\Services\Purchasing\PoDocumentReader;
use App\Services\Purchasing\PoScanException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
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

    public function create(Request $request, PoDocumentReader $reader): View
    {
        return view('purchase-orders.create', [
            'prefill' => $this->fromQuotation($request),
            'seesPrices' => $request->user()->seesSupplierPrices(),
            'scanEnabled' => $reader->isConfigured(),
            'suppliers' => Supplier::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'contact_person', 'phone', 'address']),
            'items' => Item::query()->where('is_active', true)->orderBy('sku')->get(['id', 'sku', 'name', 'unit']),
        ]);
    }

    /** Form values taken from a supplier's quotation (?rfq=), for the accounts that work with RFQs. */
    private function fromQuotation(Request $request): array
    {
        $rfq = $request->user()->canUse('rfqs')
            ? Rfq::query()->with(['supplier', 'jobOrder', 'lines.item', 'lines.rfq'])->where('status', Rfq::STATUS_REPLIED)->find($request->integer('rfq'))
            : null;
        if ($rfq === null) {
            return [];
        }

        $materials = $rfq->jobOrder->materials();

        return [
            'rfq_id' => $rfq->id,
            'rfq_no' => $rfq->rfq_no,
            'job_order_no' => $rfq->jobOrder->job_order_no,
            'supplier_id' => $rfq->supplier_id,
            'supplier_contact_person' => $rfq->supplier->contact_person,
            'supplier_contact_mobile' => $rfq->supplier->phone,
            'supplier_address' => $rfq->supplier->address,
            'quotation_no' => $rfq->quote_no,
            'quotation_date' => $rfq->quote_date?->toDateString(),
            'deliver_to' => $rfq->jobOrder->site_address,
            // Quoted, in the catalog, and not on another PO yet. The price is what is really paid: VAT included.
            'lines' => $rfq->lines
                ->filter(fn (RfqLine $l) => $l->unit_price !== null && $l->item !== null && ($materials->get($l->line_key)?->to_order ?? 0) > 0)
                ->map(fn (RfqLine $l) => [
                    'item' => "{$l->item->sku} | {$l->item->name}",
                    'qty' => (string) (float) min((float) $l->quantity, $materials->get($l->line_key)->to_order),
                    'price' => $request->user()->seesSupplierPrices() ? number_format($l->unitPriceVatInc(), 2, '.', '') : '',
                ])->values()->all(),
            'not_in_catalog' => $rfq->lines->filter(fn (RfqLine $l) => $l->unit_price !== null && $l->item === null)->pluck('description')->all(),
        ];
    }

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['po_number' => strtoupper(trim((string) $request->input('po_number')))]);

        $text = ['required', 'string', 'max:255'];
        $data = $request->validate([
            // Tracking details (form ASVI-PO-01)
            'po_number' => ['required', 'string', 'max:60', 'regex:/^[A-Za-z0-9\-\/ #.]+$/', Rule::unique('purchase_orders', 'po_number')],
            'job_order_no' => ['required', 'string', 'max:60'],
            'rfq_id' => ['nullable', 'integer', Rule::exists('rfqs', 'id')->where('supplier_id', $request->input('supplier_id'))],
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
            'rfq_id.exists' => 'The supplier is not the one who gave this quotation. Start a new PO from the other quotation.',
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

        $seesPrices = $request->user()->seesSupplierPrices();
        // Without price access the price comes from the quotation, or is added later by someone who has it.
        $quoted = $seesPrices || empty($data['rfq_id']) ? collect() : RfqLine::query()->with('rfq')->where('rfq_id', $data['rfq_id'])
            ->whereNotNull('unit_price')->whereNotNull('item_id')->whereHas('rfq', fn ($q) => $q->where('status', Rfq::STATUS_REPLIED))->get()->keyBy('item_id');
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
            $price = $seesPrices ? ($line['price'] ?? null) : $quoted->get($item->id)?->unitPriceVatInc();
            if ($seesPrices && ($price === null || $price === '' || (float) $price <= 0)) {
                $errors["lines.{$i}.price"] = "Line {$n}: enter the unit price (PHP).";

                continue;
            }
            $lines[$item->id] = ['qty' => $qty, 'price' => $price === null ? null : round((float) $price, 2)];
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
                'rfq_id' => $data['rfq_id'] ?? null,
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

        return view('purchase-orders.show', ['po' => $purchaseOrder, 'seesPrices' => auth()->user()->seesSupplierPrices()]);
    }

    /**
     * Read a photo or PDF of a PO and return the details for the New PO form to fill in.
     * Nothing is saved: staff check the filled form and press Save themselves.
     */
    public function scan(Request $request, PoDocumentReader $reader, BomMatcher $matcher): JsonResponse
    {
        $request->validate([
            'document' => ['required', 'file', 'max:15360', 'mimetypes:image/jpeg,image/png,image/webp,image/gif,image/heic,image/heif,application/pdf'],
        ], [
            'document.mimetypes' => 'Use a photo (JPG, PNG) or a PDF.',
            'document.max' => 'The file is too big (15 MB max).',
        ]);

        @set_time_limit(180);

        try {
            [$bytes, $mime] = $this->prepareDocument($request->file('document'));
            $items = Item::query()->where('is_active', true)->orderBy('sku')->get(['id', 'sku', 'name', 'unit']);
            $catalog = $items->map(fn (Item $i) => "{$i->sku} | {$i->name} | {$i->unit}")->implode("\n");
            $raw = $reader->read($bytes, $mime, $catalog);
        } catch (PoScanException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $values = $this->toFormValues($raw, $items, $matcher);
        if ($values['fields'] === [] && $values['lines'] === [] && blank($raw['supplier_name'] ?? null)) {
            // A blank, dark or blurred picture: say so instead of "filled 0 fields".
            $why = $values['notes'] === [] ? '' : ' ('.rtrim($values['notes'][0], '.').'.)';

            return response()->json(['message' => 'Nothing could be read from this file'.$why.' Take the photo again in good light with the whole PO in the frame, or upload the PDF.'], 422);
        }

        if (! $request->user()->seesSupplierPrices()) {
            // Notes can repeat an amount from the paper, so any note about money goes too.
            $values['lines'] = array_map(fn (array $l) => ['price' => null] + $l, $values['lines']);
            $values['notes'] = array_values(array_filter($values['notes'], fn (string $note) => ! preg_match('/\b(prices?|amounts?|totals?|php|pesos?|vat)\b|₱|\d[\d,]*\.\d{2}\b/iu', $note)));
        }

        return response()->json($values);
    }

    /** @return array{0: string, 1: string} file bytes and MIME type, phone photos shrunk to a readable size */
    private function prepareDocument(UploadedFile $file): array
    {
        $mime = (string) $file->getMimeType();
        $bytes = (string) file_get_contents($file->getRealPath());
        if ($mime === 'application/pdf') {
            return [$bytes, $mime];
        }
        if (in_array($mime, ['image/heic', 'image/heif'], true)) {
            throw new PoScanException('iPhone HEIC photos are not supported here. In the camera settings choose "Most Compatible", or take the photo with the Take photo button.');
        }

        if (@getimagesizefromstring($bytes) === false) {
            throw new PoScanException('This file is not a photo that can be opened. Take the photo again, or upload a JPG, PNG or PDF.');
        }

        // Large phone photos: scale the long side down to 2000 px (plenty to read a PO, and keeps the upload small).
        if (function_exists('imagecreatefromstring') && (strlen($bytes) > 3_500_000 || max(@getimagesizefromstring($bytes) ?: [0, 0]) > 2400)) {
            $img = @imagecreatefromstring($bytes);
            if ($img !== false) {
                $w = imagesx($img);
                $h = imagesy($img);
                $scale = min(1, 2000 / max($w, $h));
                $out = imagescale($img, max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale)));
                ob_start();
                imagejpeg($out ?: $img, null, 85);
                $bytes = (string) ob_get_clean();
                $mime = 'image/jpeg';
            }
        }
        if (strlen($bytes) > 5_000_000) {
            throw new PoScanException('The photo is too large to read. Take it again a little further away, or upload a PDF.');
        }

        return [$bytes, $mime];
    }

    /**
     * Turn what was read into form values: dates checked, supplier matched to the supplier list,
     * item codes checked against the Item List. Anything doubtful goes into the notes.
     *
     * @param  Collection<int, Item>  $items
     */
    private function toFormValues(array $raw, $items, ?BomMatcher $matcher = null): array
    {
        $text = fn ($v, int $max = 255) => is_string($v) && trim($v) !== '' ? mb_substr(trim(preg_replace('/\s+/', ' ', $v)), 0, $max) : null;
        $date = function ($v) {
            if (! is_string($v) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
                return null;
            }
            try {
                return Carbon::createFromFormat('Y-m-d', $v)->toDateString() === $v ? $v : null;
            } catch (\Throwable) {
                return null;
            }
        };

        $notes = [];
        $fields = [
            'po_number' => $text($raw['po_number'] ?? null, 60),
            'job_order_no' => $text($raw['job_order_no'] ?? null, 60),
            'pr_no' => $text($raw['pr_no'] ?? null, 60),
            'order_date' => $date($raw['order_date'] ?? null),
            'supplier_contact_person' => $text($raw['supplier_contact_person'] ?? null, 120),
            'supplier_contact_mobile' => $text($raw['supplier_contact_mobile'] ?? null, 40),
            'supplier_address' => $text($raw['supplier_address'] ?? null),
            'quotation_no' => $text($raw['quotation_no'] ?? null, 60),
            'quotation_date' => $date($raw['quotation_date'] ?? null),
            'deliver_to' => $text($raw['deliver_to'] ?? null),
            'expected_date' => $date($raw['expected_date'] ?? null),
            'payment_terms' => $text($raw['payment_terms'] ?? null, 100),
            'cheque_no' => $text($raw['cheque_no'] ?? null, 60),
            'cheque_date' => $date($raw['cheque_date'] ?? null),
            'site_contact' => $text($raw['site_contact'] ?? null, 150),
            'approved_by_name' => $text($raw['approved_by_name'] ?? null, 120),
            'supplier_id' => null,
        ];
        if ($fields['order_date'] !== null && $fields['order_date'] > now()->toDateString()) {
            $notes[] = 'The date issued on the document is in the future; please check it.';
        }

        $supplierName = $text($raw['supplier_name'] ?? null);
        if ($supplierName !== null) {
            $needle = mb_strtolower(preg_replace('/[^a-z0-9]+/i', '', $supplierName));
            $match = Supplier::query()->where('is_active', true)->get(['id', 'name'])->first(function (Supplier $s) use ($needle) {
                $name = mb_strtolower(preg_replace('/[^a-z0-9]+/i', '', $s->name));

                return $name !== '' && $needle !== '' && (str_contains($name, $needle) || str_contains($needle, $name));
            });
            if ($match) {
                $fields['supplier_id'] = $match->id;
            } else {
                $notes[] = "Supplier \"{$supplierName}\" is not in the supplier list. Ask the admin to add it, then pick it.";
            }
        }

        $byCode = $items->keyBy(fn (Item $i) => strtoupper($i->sku));
        $lines = [];
        foreach (array_slice((array) ($raw['lines'] ?? []), 0, 100) as $line) {
            if (! is_array($line)) {
                continue;
            }
            $code = strtoupper(trim((string) ($line['item_code'] ?? '')));
            $item = $code !== '' ? $byCode->get($code) : null;
            $desc = $text($line['description'] ?? null, 200) ?? 'item';
            if ($item === null && $matcher !== null && $desc !== 'item') {
                // The reader found no code: try the same name matching as BOM Check (and its remembered matches).
                $guess = $matcher->match($desc);
                $item = $guess['item_id'] ? $items->firstWhere('id', $guess['item_id']) : null;
                if ($item !== null) {
                    $notes[] = "Check the item for \"{$desc}\": matched by name to {$item->sku}.";
                }
            }
            if ($item === null) {
                $notes[] = "Pick the item for \"{$desc}\": no clear match in the Item List.";
            }
            $qty = is_numeric($line['quantity'] ?? null) && $line['quantity'] > 0 ? round((float) $line['quantity'], 2) : null;
            $price = is_numeric($line['unit_price'] ?? null) && $line['unit_price'] > 0 ? round((float) $line['unit_price'], 2) : null;
            $lines[] = [
                'item' => $item ? "{$item->sku} | {$item->name}" : '',
                'read_as' => $desc,
                'qty' => $qty,
                'price' => $price,
            ];
        }

        $total = is_numeric($raw['total_amount'] ?? null) ? round((float) $raw['total_amount'], 2) : null;
        $sum = round(array_sum(array_map(fn ($l) => (float) $l['qty'] * (float) $l['price'], $lines)), 2);
        if ($total !== null && $lines !== [] && abs($total - $sum) > 1) {
            $notes[] = 'The total on the document (PHP '.number_format($total, 2).') does not match the item lines (PHP '.number_format($sum, 2).'). Check the quantities and prices.';
        }
        if (is_string($raw['notes_for_checker'] ?? null) && trim($raw['notes_for_checker']) !== '') {
            $notes[] = mb_substr(trim($raw['notes_for_checker']), 0, 600);
        }

        return [
            'fields' => array_filter($fields, fn ($v) => $v !== null),
            'lines' => $lines,
            'notes' => array_values(array_unique($notes)),
        ];
    }

    /** Printable copy laid out like form ASVI-PO-01, with the receiving record filled in from the system. */
    public function print(PurchaseOrder $purchaseOrder): View
    {
        $purchaseOrder->load(['supplier', 'creator', 'items.item', 'receipts' => fn ($q) => $q->orderBy('received_date')->orderBy('id'), 'receipts.receiver', 'receipts.lines']);

        return view('purchase-orders.print', ['po' => $purchaseOrder, 'seesPrices' => auth()->user()->seesSupplierPrices()]);
    }

    /** Add the prices to a PO that was entered by someone who does not see them. */
    public function prices(Request $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        $data = $request->validate(['prices' => ['required', 'array'], 'prices.*' => ['nullable', 'numeric', 'gt:0', 'max:999999999']]);
        foreach ($purchaseOrder->items()->whereNull('unit_price')->get() as $line) {
            if (isset($data['prices'][$line->id])) {
                $line->update(['unit_price' => round((float) $data['prices'][$line->id], 2)]);
            }
        }

        return redirect()->route('purchase-orders.show', $purchaseOrder)->with('success', 'The prices are saved.');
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
