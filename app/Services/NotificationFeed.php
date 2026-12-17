<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\BomLine;
use App\Models\Delivery;
use App\Models\Item;
use App\Models\MaterialRequest;
use App\Models\PhysicalCount;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\SheetSyncRun;
use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * What needs attention, worked out live from the data (nothing is stored): deliveries waiting for a
 * date or due today / overdue, Purchase Orders still to receive, and items at or below their minimum.
 * Shown in the bell, and as a count next to each module (sidebar, Home, warehouse buttons), for
 * Admin and Warehouse Staff. Bound per request, so each page works it out once.
 */
class NotificationFeed
{
    /** Most entries listed per group; the count still covers all of them. */
    public const PER_GROUP = 6;

    /** BOM Check counts unmatched lines of uploads from this many days back. */
    public const BOM_RECENT_DAYS = 14;

    /** @var array<int, array> */
    private array $feeds = [];

    /** @var array<int, array> */
    private array $badges = [];

    public static function canSee(?User $user): bool
    {
        return $user !== null && ($user->hasRole(Role::SLUG_ADMIN) || $user->hasRole(Role::SLUG_WAREHOUSE));
    }

    /**
     * @return array{total: int, groups: list<array{key: string, title: string, icon: string, count: int, more_url: string, entries: list<array{title: string, note: string, url: string, tone: string}>}>}
     */
    public function for(User $user): array
    {
        return $this->feeds[$user->id] ??= $this->build($user);
    }

    private function build(User $user): array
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

    /**
     * A count per module that needs attention, keyed by module: danger = someone has to act,
     * info = just so you know. Modules with nothing to show are left out.
     *
     * @return array<string, array{count: int, tone: string, reason: string}>
     */
    public function moduleBadges(?User $user): array
    {
        if (! self::canSee($user)) {
            return [];
        }

        return $this->badges[$user->id] ??= $this->buildBadges($user);
    }

    private function buildBadges(User $user): array
    {
        $today = Carbon::today()->toDateString();
        $plural = fn (int $n, string $one, ?string $many = null) => $n.' '.($n === 1 ? $one : ($many ?? $one.'s'));
        $badges = [];

        // Purchase Orders / Receive: still to receive; red when one is past its delivery date.
        $incoming = PurchaseOrder::query()->incoming()->count();
        $latePos = $incoming ? PurchaseOrder::query()->incoming()->whereNotNull('expected_date')->whereDate('expected_date', '<', $today)->count() : 0;
        if ($incoming > 0) {
            $reason = $plural($incoming, 'PO').' to receive'.($latePos ? ', '.$latePos.' past the delivery date' : '');
            $badges['purchase-orders'] = $badges['receive'] = ['count' => $incoming, 'tone' => $latePos ? 'danger' : 'info', 'reason' => $reason];
        }

        // Deliver: set aside but no dispatch date yet. Schedules: due today or overdue.
        $noDate = Delivery::query()->outgoing()->whereNull('dispatch_date')->count();
        $due = Delivery::query()->outgoing()->whereNotNull('dispatch_date')->whereDate('dispatch_date', '<=', $today)->count();
        $overdue = $due ? Delivery::query()->outgoing()->whereNotNull('dispatch_date')->whereDate('dispatch_date', '<', $today)->count() : 0;
        if ($noDate > 0) {
            $badges['deliver'] = ['count' => $noDate, 'tone' => 'danger', 'reason' => $plural($noDate, 'delivery', 'deliveries').' waiting for a dispatch date'];
        }
        if ($due > 0) {
            $badges['schedules'] = ['count' => $due, 'tone' => 'danger',
                'reason' => $plural($due, 'delivery', 'deliveries').' due today or overdue'.($overdue ? ' ('.$overdue.' overdue)' : '')];
        }
        $warehouse = $incoming + $noDate + $due;
        if ($warehouse > 0) {
            $parts = array_filter([
                $incoming ? $plural($incoming, 'PO').' to receive' : null,
                $noDate ? $noDate.' without a dispatch date' : null,
                $due ? $due.' due today or overdue' : null,
            ]);
            $badges['warehouse'] = ['count' => $warehouse, 'tone' => ($latePos || $noDate || $due) ? 'danger' : 'info', 'reason' => implode(', ', $parts)];
        }

        // Inventory List: at or below the minimum level (out of stock included), and any negative stock.
        $low = Item::query()->where('is_active', true)->where('min_stock_level', '>', 0)
            ->whereRaw('(current_stock - reserved_stock) <= min_stock_level')->count();
        $negative = Item::query()->where('is_active', true)->where('current_stock', '<', 0)
            ->where(fn ($q) => $q->where('min_stock_level', '<=', 0)->orWhereNull('min_stock_level'))->count();
        if ($low + $negative > 0) {
            $badges['item-catalog'] = ['count' => $low + $negative, 'tone' => 'danger', 'reason' => implode(', ', array_filter([
                $low ? $plural($low, 'item').' at or below the minimum level' : null,
                $negative ? $plural($negative, 'item').' with negative stock' : null,
            ]))];
        }

        // BOM Check: lines of recent uploads that are not matched to an item yet.
        $unmatched = ! $user->hasRole(Role::SLUG_ADMIN) ? 0 : BomLine::query()->where('kind', BomLine::KIND_ITEM)->whereNull('item_id')
            ->whereHas('bomImport', fn ($q) => $q->where('created_at', '>=', now()->subDays(self::BOM_RECENT_DAYS)))->count();
        if ($unmatched > 0) {
            $badges['bom-check'] = ['count' => $unmatched, 'tone' => 'danger',
                'reason' => $plural($unmatched, 'line').' in BOM checks of the last '.self::BOM_RECENT_DAYS.' days not matched to an item'];
        }

        // Calendar: what happened today (information only).
        $todayActivity = ActivityLog::query()->whereDate('happened_at', $today)->count();
        if ($todayActivity > 0) {
            $badges['calendar'] = ['count' => $todayActivity, 'tone' => 'info', 'reason' => $plural($todayActivity, 'activity', 'activities').' logged today'];
        }

        // Admin Settings: the latest Google Sheet sync failed.
        $lastSync = SheetSyncRun::query()->latest('started_at')->latest('id')->first(['id', 'status', 'started_at']);
        if ($lastSync !== null && $lastSync->status === SheetSyncRun::STATUS_FAILED) {
            $badges['admin-settings'] = ['count' => 1, 'tone' => 'danger', 'reason' => 'The last Google Sheet sync failed'.($lastSync->started_at ? ' ('.$lastSync->started_at->format('M j, g:i A').')' : '')];
        }

        // Optional modules, only when switched on.
        if (config('inventory.modules.material_requests')) {
            $pending = MaterialRequest::query()->where('status', MaterialRequest::STATUS_PENDING)->count();
            if ($pending > 0) {
                $badges['material-request'] = ['count' => $pending, 'tone' => 'danger', 'reason' => $plural($pending, 'request').' waiting for approval'];
            }
        }
        if (config('inventory.modules.physical_count')) {
            $variances = PhysicalCount::query()->where('approval_status', PhysicalCount::APPROVAL_PENDING)->count();
            if ($variances > 0) {
                $badges['physical-count'] = ['count' => $variances, 'tone' => 'danger', 'reason' => $plural($variances, 'count').' waiting for approval'];
            }
        }

        return $badges;
    }
}
