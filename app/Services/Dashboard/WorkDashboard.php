<?php

namespace App\Services\Dashboard;

use App\Models\Delivery;
use App\Models\JobOrder;
use App\Models\PurchaseOrder;
use App\Models\Rfq;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * What an account has to work on: counts, the things waiting for it, and its projects by date.
 * Every part belongs to an access area (App\Support\Access), so roles and ticked boxes both decide what shows.
 * Stock figures are not here; they are on the Stock Overview.
 */
class WorkDashboard
{
    /** An account with one of these has work to show; with only the inventory, the Stock Overview is its dashboard. */
    public const AREAS = ['job_orders.create', 'job_orders.view', 'job_orders.book', 'rfqs', 'purchase_orders', 'warehouse'];

    /** Areas where something can wait for the account. */
    public const ACTION_AREAS = ['job_orders.create', 'job_orders.book', 'rfqs', 'purchase_orders', 'warehouse'];

    /** Projects this close to their target date count as "soon". */
    private const SOON_DAYS = 14;

    /** @return list<array{label: string, count: int, hint: string, icon: string, tone: string, url: string}> */
    public function tiles(User $user): array
    {
        $tiles = [];
        $add = function (string $label, int $count, string $hint, string $icon, string $tone, string $url) use (&$tiles): void {
            // Colour only when there is something to do.
            $tiles[] = compact('label', 'count', 'hint', 'icon', 'url') + ['tone' => $count > 0 ? $tone : 'muted'];
        };
        $jobOrders = fn (?string $status = null) => route('job-orders.index', array_filter(['status' => $status]));

        if ($this->makesJobOrders($user)) {
            $own = fn (string $status) => $this->own($user, $status)->count();
            $add('Returned to you', $own(JobOrder::STATUS_RETURNED), 'Fix and hand over again', 'bi-arrow-return-left', 'danger', $jobOrders(JobOrder::STATUS_RETURNED));
            $add('Drafts', $own(JobOrder::STATUS_DRAFT), 'Not handed over yet', 'bi-pencil-square', 'warning', $jobOrders(JobOrder::STATUS_DRAFT));
            $add('With the secretary', $own(JobOrder::STATUS_HANDED_OVER), 'Waiting to be booked', 'bi-hourglass-split', 'info', $jobOrders(JobOrder::STATUS_HANDED_OVER));
        }
        if ($user->canUse('job_orders.book')) {
            $add('To book', $this->toBook()->count(), 'New from project owners', 'bi-inbox', 'warning', $jobOrders(JobOrder::STATUS_HANDED_OVER));
        }
        if ($user->canUse('rfqs')) {
            $add('RFQs to send', $this->rfqsToSend()->count(), 'Check, then press Send', 'bi-envelope-paper', 'warning', route('rfqs.index', ['status' => Rfq::STATUS_DRAFT]));
            $late = $this->lateReplies()->count();
            $add('Waiting for suppliers', $this->rfqs(Rfq::STATUS_SENT)->count(), $late > 0 ? "{$late} past the reply-by date" : 'None late', 'bi-clock', $late > 0 ? 'danger' : 'info', route('rfqs.index', ['status' => Rfq::STATUS_SENT]));
            $add('Quoted, no PO yet', $this->quotedWithoutPo()->count(), $user->seesSupplierPrices() ? 'Compare and order' : 'Make the PO', 'bi-tags', 'success', route('rfqs.index', ['status' => Rfq::STATUS_REPLIED]));
        }
        if ($user->canUse(['purchase_orders', 'warehouse'])) {
            $late = $this->latePurchaseOrders()->count();
            $add('POs on the way', PurchaseOrder::query()->incoming()->count(), $late > 0 ? "{$late} past the delivery date" : 'None late', 'bi-receipt', $late > 0 ? 'danger' : 'info',
                $user->canUse('purchase_orders') ? route('purchase-orders.index') : route('warehouse.receive.index'));
        }
        if ($user->canUse('warehouse')) {
            $add('Deliveries to dispatch', Delivery::query()->outgoing()->count(), 'Waiting or scheduled', 'bi-truck', 'warning', route('warehouse.schedules.index'));
        }
        if ($this->seesProjects($user)) {
            $soon = $this->projects($user)->whereBetween('target_date', [today(), today()->addDays(self::SOON_DAYS)->endOfDay()])->count();
            $late = $this->projects($user)->whereDate('target_date', '<', today())->count();
            $add('Active projects', $this->projects($user)->count(), 'Not fully delivered yet', 'bi-briefcase', 'info', $jobOrders());
            // Accounts that only follow projects get the dates as their own counts.
            if (! $user->canUse(['job_orders.book', 'rfqs', 'purchase_orders'])) {
                $add('Due in '.self::SOON_DAYS.' days', $soon, 'By target date', 'bi-calendar-event', 'warning', $jobOrders());
                $add('Past target date', $late, 'Still has items to deliver', 'bi-exclamation-triangle', 'danger', $jobOrders());
            }
        }

        return $tiles;
    }

    /**
     * Things waiting for this account, most urgent first.
     *
     * @return Collection<int, array{do: string, title: string, about: string, when: string, tone: string, url: string}>
     */
    public function actions(User $user, int $limit = 25): Collection
    {
        $rows = collect();
        $add = function (Builder $query, string $oldestBy, callable $row) use ($rows, $limit): void {
            $query->orderBy($oldestBy)->orderBy('id')->limit($limit)->get()->each(fn ($record) => $rows->push($row($record)));
        };
        $row = fn (string $do, string $title, ?string $about, string $when, string $tone, string $url): array => compact('do', 'title', 'when', 'tone', 'url') + ['about' => (string) $about];

        if ($this->makesJobOrders($user)) {
            $add($this->own($user, JobOrder::STATUS_RETURNED), 'returned_at', fn (JobOrder $jo) => $row('Fix', "{$jo->job_order_no} · {$jo->client_name}",
                $jo->return_reason ? "Returned: {$jo->return_reason}" : 'Returned by the secretary', (string) $jo->returned_at?->format('M j'), 'danger', route('job-orders.show', $jo)));
        }
        if ($user->canUse('job_orders.book')) {
            $add($this->toBook()->with('owner:id,name'), 'handed_over_at', fn (JobOrder $jo) => $row('Book', "{$jo->job_order_no} · {$jo->client_name}",
                "From {$jo->owner->name}", (string) $jo->handed_over_at?->format('M j'), 'warning', route('job-orders.show', $jo)));
        }
        if ($user->canUse('rfqs')) {
            $rfq = fn (string $do, string $about, string $tone, callable $when) => fn (Rfq $r) => $row($do, "{$r->rfq_no} · {$r->supplier->name}",
                "{$about} · {$r->jobOrder->job_order_no} {$r->jobOrder->client_name}", (string) $when($r), $tone, route('rfqs.show', $r));
            $add($this->lateReplies()->with(['supplier', 'jobOrder']), 'reply_by', $rfq('Follow up', 'No reply yet', 'danger', fn (Rfq $r) => 'due '.$r->reply_by->format('M j')));
            $add($this->rfqsToSend()->with(['supplier', 'jobOrder']), 'created_at', $rfq('Send', 'Ready to check', 'warning', fn (Rfq $r) => $r->created_at?->format('M j')));
            $add($this->quotedWithoutPo()->with(['supplier', 'jobOrder']), 'replied_at', $rfq('Order', 'Quotation received', 'success', fn (Rfq $r) => $r->replied_at?->format('M j')));
        }
        if ($user->canUse('purchase_orders')) {
            $add($this->latePurchaseOrders()->with('supplier'), 'expected_date', fn (PurchaseOrder $po) => $row('Follow up', "{$po->po_number} · {$po->supplier?->name}",
                'PO not fully received', 'due '.$po->expected_date->format('M j'), 'danger', route('purchase-orders.show', $po)));
        }
        if ($user->canUse('warehouse')) {
            $add(Delivery::query()->outgoing()->with('client'), 'created_at', fn (Delivery $d) => $row('Dispatch', "{$d->delivery_no} · {$d->client?->name}",
                $d->statusLabel(), (string) $d->dispatch_date?->format('M j'), 'warning', route('warehouse.schedules.index')));
        }
        if ($this->makesJobOrders($user)) {
            $add($this->own($user, JobOrder::STATUS_DRAFT), 'created_at', fn (JobOrder $jo) => $row('Finish', "{$jo->job_order_no} · {$jo->client_name}",
                'Draft, not handed over yet', (string) $jo->created_at?->format('M j'), 'warning', route('job-orders.show', $jo)));
        }

        // sortBy keeps the order above within the same urgency.
        return $rows->sortBy(fn (array $r) => $r['do'] === 'Book' ? 0 : ($r['tone'] === 'danger' ? 1 : 2))->values();
    }

    /** @return Collection<int, JobOrder>|null projects still to deliver, nearest target date first; null when the account has none to see */
    public function upcoming(User $user, int $limit = 8): ?Collection
    {
        return ! $this->seesProjects($user) ? null : $this->projects($user)
            ->withSum('lines as needed_sum', 'quantity_needed')
            ->withSum('lines as reserved_sum', 'quantity_reserved')
            ->withSum('lines as delivered_sum', 'quantity_delivered')
            ->orderByRaw('CASE WHEN target_date IS NULL THEN 1 ELSE 0 END')->orderBy('target_date')->orderBy('id')
            ->limit($limit)->get();
    }

    /** Admin may make job orders too, but its dashboard is about everyone's. */
    private function makesJobOrders(User $user): bool
    {
        return $user->canUse('job_orders.create') && ! $user->isAdmin();
    }

    private function seesProjects(User $user): bool
    {
        return $user->canUse(['job_orders.view', 'job_orders.create', 'warehouse']);
    }

    private function own(User $user, string $status): Builder
    {
        return JobOrder::query()->where('owner_id', $user->id)->where('status', $status);
    }

    private function toBook(): Builder
    {
        return JobOrder::query()->where('status', JobOrder::STATUS_HANDED_OVER);
    }

    private function projects(User $user): Builder
    {
        return JobOrder::query()->visibleTo($user)->whereIn('status', JobOrder::ACTIVE_STATUSES)
            ->whereHas('lines', fn (Builder $q) => $q->whereColumn('quantity_delivered', '<', 'quantity_needed'));
    }

    private function rfqs(string $status): Builder
    {
        return Rfq::query()->where('status', $status)->whereHas('jobOrder', fn (Builder $q) => $q->whereIn('status', JobOrder::ACTIVE_STATUSES));
    }

    /** They can be sent only once the job order is booked, see RfqSender. */
    private function rfqsToSend(): Builder
    {
        return $this->rfqs(Rfq::STATUS_DRAFT)->whereHas('jobOrder', fn (Builder $q) => $q->where('status', JobOrder::STATUS_BOOKED));
    }

    private function lateReplies(): Builder
    {
        return $this->rfqs(Rfq::STATUS_SENT)->whereDate('reply_by', '<', today());
    }

    /** Quotations not acted on: no PO to that supplier for the job order, and items on them that nobody else got a PO for. */
    private function quotedWithoutPo(): Builder
    {
        $orders = fn ($q) => $q->from('purchase_orders')
            ->join('job_orders', 'job_orders.job_order_no', '=', 'purchase_orders.job_order_no')
            ->whereColumn('job_orders.id', 'rfqs.job_order_id')
            ->where('purchase_orders.status', '!=', PurchaseOrder::STATUS_CANCELLED);

        return $this->rfqs(Rfq::STATUS_REPLIED)
            ->whereNotExists(fn ($q) => $orders($q)->whereColumn('purchase_orders.supplier_id', 'rfqs.supplier_id'))
            ->whereHas('lines', fn (Builder $line) => $line->where(fn (Builder $w) => $w->whereNull('rfq_lines.item_id')
                ->orWhereNotExists(fn ($q) => $orders($q)
                    ->join('purchase_order_items', 'purchase_order_items.purchase_order_id', '=', 'purchase_orders.id')
                    ->whereColumn('purchase_order_items.item_id', 'rfq_lines.item_id'))));
    }

    private function latePurchaseOrders(): Builder
    {
        return PurchaseOrder::query()->incoming()->whereDate('expected_date', '<', today());
    }
}
