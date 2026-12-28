<?php

namespace App\Services\Rfq;

use App\Models\Item;
use App\Models\JobOrder;
use App\Models\Rfq;
use App\Models\RfqLine;
use App\Models\Supplier;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Keeps RFQ drafts in step with what a job order still has to buy: one draft per supplier, using each
 * item's usual supplier. RFQs that were already sent are never changed.
 */
class RfqDrafter
{
    private const REPLY_DAYS = 3;

    public function refresh(JobOrder $jobOrder): void
    {
        $toOrder = $jobOrder->isActive() ? $jobOrder->materials()->filter(fn (object $m) => $m->to_order > 0) : collect();

        foreach ($jobOrder->rfqs()->where('status', Rfq::STATUS_DRAFT)->with('lines')->get() as $draft) {
            foreach ($draft->lines as $line) {
                $material = $toOrder->get($line->line_key);
                $material === null ? $line->delete() : $line->update(['quantity' => $material->to_order]);
            }
            if (! $draft->lines()->exists()) {
                $draft->delete();
            }
        }

        $covered = RfqLine::query()->whereHas('rfq', fn ($q) => $q->open()->where('job_order_id', $jobOrder->id))->pluck('line_key')->all();
        $toOrder->except($covered)
            ->filter(fn (object $m) => $m->item?->defaultSupplier?->is_active)
            ->groupBy(fn (object $m) => $m->item->default_supplier_id)
            ->each(fn ($materials) => $this->addTo($jobOrder, $materials->first()->item->defaultSupplier, $materials->pluck('key')->all()));
    }

    /**
     * Put items on the supplier's draft (made when there is none).
     *
     * @param  list<string>  $keys  material keys, see JobOrder::materials()
     * @param  array<string, array<string, mixed>>  $details  extra line fields per key, such as the expected price
     */
    public function addTo(JobOrder $jobOrder, Supplier $supplier, array $keys, array $details = []): Rfq
    {
        $materials = $jobOrder->materials()->only($keys)->filter(fn (object $m) => $m->to_order > 0);
        if ($materials->isEmpty()) {
            throw ValidationException::withMessages(['keys' => 'Tick at least one item that still has to be ordered.']);
        }

        $draft = $jobOrder->rfqs()->where('supplier_id', $supplier->id)->where('status', Rfq::STATUS_DRAFT)->first()
            ?? $jobOrder->rfqs()->create([
                'rfq_no' => Rfq::nextNumber(),
                'supplier_id' => $supplier->id,
                'status' => Rfq::STATUS_DRAFT,
                'reply_by' => now()->addWeekdays(self::REPLY_DAYS)->toDateString(),
                'created_by' => auth()->id(),
            ]);

        foreach ($materials as $m) {
            $draft->lines()->updateOrCreate(['line_key' => $m->key], [
                'item_id' => $m->item_id,
                'description' => $m->description,
                'spec' => $m->item === null ? null : self::spec($m->item),
                'quantity' => $m->to_order,
                'unit' => $m->unit,
                ...($details[$m->key] ?? []),
            ]);
        }

        return $draft;
    }

    /**
     * Put each item on the draft of the one supplier chosen for it, taking it off the other drafts.
     * RFQs already sent stay as they are.
     *
     * @param  array<string, array{supplier: Supplier, details: array<string, mixed>}>  $choices  per material key
     * @return Collection<int, Rfq>
     */
    public function assign(JobOrder $jobOrder, array $choices): Collection
    {
        $rfqs = collect($choices)->groupBy(fn (array $c) => $c['supplier']->id, preserveKeys: true)
            ->map(fn (Collection $group) => $this->addTo($jobOrder, $group->first()['supplier'], $group->keys()->all(), $group->map(fn (array $c) => $c['details'])->all()));

        foreach ($jobOrder->rfqs()->where('status', Rfq::STATUS_DRAFT)->with('lines')->get() as $draft) {
            $moved = $draft->lines->filter(fn (RfqLine $l) => isset($choices[$l->line_key]) && $choices[$l->line_key]['supplier']->id !== $draft->supplier_id);
            $moved->each->delete();
            if ($moved->count() === $draft->lines->count()) {
                $draft->delete();
            }
        }

        return $rfqs->values();
    }

    /** A typed line now has a catalog item: RFQs already made for it follow, so its quotes can become a PO. */
    public function linkItem(JobOrder $jobOrder, string $oldKey, Item $item): void
    {
        $lines = RfqLine::query()->where('line_key', $oldKey)->whereHas('rfq', fn ($q) => $q->where('job_order_id', $jobOrder->id))->get();
        foreach ($lines as $line) {
            $taken = RfqLine::query()->where('rfq_id', $line->rfq_id)->where('line_key', 'item-'.$item->id)->exists();
            if (! $taken) {
                $line->update(['line_key' => 'item-'.$item->id, 'item_id' => $item->id]);
            }
        }
    }

    private static function spec(Item $item): ?string
    {
        // Leave out what the item name already says.
        $parts = array_filter([$item->brand, $item->model, $item->spec], fn (?string $p) => filled($p) && mb_stripos($item->name, $p) === false);

        return $parts === [] ? null : mb_substr(implode(' · ', $parts), 0, 500);
    }
}
