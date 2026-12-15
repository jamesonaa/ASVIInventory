<?php

namespace App\Services\Activity;

use App\Models\ActivityLog;
use App\Models\BomImport;
use App\Models\Delivery;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderReceipt;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Writes calendar activity when POs, receipts, deliveries and BOM checks are saved.
 * Hooked to model events, so the saving code itself is unchanged; a failure here is logged and never
 * stops the save.
 */
class ActivityRecorder
{
    public static function register(): void
    {
        PurchaseOrder::created(fn (PurchaseOrder $po) => self::later(fn () => self::poIssued($po)));
        PurchaseOrder::updated(function (PurchaseOrder $po): void {
            if ($po->wasChanged('status') && $po->status === PurchaseOrder::STATUS_CANCELLED) {
                self::later(fn () => self::poCancelled($po, auth()->id(), now()));
            }
        });
        // After the commit, so the PO already shows "partial" or "received".
        PurchaseOrderReceipt::created(fn (PurchaseOrderReceipt $r) => self::later(fn () => self::poReceived($r)));

        Delivery::created(fn (Delivery $d) => self::later(fn () => self::deliveryCreated($d)));
        Delivery::updated(function (Delivery $d): void {
            if (! $d->wasChanged('status') && ! $d->wasChanged('dispatch_date') && ! $d->wasChanged('dispatch_time')) {
                return;
            }
            match ($d->status) {
                Delivery::STATUS_SCHEDULED => self::later(fn () => self::deliveryScheduled($d, auth()->id(), now())),
                Delivery::STATUS_DISPATCHED => $d->wasChanged('status') ? self::later(fn () => self::deliveryDispatched($d)) : null,
                Delivery::STATUS_CANCELLED => $d->wasChanged('status') ? self::later(fn () => self::deliveryCancelled($d)) : null,
                default => null,
            };
        });

        BomImport::created(fn (BomImport $b) => self::later(fn () => self::bomChecked($b)));
    }

    private static function later(callable $write): void
    {
        DB::afterCommit(function () use ($write): void {
            try {
                $write();
            } catch (\Throwable $e) {
                Log::warning('Calendar activity not recorded', ['error' => $e->getMessage()]);
            }
        });
    }

    /** Insert or refresh the entry for one kind of thing happening to one record. */
    public static function put(string $kind, string $subjectType, int $subjectId, array $values, bool $overwrite = true): void
    {
        $key = ['kind' => $kind, 'subject_type' => $subjectType, 'subject_id' => $subjectId];
        $overwrite
            ? ActivityLog::query()->updateOrCreate($key, $values)
            : ActivityLog::query()->firstOrCreate($key, $values);
    }

    public static function poIssued(PurchaseOrder $po, bool $overwrite = true): void
    {
        $po->loadMissing('supplier');
        $lines = $po->items()->count();
        self::put(ActivityLog::PO_ISSUED, 'purchase_order', $po->id, [
            'happened_at' => $po->created_at ?? now(),
            'title' => 'PO '.$po->po_number.' issued',
            'details' => self::join([
                $po->supplier?->name,
                $lines > 0 ? $lines.' '.($lines === 1 ? 'item' : 'items') : null,
                $po->expected_date ? 'expected '.Carbon::parse($po->expected_date)->format('M j') : null,
                $po->job_order_no ? 'JO '.$po->job_order_no : null,
            ]),
            'user_id' => $po->created_by,
        ], $overwrite);
    }

    public static function poCancelled(PurchaseOrder $po, ?int $userId, $when, bool $overwrite = true): void
    {
        $po->loadMissing('supplier');
        self::put(ActivityLog::PO_CANCELLED, 'purchase_order', $po->id, [
            'happened_at' => $when,
            'title' => 'PO '.$po->po_number.' cancelled',
            'details' => $po->supplier?->name,
            'user_id' => $userId,
        ], $overwrite);
    }

    public static function poReceived(PurchaseOrderReceipt $receipt, bool $overwrite = true): void
    {
        $po = $receipt->purchaseOrder()->with('supplier')->first();
        if ($po === null) {
            return;
        }
        $lines = $receipt->lines()->count();
        $when = $receipt->received_date
            ? Carbon::parse($receipt->received_date->toDateString().' '.($receipt->created_at ?? now())->format('H:i:s'))
            : ($receipt->created_at ?? now());
        $full = $po->status === PurchaseOrder::STATUS_RECEIVED;
        self::put(ActivityLog::PO_RECEIVED, 'po_receipt', $receipt->id, [
            'happened_at' => $when,
            'title' => 'PO '.$po->po_number.($full ? ' received' : ' partly received'),
            'details' => self::join([
                $receipt->supplier_dr_no ? 'DR '.$receipt->supplier_dr_no : null,
                $po->supplier?->name,
                $lines > 0 ? $lines.' '.($lines === 1 ? 'line' : 'lines') : null,
                $full ? 'all items in' : 'items still to come',
            ]),
            'user_id' => $receipt->received_by,
        ], $overwrite);
    }

    public static function deliveryCreated(Delivery $d, bool $overwrite = true): void
    {
        $d->loadMissing('client');
        $lines = $d->items()->count();
        self::put(ActivityLog::DELIVERY_CREATED, 'delivery', $d->id, [
            'happened_at' => $d->created_at ?? now(),
            'title' => 'Delivery '.$d->delivery_no.' created',
            'details' => self::join([
                $d->client?->name ? 'for '.$d->client->name : null,
                $lines > 0 ? $lines.' '.($lines === 1 ? 'item' : 'items') : null,
            ]),
            'user_id' => $d->created_by,
        ], $overwrite);
    }

    public static function deliveryScheduled(Delivery $d, ?int $userId, $when, bool $overwrite = true): void
    {
        $d->loadMissing('client');
        self::put(ActivityLog::DELIVERY_SCHEDULED, 'delivery', $d->id, [
            'happened_at' => $when,
            'title' => 'Delivery '.$d->delivery_no.' scheduled',
            'details' => self::join([
                $d->dispatch_date ? 'goes out '.$d->dispatch_date->format('M j').($d->dispatch_time ? ', '.Carbon::parse($d->dispatch_time)->format('g:i A') : '') : null,
                $d->client?->name ? 'to '.$d->client->name : null,
                $d->vehicle,
                $d->driver ? 'driver '.$d->driver : null,
            ]),
            'user_id' => $userId,
        ], $overwrite);
    }

    public static function deliveryDispatched(Delivery $d, bool $overwrite = true): void
    {
        $d->loadMissing('client');
        self::put(ActivityLog::DELIVERY_DISPATCHED, 'delivery', $d->id, [
            'happened_at' => $d->dispatched_at ?? now(),
            'title' => 'Delivery '.$d->delivery_no.' dispatched',
            'details' => self::join([$d->client?->name ? 'to '.$d->client->name : null, $d->vehicle, $d->driver ? 'driver '.$d->driver : null]),
            'user_id' => $d->dispatched_by,
        ], $overwrite);
    }

    public static function deliveryCancelled(Delivery $d, bool $overwrite = true): void
    {
        $d->loadMissing('client');
        self::put(ActivityLog::DELIVERY_CANCELLED, 'delivery', $d->id, [
            'happened_at' => $d->cancelled_at ?? now(),
            'title' => 'Delivery '.$d->delivery_no.' cancelled',
            'details' => $d->client?->name ? 'for '.$d->client->name : null,
            'user_id' => $d->cancelled_by,
        ], $overwrite);
    }

    public static function bomChecked(BomImport $b, bool $overwrite = true): void
    {
        $lines = $b->lines()->count();
        self::put(ActivityLog::BOM_CHECKED, 'bom_import', $b->id, [
            'happened_at' => $b->created_at ?? now(),
            'title' => 'BOM checked: '.mb_strimwidth((string) ($b->title ?: $b->original_name ?: 'BOQ'), 0, 120, '…'),
            'details' => self::join([$b->original_name, $lines > 0 ? $lines.' lines' : null]),
            'user_id' => $b->created_by,
        ], $overwrite);
    }

    /**
     * Fill the log from records saved before it existed. Only adds missing entries.
     *
     * @return int entries added
     */
    public static function backfill(): int
    {
        $before = ActivityLog::query()->count();

        PurchaseOrder::query()->orderBy('id')->each(function (PurchaseOrder $po): void {
            self::poIssued($po, false);
            if ($po->status === PurchaseOrder::STATUS_CANCELLED) {
                self::poCancelled($po, null, $po->updated_at ?? now(), false);
            }
        });
        PurchaseOrderReceipt::query()->orderBy('id')->each(fn (PurchaseOrderReceipt $r) => self::poReceived($r, false));
        Delivery::query()->orderBy('id')->each(function (Delivery $d): void {
            self::deliveryCreated($d, false);
            if ($d->dispatch_date !== null && in_array($d->status, [Delivery::STATUS_SCHEDULED, Delivery::STATUS_DISPATCHED], true)) {
                // When it was scheduled is not stored; the last change is the best guess for a delivery still waiting.
                self::deliveryScheduled($d, null, $d->status === Delivery::STATUS_SCHEDULED ? ($d->updated_at ?? now()) : ($d->dispatched_at ?? $d->updated_at ?? now()), false);
            }
            if ($d->status === Delivery::STATUS_DISPATCHED) {
                self::deliveryDispatched($d, false);
            }
            if ($d->status === Delivery::STATUS_CANCELLED) {
                self::deliveryCancelled($d, false);
            }
        });
        BomImport::query()->orderBy('id')->each(fn (BomImport $b) => self::bomChecked($b, false));

        return ActivityLog::query()->count() - $before;
    }

    private static function join(array $parts): ?string
    {
        $parts = array_values(array_filter($parts, fn ($p) => $p !== null && trim((string) $p) !== ''));

        return $parts === [] ? null : mb_strimwidth(implode(' · ', $parts), 0, 500, '…');
    }
}
