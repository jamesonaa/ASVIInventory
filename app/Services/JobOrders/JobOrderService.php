<?php

namespace App\Services\JobOrders;

use App\Models\Client;
use App\Models\Delivery;
use App\Models\Item;
use App\Models\JobOrder;
use App\Models\JobOrderLine;
use App\Models\Project;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Services\Bom\BomComparison;
use App\Services\Pricelist\Pricelist;
use App\Services\Rfq\RfqDrafter;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The life of a job order:
 *  - save(): the project owner writes the client details and the approved BOQ.
 *  - handOver(): locks the BOQ, sets in-stock items aside and drafts RFQs for the rest.
 *  - sendBack() / cancel(): releases what was set aside.
 *  - book(): the secretary links the client profile and the project.
 *  - revise(): a new BOQ revision after handover, with a reason; stock and RFQ drafts follow it.
 *
 * Every change to stock held for a job order locks the job order first, then the items, so two people
 * can never be promised the same stock. "Set aside" is part of items.reserved_stock.
 */
class JobOrderService
{
    public function __construct(private readonly RfqDrafter $rfqs, private readonly BomComparison $units) {}

    /**
     * Create a draft, or change one that was not handed over yet.
     *
     * @param  array<string, mixed>  $details
     * @param  list<array{section: ?string, item_id: ?int, description: string, unit: string, quantity: float}>  $lines
     * @param  list<string>  $autoNumbers  job_order_no and/or project_no, when a new job order just takes the next free one
     */
    public function save(?JobOrder $jobOrder, User $user, array $details, array $lines, array $autoNumbers = []): JobOrder
    {
        return DB::transaction(function () use ($jobOrder, $user, $details, $lines, $autoNumbers): JobOrder {
            if ($jobOrder === null) {
                foreach ($autoNumbers as $field) {
                    $details[$field] = $field === 'project_no' ? JobOrder::nextProjectNo(true) : JobOrder::nextJobOrderNo(true);
                }
                $jobOrder = new JobOrder(['owner_id' => $user->id, 'status' => JobOrder::STATUS_DRAFT]);
            } else {
                $jobOrder = $this->lock($jobOrder);
                if (! $jobOrder->isEditable()) {
                    $this->fail("{$jobOrder->job_order_no} was already handed over. Use Revise BOQ to change it.");
                }
            }

            $jobOrder->fill($details)->save();
            $this->replaceLines($jobOrder, $lines);

            return $jobOrder;
        }, attempts: 3);
    }

    public function handOver(JobOrder $jobOrder): JobOrder
    {
        return DB::transaction(function () use ($jobOrder): JobOrder {
            $jobOrder = $this->lock($jobOrder);
            if ($jobOrder->isActive()) {
                return $jobOrder; // pressed twice
            }
            if (! $jobOrder->isEditable()) {
                $this->fail("{$jobOrder->job_order_no} is {$jobOrder->statusLabel()} and cannot be handed over.");
            }
            if ($jobOrder->conforme_path === null) {
                $this->fail("Attach the client's signed CONFORME first.");
            }
            if (! $jobOrder->lines()->exists()) {
                $this->fail('Add at least one BOQ item first.');
            }

            $jobOrder->fill(['status' => JobOrder::STATUS_HANDED_OVER, 'handed_over_at' => now(), 'return_reason' => null])->save();
            $this->linkByTitle($jobOrder);
            $this->allocate($jobOrder);
            $this->rfqs->refresh($jobOrder);

            return $jobOrder;
        }, attempts: 3);
    }

    public function sendBack(JobOrder $jobOrder, User $user, string $reason): JobOrder
    {
        return DB::transaction(function () use ($jobOrder, $user, $reason): JobOrder {
            $jobOrder = $this->lock($jobOrder);
            if ($jobOrder->status !== JobOrder::STATUS_HANDED_OVER) {
                $this->fail("{$jobOrder->job_order_no} is {$jobOrder->statusLabel()} and cannot be returned.");
            }

            $jobOrder->fill([
                'status' => JobOrder::STATUS_RETURNED, 'returned_by' => $user->id, 'returned_at' => now(), 'return_reason' => $reason,
            ])->save();
            $this->allocate($jobOrder);
            $this->rfqs->refresh($jobOrder);

            return $jobOrder;
        });
    }

    public function cancel(JobOrder $jobOrder, User $user, string $reason): JobOrder
    {
        return DB::transaction(function () use ($jobOrder, $user, $reason): JobOrder {
            $jobOrder = $this->lock($jobOrder);
            if ($jobOrder->status === JobOrder::STATUS_CANCELLED) {
                return $jobOrder;
            }
            $open = $jobOrder->deliveries()->outgoing()->pluck('delivery_no');
            if ($open->isNotEmpty()) {
                $this->fail('Cancel the waiting deliveries of this job order first: '.$open->implode(', ').'.');
            }

            $jobOrder->fill([
                'status' => JobOrder::STATUS_CANCELLED, 'cancelled_by' => $user->id, 'cancelled_at' => now(), 'cancel_reason' => $reason,
            ])->save();
            $this->allocate($jobOrder);
            $this->rfqs->refresh($jobOrder);

            return $jobOrder;
        });
    }

    /**
     * @param  array<string, mixed>  $clientDetails  name, contact_person, contact_mobile, email, address, site_address, notes
     * @param  int|null  $clientId  an existing client to link, or null to make a new profile
     * @param  int|null  $projectId  an existing project to link, or null to make a new one
     */
    public function book(JobOrder $jobOrder, User $user, array $clientDetails, ?int $clientId, ?int $projectId): JobOrder
    {
        return DB::transaction(function () use ($jobOrder, $user, $clientDetails, $clientId, $projectId): JobOrder {
            $jobOrder = $this->lock($jobOrder);
            if ($jobOrder->status === JobOrder::STATUS_BOOKED) {
                return $jobOrder; // pressed twice
            }
            if ($jobOrder->status !== JobOrder::STATUS_HANDED_OVER) {
                $this->fail("{$jobOrder->job_order_no} is {$jobOrder->statusLabel()} and cannot be booked.");
            }

            if ($clientId !== null) {
                $client = Client::query()->findOrFail($clientId);
                // Fill in what the profile is missing; never overwrite what is already there.
                foreach (array_diff_key($clientDetails, ['name' => true]) as $field => $value) {
                    if (blank($client->{$field}) && filled($value)) {
                        $client->{$field} = $value;
                    }
                }
                $client->owner_id ??= $jobOrder->owner_id;
                $client->save();
            } else {
                if (Client::query()->whereRaw('LOWER(name) = ?', [mb_strtolower($clientDetails['name'])])->exists()) {
                    throw ValidationException::withMessages(['name' => "{$clientDetails['name']} already has a client profile. Choose it above, or save this one under a different name."]);
                }
                $client = Client::query()->create($clientDetails + ['created_by' => $user->id, 'owner_id' => $jobOrder->owner_id]);
            }

            $project = $projectId !== null ? Project::query()->findOrFail($projectId) : $this->createProject($jobOrder, $client);

            $jobOrder->fill([
                'status' => JobOrder::STATUS_BOOKED, 'client_id' => $client->id, 'project_id' => $project->id,
                'booked_by' => $user->id, 'booked_at' => now(),
            ])->save();

            return $jobOrder;
        });
    }

    /**
     * Replace the BOQ after handover. The old lines are kept as a revision.
     *
     * @param  list<array{section: ?string, item_id: ?int, description: string, unit: string, quantity: float}>  $lines
     */
    public function revise(JobOrder $jobOrder, User $user, string $reason, array $lines): JobOrder
    {
        return DB::transaction(function () use ($jobOrder, $user, $reason, $lines): JobOrder {
            $jobOrder = $this->lock($jobOrder);
            if (! $jobOrder->isActive()) {
                $this->fail("{$jobOrder->job_order_no} is {$jobOrder->statusLabel()}; there is no locked BOQ to revise.");
            }

            $old = $jobOrder->lines()->get();
            $held = $this->sumByItem($old, 'quantity_reserved');
            $sent = $this->sumByItem($old, 'quantity_delivered');

            $jobOrder->revisions()->create([
                'revision' => $jobOrder->revision,
                'reason' => $reason,
                'user_id' => $user->id,
                'lines' => $old->map(fn (JobOrderLine $l) => $l->only(['section', 'item_id', 'description', 'unit', 'quantity']))->all(),
            ]);
            $this->replaceLines($jobOrder, $lines);

            // What already went to a delivery stays counted, so it cannot be revised away.
            foreach ($sent as $itemId => $left) {
                foreach ($jobOrder->lines()->where('item_id', $itemId)->get() as $line) {
                    $line->quantity_delivered = min($left, (float) $line->quantity_needed);
                    $left = round($left - (float) $line->quantity_delivered, 2);
                    $line->save();
                }
                if ($left > 0) {
                    $item = Item::withTrashed()->find($itemId);
                    $this->fail("{$item->name}: ".Item::formatQuantity($sent[$itemId], $item->unit)." {$item->unit} already went to a delivery, so the new BOQ cannot have less.");
                }
            }

            $jobOrder->increment('revision');
            $this->linkByTitle($jobOrder);
            $this->allocate($jobOrder, $held);
            $this->rfqs->refresh($jobOrder);

            return $jobOrder;
        });
    }

    /**
     * Items were added to the Item List: job orders already waiting for them can now hold their stock.
     * Called after the sheet sync, so nobody has to match anything.
     */
    public function linkNewItems(): void
    {
        JobOrder::query()->whereIn('status', [JobOrder::STATUS_HANDED_OVER, JobOrder::STATUS_BOOKED])
            ->whereHas('lines', fn ($q) => $q->whereNull('item_id'))->get()
            ->each(fn (JobOrder $waiting) => DB::transaction(function () use ($waiting): void {
                $jobOrder = $this->lock($waiting);
                if ($jobOrder->isActive() && $this->linkByTitle($jobOrder)) {
                    $this->allocate($jobOrder);
                    $this->rfqs->refresh($jobOrder);
                }
            }));
    }

    /** The pricelist, the Item List and the BOQ use the same titles, so a line is the item of the same name and unit. */
    private function linkByTitle(JobOrder $jobOrder): bool
    {
        $lines = $jobOrder->lines()->whereNull('item_id')->get();
        if ($lines->isEmpty()) {
            return false;
        }
        $items = Item::query()->where('is_active', true)->orderBy('id')->get(['id', 'name', 'unit'])->keyBy(fn (Item $i) => Pricelist::titleKey($i->name));
        $linked = false;
        foreach ($lines as $line) {
            $item = $items->get(Pricelist::titleKey($line->description));
            if ($item === null || $this->units->unitsDiffer($line->unit, $item->unit)) {
                continue;
            }
            $oldKey = $line->key();
            $line->fill(['item_id' => $item->id, 'unit' => $item->unit, 'quantity_needed' => JobOrderLine::neededFor((float) $line->quantity, $item->unit)])->save();
            $this->rfqs->linkItem($jobOrder, $oldKey, $item);
            $linked = true;
        }

        return $linked;
    }

    /** Set aside stock that arrived or was released since the last check. */
    public function checkStockAgain(JobOrder $jobOrder): float
    {
        return DB::transaction(function () use ($jobOrder): float {
            $jobOrder = $this->lock($jobOrder);
            if (! $jobOrder->isActive()) {
                $this->fail("{$jobOrder->job_order_no} is {$jobOrder->statusLabel()}.");
            }
            $before = (float) $jobOrder->lines()->sum('quantity_reserved');
            $this->linkByTitle($jobOrder);
            $this->allocate($jobOrder);
            $this->rfqs->refresh($jobOrder);

            return round((float) $jobOrder->lines()->sum('quantity_reserved') - $before, 2);
        });
    }

    /**
     * Goods arrived on a PO that carries this job order's number: keep them for it.
     * Called inside the receipt's transaction. The stock count itself follows from the sheet.
     *
     * @param  array<int, float>  $received  item_id => quantity
     */
    public function setAsideReceived(PurchaseOrder $po, array $received): void
    {
        $jobOrder = JobOrder::query()->where('job_order_no', $po->job_order_no)->lockForUpdate()->first();
        if ($jobOrder === null || ! $jobOrder->isActive()) {
            return;
        }

        $items = $this->lockItems(array_keys($received));
        foreach ($jobOrder->lines()->whereIn('item_id', array_keys($received))->get() as $line) {
            $take = min($line->toBuy(), $received[$line->item_id]);
            if ($take <= 0) {
                continue;
            }
            $received[$line->item_id] = round($received[$line->item_id] - $take, 2);
            $line->quantity_reserved = round((float) $line->quantity_reserved + $take, 2);
            $line->save();
            $item = $items->get($line->item_id);
            $item->reserved_stock = round((float) $item->reserved_stock + $take, 2);
            $item->save();
        }
    }

    /**
     * Move set-aside stock onto a delivery. The items stay reserved; only who holds them changes.
     *
     * @param  array<int, float>  $quantities  item_id => quantity
     */
    public function moveToDelivery(JobOrder $jobOrder, array $quantities): void
    {
        foreach ($quantities as $itemId => $left) {
            foreach ($jobOrder->lines()->where('item_id', $itemId)->get() as $line) {
                $take = min($left, (float) $line->quantity_reserved);
                $line->quantity_reserved = round((float) $line->quantity_reserved - $take, 2);
                $line->quantity_delivered = round((float) $line->quantity_delivered + $take, 2);
                $line->save();
                $left = round($left - $take, 2);
            }
            if ($left > 0) {
                $this->fail('More was entered than is set aside for this job order. Reload the page.');
            }
        }
    }

    /** A delivery of this job order was cancelled: its items are set aside for the job order again. */
    public function returnFromDelivery(Delivery $delivery): void
    {
        $jobOrder = $delivery->jobOrder;
        foreach ($delivery->items as $deliveryItem) {
            $left = (float) $deliveryItem->quantity;
            foreach ($jobOrder->lines()->where('item_id', $deliveryItem->item_id)->get()->reverse() as $line) {
                $back = min($left, (float) $line->quantity_delivered);
                $line->quantity_delivered = round((float) $line->quantity_delivered - $back, 2);
                $line->quantity_reserved = round((float) $line->quantity_reserved + $back, 2);
                $line->save();
                $left = round($left - $back, 2);
            }
        }
    }

    public function lock(JobOrder $jobOrder): JobOrder
    {
        return JobOrder::query()->whereKey($jobOrder->id)->lockForUpdate()->firstOrFail();
    }

    /**
     * Work out again how much stock this job order holds: what it needs and has not sent out yet, up to
     * what it already held plus what is free. An inactive job order needs nothing, so everything is released.
     *
     * @param  array<int, float>|null  $held  item_id => quantity held before; null = as recorded on the lines
     */
    private function allocate(JobOrder $jobOrder, ?array $held = null): void
    {
        $lines = $jobOrder->lines()->whereNotNull('item_id')->get();
        $held ??= $this->sumByItem($lines, 'quantity_reserved');
        $items = $this->lockItems([...$lines->pluck('item_id')->all(), ...array_keys($held)]);

        foreach ($items as $item) {
            $before = $held[$item->id] ?? 0.0;
            $free = $item->is_active && ! $item->trashed() ? $item->available_stock : 0.0;
            $pool = round($before + (Item::allowsDecimals($item->unit) ? $free : floor($free)), 2);
            $after = 0.0;

            foreach ($lines->where('item_id', $item->id) as $line) {
                $want = $jobOrder->isActive() ? max(0.0, round((float) $line->quantity_needed - (float) $line->quantity_delivered, 2)) : 0.0;
                $take = min($want, $pool);
                $pool = round($pool - $take, 2);
                $after = round($after + $take, 2);
                $line->quantity_reserved = $take;
                $line->save();
            }

            if ($after !== $before) {
                $item->reserved_stock = max(0, round((float) $item->reserved_stock + $after - $before, 2));
                $item->save();
            }
        }
    }

    /** @return Collection<int, Item> locked in id order, so two transactions never wait on each other */
    private function lockItems(array $ids): Collection
    {
        return Item::withTrashed()->whereIn('id', array_unique($ids))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
    }

    /** @return array<int, float> */
    private function sumByItem(Collection $lines, string $column): array
    {
        return $lines->whereNotNull('item_id')->groupBy('item_id')
            ->map(fn (Collection $group) => round($group->sum(fn (JobOrderLine $l) => (float) $l->{$column}), 2))
            ->filter(fn (float $sum) => $sum > 0)
            ->all();
    }

    private function replaceLines(JobOrder $jobOrder, array $lines): void
    {
        $jobOrder->lines()->delete();
        foreach (array_values($lines) as $i => $line) {
            $jobOrder->lines()->create($line + [
                'position' => $i + 1,
                'quantity_needed' => JobOrderLine::neededFor((float) $line['quantity'], $line['unit']),
            ]);
        }
    }

    /** Named after the client, as the ledger does; a second project of the same client carries its number too. */
    private function createProject(JobOrder $jobOrder, Client $client): Project
    {
        $name = $client->name;
        if (Project::query()->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->exists()) {
            $name = mb_substr($name, 0, 115)." ({$jobOrder->project_no})";
        }

        return Project::query()->create([
            'code' => $jobOrder->project_no,
            'name' => $name,
            'location' => $jobOrder->site_address,
            'status' => Project::STATUS_PENDING,
            'end_date' => $jobOrder->target_date,
            'description' => $jobOrder->description,
        ]);
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['job_order' => $message]);
    }
}
