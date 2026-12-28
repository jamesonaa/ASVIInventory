<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/**
 * Something that happened in the warehouse or purchasing, kept so it can be shown on the calendar.
 * Written by App\Services\Activity\ActivityRecorder; never changes stock or orders.
 */
class ActivityLog extends Model
{
    public const PO_ISSUED = 'po_issued';

    public const PO_RECEIVED = 'po_received';

    public const PO_CANCELLED = 'po_cancelled';

    public const DELIVERY_CREATED = 'delivery_created';

    public const DELIVERY_SCHEDULED = 'delivery_scheduled';

    public const DELIVERY_DISPATCHED = 'delivery_dispatched';

    public const DELIVERY_CANCELLED = 'delivery_cancelled';

    public const BOM_CHECKED = 'bom_checked';

    public const JOB_HANDED_OVER = 'job_handed_over';

    public const JOB_BOOKED = 'job_booked';

    public const JOB_RETURNED = 'job_returned';

    public const JOB_CANCELLED = 'job_cancelled';

    public const RFQ_SENT = 'rfq_sent';

    /** Calendar group (colour and filter) for each kind. */
    public const GROUPS = [
        self::PO_ISSUED => 'po',
        self::PO_CANCELLED => 'po',
        self::PO_RECEIVED => 'received',
        self::DELIVERY_CREATED => 'outgoing',
        self::DELIVERY_SCHEDULED => 'outgoing',
        self::DELIVERY_DISPATCHED => 'outgoing',
        self::DELIVERY_CANCELLED => 'outgoing',
        self::BOM_CHECKED => 'bom',
        self::JOB_HANDED_OVER => 'job',
        self::JOB_BOOKED => 'job',
        self::JOB_RETURNED => 'job',
        self::JOB_CANCELLED => 'job',
        self::RFQ_SENT => 'job',
    ];

    public const LABELS = [
        self::PO_ISSUED => 'PO issued',
        self::PO_RECEIVED => 'PO received',
        self::PO_CANCELLED => 'PO cancelled',
        self::DELIVERY_CREATED => 'Delivery created',
        self::DELIVERY_SCHEDULED => 'Delivery scheduled',
        self::DELIVERY_DISPATCHED => 'Delivery dispatched',
        self::DELIVERY_CANCELLED => 'Delivery cancelled',
        self::BOM_CHECKED => 'BOM checked',
        self::JOB_HANDED_OVER => 'Job order handed over',
        self::JOB_BOOKED => 'Job order booked',
        self::JOB_RETURNED => 'Job order returned',
        self::JOB_CANCELLED => 'Job order cancelled',
        self::RFQ_SENT => 'RFQ sent',
    ];

    protected $fillable = ['kind', 'happened_at', 'title', 'details', 'subject_type', 'subject_id', 'user_id'];

    protected function casts(): array
    {
        return ['happened_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function group(): string
    {
        return self::GROUPS[$this->kind] ?? 'po';
    }

    public function label(): string
    {
        return self::LABELS[$this->kind] ?? ucfirst(str_replace('_', ' ', $this->kind));
    }

    /**
     * Page to open for this entry, or null when it no longer exists or the signed-in account may not open it.
     *
     * @param  array<string, array<int, int>>|null  $targets  from targets(), when many entries are listed
     */
    public function url(?array $targets = null): ?string
    {
        $user = auth()->user();
        if ($this->subject_id === null || ($user !== null && ! $this->opensFor($user))) {
            return null;
        }
        $id = ($targets ?? self::targets(collect([$this]), $user))[$this->subject_type][$this->subject_id] ?? null;

        return $id === null ? null : match ($this->subject_type) {
            'purchase_order', 'po_receipt' => route('purchase-orders.show', $id),
            'delivery' => route('warehouse.schedules.index'),
            'job_order' => route('job-orders.show', $id),
            'rfq' => route('rfqs.show', $id),
            'bom_import' => route('bom.show', $id),
            default => null,
        };
    }

    /**
     * Records these entries can still open, looked up once per type: subject type => [subject id => id of the page's record].
     *
     * @param  Collection<int, ActivityLog>  $logs
     * @return array<string, array<int, int>>
     */
    public static function targets(Collection $logs, ?User $user): array
    {
        return $logs->groupBy('subject_type')->map(function (Collection $group, string $type) use ($user): array {
            $query = match ($type) {
                'purchase_order' => PurchaseOrder::query(),
                'po_receipt' => PurchaseOrderReceipt::query(),
                'delivery' => Delivery::query(),
                'job_order' => $user === null ? JobOrder::query() : JobOrder::query()->visibleTo($user),
                'rfq' => Rfq::query(),
                'bom_import' => BomImport::query(),
                default => null,
            };

            return $query === null ? [] : $query->whereKey($group->pluck('subject_id')->unique()->all())
                ->pluck($type === 'po_receipt' ? 'purchase_order_id' : 'id', 'id')->all();
        })->all();
    }

    /** Same access as the page's route. */
    private function opensFor(User $user): bool
    {
        return match ($this->subject_type) {
            'purchase_order', 'po_receipt' => $user->canUse('purchase_orders'),
            'delivery' => $user->canUse('warehouse'),
            'bom_import' => $user->canUse('bom_check'),
            'rfq' => $user->canUse('rfqs'),
            default => true,
        };
    }
}
