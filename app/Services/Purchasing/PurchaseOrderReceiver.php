<?php

namespace App\Services\Purchasing;

use App\Models\Item;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\PurchaseOrderReceipt;
use App\Models\User;
use App\Services\Sheets\DeliveryWriter;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Posts what warehouse staff ticked on a Purchase Order:
 * checks the quantities, writes the rows to the Google Sheet "Deliveries" tab,
 * then records the receipt and updates the PO. If the sheet can't be written, nothing is saved.
 */
class PurchaseOrderReceiver
{
    public function __construct(private readonly DeliveryWriter $writer) {}

    /**
     * @param  array<int|string, float|int|string>  $quantities  purchase_order_item_id => qty received now
     * @return array{receipt: PurchaseOrderReceipt, duplicate: bool}
     */
    public function receive(PurchaseOrder $po, User $user, array $quantities, ?string $comment, bool $scanConfirmed, string $idempotencyKey): array
    {
        $existing = PurchaseOrderReceipt::query()->where('idempotency_key', $idempotencyKey)->first();
        if ($existing !== null) {
            return ['receipt' => $existing, 'duplicate' => true];
        }

        return DB::transaction(function () use ($po, $user, $quantities, $comment, $scanConfirmed, $idempotencyKey): array {
            /** @var PurchaseOrder $po */
            $po = PurchaseOrder::query()->whereKey($po->id)->lockForUpdate()->firstOrFail();
            if (! $po->isReceivable()) {
                throw ValidationException::withMessages(['lines' => "PO {$po->po_number} is {$po->statusLabel()}; there is nothing left to receive."]);
            }

            $lines = $po->items()->with('item')->lockForUpdate()->get()->keyBy('id');
            $picked = [];
            $errors = [];

            foreach ($quantities as $lineId => $raw) {
                $qty = round((float) $raw, 2);
                if ($qty <= 0) {
                    continue;
                }
                /** @var PurchaseOrderItem|null $line */
                $line = $lines->get((int) $lineId);
                if ($line === null) {
                    $errors[] = 'One of the items is not on this PO. Reload the page and try again.';

                    continue;
                }
                $name = $line->item->sku.' '.$line->item->name;
                if (! Item::allowsDecimals($line->item->unit) && floor($qty) !== $qty) {
                    $errors[] = "{$name}: whole numbers only ({$line->item->unit}).";

                    continue;
                }
                if ($qty > $line->remaining()) {
                    $errors[] = "{$name}: only ".Item::formatQuantity($line->remaining(), $line->item->unit)." {$line->item->unit} left to receive on this PO.";

                    continue;
                }
                $picked[] = [$line, $qty];
            }

            if ($errors !== []) {
                throw ValidationException::withMessages(['lines' => $errors]);
            }
            if ($picked === []) {
                throw ValidationException::withMessages(['lines' => 'Tick at least one item and enter the quantity received.']);
            }

            $today = now()->toDateString();
            $comment = $comment !== null && trim($comment) !== '' ? trim($comment) : null;
            $remarks = trim('Received from PO '.$po->po_number.($comment ? ' - '.$comment : ''));

            $range = $this->writer->append(array_map(fn ($p) => [
                'date' => $today,
                'item_label' => $p[0]->item->sku.' | '.$p[0]->item->name,
                'quantity' => $p[1],
                'supplier' => $po->supplier?->name,
                'reference' => 'PO '.$po->po_number,
                'received_by' => $user->name,
                'remarks' => $remarks,
            ], $picked));

            $receipt = PurchaseOrderReceipt::query()->create([
                'purchase_order_id' => $po->id,
                'received_by' => $user->id,
                'received_date' => $today,
                'comment' => $comment,
                'scan_confirmed' => $scanConfirmed,
                'idempotency_key' => $idempotencyKey,
                'sheet_range' => $range,
            ]);

            foreach ($picked as [$line, $qty]) {
                $receipt->lines()->create([
                    'purchase_order_item_id' => $line->id,
                    'item_id' => $line->item_id,
                    'quantity' => $qty,
                ]);
                $line->quantity_received = round((float) $line->quantity_received + $qty, 2);
                $line->save();
            }

            $po->refreshStatus();

            return ['receipt' => $receipt, 'duplicate' => false];
        });
    }
}
