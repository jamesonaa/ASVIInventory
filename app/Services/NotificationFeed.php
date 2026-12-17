<?php

namespace App\Services;

use App\Models\Delivery;
use App\Models\Item;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * What needs attention, worked out live from the data (nothing is stored): deliveries waiting for a
 * date or due today / overdue, Purchase Orders still to receive, and items at or below their minimum.
 * Shown in the bell in the top bar for Admin and Warehouse Staff.
 */
class NotificationFeed
{
    /** Most entries listed per group; the count still covers all of them. */
    public const PER_GROUP = 6;

    public static function canSee(?User $user): bool
    {
        return $user !== null && ($user->hasRole(Role::SLUG_ADMIN) || $user->hasRole(Role::SLUG_WAREHOUSE));
    }

    /**
     * @return array{total: int, groups: list<array{key: string, title: string, icon: string, count: int, more_url: string, entries: list<array{title: string, note: string, url: string, tone: string}>}>}
     */
    public function for(User $user): array
    {
        $today = Carbon::today();
        $groups = [
            $this->deliveries($today),
            $this->purchaseOrders($user),
            $this->lowStock(),
        ];

        return [
            'total' => array_sum(array_column($groups, 'count')),
            'groups' => array_values(array_filter($groups, fn (array $g) => $g['count'] > 0)),
        ];
    }

    private function deliveries(Carbon $today): array
    {
        // No date yet, or a date of today or earlier: the warehouse has to act on these.
        $query = Delivery::query()->outgoing()
            ->where(fn ($q) => $q->whereNull('dispatch_date')->orWhereDate('dispatch_date', '<=', $today->toDateString()));
        $count = (clone $query)->count();
        $rows = $query->with('client:id,name')
            ->orderByRaw('dispatch_date is null')->orderBy('dispatch_date')->orderBy('id')
            ->limit(self::PER_GROUP)->get();

        $entries = $rows->map(function (Delivery $d) use ($today): array {
            if ($d->dispatch_date === null) {
                [$note, $tone] = ['Needs a dispatch date', 'warn'];
            } elseif ($d->dispatch_date->lt($today)) {
                [$note, $tone] = ['Overdue since '.$d->dispatch_date->format('M j'), 'danger'];
            } else {
                [$note, $tone] = ['Goes out today'.($d->dispatch_time ? ' · '.Carbon::createFromFormat('H:i', $d->dispatch_time)->format('g:i A') : ''), 'info'];
            }

            return [
                'title' => $d->delivery_no.' · '.($d->client->name ?? 'Client'),
                'note' => $note,
                'url' => route('warehouse.schedules.index'),
                'tone' => $tone,
            ];
        })->all();

        return ['key' => 'deliveries', 'title' => 'Deliveries', 'icon' => 'bi-truck', 'count' => $count,
            'more_url' => route('warehouse.schedules.index'), 'entries' => $entries];
    }

    private function purchaseOrders(User $user): array
    {
        $query = PurchaseOrder::query()->incoming();
        $count = (clone $query)->count();
        $rows = $query->with('supplier:id,name')
            ->orderByRaw('expected_date is null')->orderBy('expected_date')->orderBy('id')
            ->limit(self::PER_GROUP)->get();
        $warehouse = $user->hasRole(Role::SLUG_WAREHOUSE) && ! $user->hasRole(Role::SLUG_ADMIN);

        $entries = $rows->map(function (PurchaseOrder $po) use ($warehouse): array {
            $note = $po->status === PurchaseOrder::STATUS_PARTIAL ? 'Partly received' : 'Waiting to be received';
            $late = $po->expected_date !== null && $po->expected_date->lt(Carbon::today());
            if ($po->expected_date !== null) {
                $note .= ' · due '.$po->expected_date->format('M j');
            }

            return [
                'title' => 'PO '.$po->po_number.' · '.($po->supplier->name ?? 'No supplier'),
                'note' => $note,
                // Warehouse Staff receive it; Admin opens the PO.
                'url' => $warehouse ? route('warehouse.receive.show', $po) : route('purchase-orders.show', $po),
                'tone' => $late ? 'danger' : ($po->status === PurchaseOrder::STATUS_PARTIAL ? 'warn' : 'info'),
            ];
        })->all();

        return ['key' => 'purchase-orders', 'title' => 'Purchase Orders to receive', 'icon' => 'bi-box-arrow-in-down', 'count' => $count,
            'more_url' => $warehouse ? route('warehouse.receive.index') : route('purchase-orders.index'), 'entries' => $entries];
    }

    private function lowStock(): array
    {
        // Same rule as the stock badge: available (on hand minus set aside) at or below the minimum level.
        $query = Item::query()->where('is_active', true)
            ->where('min_stock_level', '>', 0)
            ->whereRaw('(current_stock - reserved_stock) <= min_stock_level');
        $count = (clone $query)->count();
        $rows = $query->orderByRaw('(current_stock - reserved_stock) - min_stock_level')->orderBy('sku')
            ->limit(self::PER_GROUP)->get(['id', 'sku', 'name', 'unit', 'current_stock', 'reserved_stock', 'min_stock_level']);

        $entries = $rows->map(fn (Item $i): array => [
            'title' => $i->sku.' · '.$i->name,
            'note' => Item::formatQuantity($i->available_stock, $i->unit).' '.$i->unit.' available, minimum '
                .Item::formatQuantity($i->min_stock_level, $i->unit),
            'url' => route('items.index', ['q' => $i->sku]),
            'tone' => $i->available_stock <= 0 ? 'danger' : 'warn',
        ])->all();

        return ['key' => 'low-stock', 'title' => 'Low stock', 'icon' => 'bi-exclamation-triangle', 'count' => $count,
            'more_url' => route('items.index', ['status' => config('inventory.sheet_is_master') ? 'reorder' : 'below_min']), 'entries' => $entries];
    }
}
