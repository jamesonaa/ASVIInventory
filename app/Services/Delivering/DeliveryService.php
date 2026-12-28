<?php

namespace App\Services\Delivering;

use App\Models\Client;
use App\Models\Delivery;
use App\Models\Item;
use App\Models\JobOrder;
use App\Models\User;
use App\Services\JobOrders\JobOrderService;
use App\Services\Sheets\IssueWriter;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The Deliver flow:
 *  - plan(): one delivery per client; the items are set aside (reserved) so nobody else promises them.
 *  - planForJobOrder(): one delivery from the stock already set aside for a booked job order.
 *  - schedule(): put a delivery on the dispatch schedule (date, time, vehicle, driver).
 *  - dispatch(): the truck leaves. Rows go to the Google Sheet "Issued" tab, then stock goes down.
 *    If the sheet can't be written, nothing changes.
 *  - cancel(): the set-aside items become available again (or go back to their job order).
 */
class DeliveryService
{
    public function __construct(private readonly IssueWriter $writer, private readonly JobOrderService $jobOrders) {}

    /**
     * @param  array<int|string, array<int|string, float|int|string|null>>  $quantities  client_id => [item_id => qty]
     * @return Collection<int, Delivery>
     */
    public function plan(User $user, array $quantities, string $batchKey): Collection
    {
        $existing = Delivery::query()->where('batch_key', $batchKey)->get();
        if ($existing->isNotEmpty()) {
            return $existing;
        }

        // Clean the input: positive quantities only, grouped per client.
        $wanted = [];
        $perItem = [];
        foreach ($quantities as $clientId => $items) {
            foreach ((array) $items as $itemId => $raw) {
                $qty = round((float) $raw, 2);
                if ($qty > 0) {
                    $wanted[(int) $clientId][(int) $itemId] = $qty;
                    $perItem[(int) $itemId] = ($perItem[(int) $itemId] ?? 0) + $qty;
                }
            }
        }
        if ($wanted === []) {
            throw ValidationException::withMessages(['qty' => 'Enter a quantity for at least one item.']);
        }

        return DB::transaction(function () use ($user, $wanted, $perItem, $batchKey): Collection {
            $clients = Client::query()->whereIn('id', array_keys($wanted))->get()->keyBy('id');
            $items = Item::query()->whereIn('id', array_keys($perItem))->where('is_active', true)->lockForUpdate()->get()->keyBy('id');

            $errors = [];
            foreach (array_keys($wanted) as $clientId) {
                if (! $clients->has($clientId)) {
                    $errors[] = 'One of the clients no longer exists. Go back and pick the clients again.';
                }
            }
            foreach ($perItem as $itemId => $total) {
                /** @var Item|null $item */
                $item = $items->get($itemId);
                if ($item === null) {
                    $errors[] = 'One of the items is no longer active. Reload the page and try again.';

                    continue;
                }
                $name = $item->sku.' '.$item->name;
                if (! Item::allowsDecimals($item->unit)) {
                    foreach ($wanted as $lines) {
                        if (isset($lines[$itemId]) && floor($lines[$itemId]) !== $lines[$itemId]) {
                            $errors[] = "{$name}: whole numbers only ({$item->unit}).";

                            continue 2;
                        }
                    }
                }
                if ($total > $item->available_stock) {
                    $errors[] = "{$name}: only ".Item::formatQuantity($item->available_stock, $item->unit)." {$item->unit} available, but ".Item::formatQuantity($total, $item->unit).' entered.';
                }
            }
            if ($errors !== []) {
                throw ValidationException::withMessages(['qty' => array_values(array_unique($errors))]);
            }

            $created = collect();
            foreach ($wanted as $clientId => $lines) {
                $delivery = Delivery::query()->create([
                    'delivery_no' => Delivery::nextNumber(),
                    'client_id' => $clientId,
                    'status' => Delivery::STATUS_PENDING,
                    'batch_key' => $batchKey,
                    'created_by' => $user->id,
                ]);
                foreach ($lines as $itemId => $qty) {
                    $delivery->items()->create(['item_id' => $itemId, 'quantity' => $qty]);
                }
                $created->push($delivery);
            }

            foreach ($perItem as $itemId => $total) {
                $item = $items->get($itemId);
                $item->reserved_stock = round((float) $item->reserved_stock + $total, 2);
                $item->save();
            }

            return $created;
        }, attempts: 3);
    }

    /** @param  array<int|string, float|int|string|null>  $quantities  item_id => qty, up to what is set aside for the job order */
    public function planForJobOrder(User $user, JobOrder $jobOrder, array $quantities, string $batchKey): Delivery
    {
        return DB::transaction(function () use ($user, $jobOrder, $quantities, $batchKey): Delivery {
            $jobOrder = $this->jobOrders->lock($jobOrder);
            $existing = Delivery::query()->where('batch_key', $batchKey)->first();
            if ($existing !== null) {
                return $existing;
            }
            if ($jobOrder->status !== JobOrder::STATUS_BOOKED) {
                throw ValidationException::withMessages(['qty' => "{$jobOrder->job_order_no} is not booked."]);
            }

            $materials = $jobOrder->materials()->whereNotNull('item_id')->keyBy('item_id');
            $wanted = [];
            $errors = [];
            foreach ($quantities as $itemId => $raw) {
                $qty = round((float) $raw, 2);
                if ($qty <= 0) {
                    continue;
                }
                $material = $materials->get((int) $itemId);
                if ($material === null) {
                    $errors[] = 'One of the items is not on this job order any more. Reload the page.';
                } elseif (! Item::allowsDecimals($material->unit) && floor($qty) !== $qty) {
                    $errors[] = "{$material->description}: whole numbers only ({$material->unit}).";
                } elseif ($qty > $material->reserved) {
                    $errors[] = "{$material->description}: only ".Item::formatQuantity($material->reserved, $material->unit)." {$material->unit} set aside for this job order.";
                } else {
                    $wanted[(int) $itemId] = $qty;
                }
            }
            if ($errors === [] && $wanted === []) {
                $errors[] = 'Enter a quantity for at least one item.';
            }
            if ($errors !== []) {
                throw ValidationException::withMessages(['qty' => $errors]);
            }

            $delivery = Delivery::query()->create([
                'delivery_no' => Delivery::nextNumber(),
                'client_id' => $jobOrder->client_id,
                'job_order_id' => $jobOrder->id,
                'status' => Delivery::STATUS_PENDING,
                'batch_key' => $batchKey,
                'created_by' => $user->id,
            ]);
            foreach ($wanted as $itemId => $qty) {
                $delivery->items()->create(['item_id' => $itemId, 'quantity' => $qty]);
            }
            $this->jobOrders->moveToDelivery($jobOrder, $wanted);

            return $delivery;
        }, attempts: 3);
    }

    /** @param array{dispatch_date:string,dispatch_time:?string,vehicle:?string,driver:?string,notes:?string} $data */
    public function schedule(Delivery $delivery, array $data): Delivery
    {
        if (! $delivery->isOpen()) {
            throw ValidationException::withMessages(['dispatch_date' => "Delivery {$delivery->delivery_no} is already {$delivery->statusLabel()}."]);
        }

        $delivery->fill([
            'dispatch_date' => $data['dispatch_date'],
            'dispatch_time' => $data['dispatch_time'] ?: null,
            'vehicle' => $this->clean($data['vehicle'] ?? null),
            'driver' => $this->clean($data['driver'] ?? null),
            'notes' => $this->clean($data['notes'] ?? null),
            'status' => Delivery::STATUS_SCHEDULED,
        ])->save();

        return $delivery;
    }

    public function dispatch(Delivery $delivery, User $user): Delivery
    {
        return DB::transaction(function () use ($delivery, $user): Delivery {
            /** @var Delivery $delivery */
            $delivery = Delivery::query()->whereKey($delivery->id)->lockForUpdate()->firstOrFail();
            if ($delivery->status === Delivery::STATUS_DISPATCHED) {
                return $delivery; // pressed twice
            }
            if ($delivery->status !== Delivery::STATUS_SCHEDULED) {
                throw ValidationException::withMessages(['delivery' => "Delivery {$delivery->delivery_no} must be on the schedule before it can be dispatched."]);
            }

            $delivery->load(['client', 'items', 'jobOrder.project']);
            $items = Item::withTrashed()->whereIn('id', $delivery->items->pluck('item_id'))->lockForUpdate()->get()->keyBy('id');

            $errors = [];
            foreach ($delivery->items as $line) {
                $item = $items->get($line->item_id);
                if ((float) $line->quantity > (float) $item->current_stock) {
                    $errors[] = "{$item->sku} {$item->name}: only ".Item::formatQuantity($item->current_stock, $item->unit)." {$item->unit} on hand now.";
                }
            }
            if ($errors !== []) {
                throw ValidationException::withMessages(['delivery' => $errors]);
            }

            $today = now()->toDateString();
            $remarks = trim('Delivery '.$delivery->delivery_no
                .($delivery->vehicle ? ' - vehicle '.$delivery->vehicle : '')
                .($delivery->driver ? ' - driver '.$delivery->driver : '')
                .($delivery->notes ? ' - '.$delivery->notes : ''));

            $range = $this->writer->append($delivery->items->map(fn ($line) => [
                'date' => $today,
                'item_label' => $items->get($line->item_id)->sku.' | '.$items->get($line->item_id)->name,
                'quantity' => (float) $line->quantity,
                'project' => $delivery->jobOrder?->project?->name ?? $delivery->client->name,
                'reference' => $delivery->delivery_no,
                'issued_to' => $delivery->driver ?: $user->name,
                'remarks' => $remarks,
            ])->values()->all());

            // Stock goes down now; the sheet sync that follows confirms the same figure.
            foreach ($delivery->items as $line) {
                $item = $items->get($line->item_id);
                $qty = (float) $line->quantity;
                $item->reserved_stock = max(0, round((float) $item->reserved_stock - $qty, 2));
                $item->current_stock = round((float) $item->current_stock - $qty, 2);
                $item->save();
            }

            $delivery->fill([
                'status' => Delivery::STATUS_DISPATCHED,
                'dispatched_by' => $user->id,
                'dispatched_at' => now(),
                'sheet_range' => $range,
            ])->save();

            return $delivery;
        });
    }

    public function cancel(Delivery $delivery, User $user): Delivery
    {
        return DB::transaction(function () use ($delivery, $user): Delivery {
            if ($delivery->jobOrder !== null) {
                $this->jobOrders->lock($delivery->jobOrder);
            }
            /** @var Delivery $delivery */
            $delivery = Delivery::query()->whereKey($delivery->id)->lockForUpdate()->firstOrFail();
            if (! $delivery->isOpen()) {
                throw ValidationException::withMessages(['delivery' => "Delivery {$delivery->delivery_no} is already {$delivery->statusLabel()}."]);
            }

            $delivery->load('items');
            if ($delivery->jobOrder !== null) {
                $this->jobOrders->returnFromDelivery($delivery);
            } else {
                $items = Item::withTrashed()->whereIn('id', $delivery->items->pluck('item_id'))->lockForUpdate()->get()->keyBy('id');
                foreach ($delivery->items as $line) {
                    $item = $items->get($line->item_id);
                    $item->reserved_stock = max(0, round((float) $item->reserved_stock - (float) $line->quantity, 2));
                    $item->save();
                }
            }

            $delivery->fill([
                'status' => Delivery::STATUS_CANCELLED,
                'cancelled_by' => $user->id,
                'cancelled_at' => now(),
            ])->save();

            return $delivery;
        });
    }

    private function clean(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }
}
