<?php

namespace App\Models;

use App\Support\NextNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/**
 * An approved project handed from the project owner (sales) to the office secretary.
 * Its lines are the approved BOQ, which is also the BOM that stock is set aside and bought for.
 * Status and stock changes go through App\Services\JobOrders\JobOrderService.
 */
class JobOrder extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_HANDED_OVER = 'handed_over';

    public const STATUS_RETURNED = 'returned';

    public const STATUS_BOOKED = 'booked';

    public const STATUS_CANCELLED = 'cancelled';

    /** The BOQ is locked and stock is held for these. */
    public const ACTIVE_STATUSES = [self::STATUS_HANDED_OVER, self::STATUS_BOOKED];

    protected $fillable = [
        'job_order_no', 'project_no', 'owner_id', 'status', 'revision', 'client_name', 'contact_person', 'contact_mobile',
        'client_email', 'client_address', 'site_address', 'description', 'target_date', 'notes', 'conforme_path',
        'conforme_name', 'client_id', 'project_id', 'handed_over_at', 'booked_by', 'booked_at', 'returned_by',
        'returned_at', 'return_reason', 'cancelled_by', 'cancelled_at', 'cancel_reason',
    ];

    protected function casts(): array
    {
        return [
            'target_date' => 'date',
            'handed_over_at' => 'datetime',
            'booked_at' => 'datetime',
            'returned_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'revision' => 'integer',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function booker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'booked_by');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function lines(): HasMany
    {
        return $this->hasMany(JobOrderLine::class)->orderBy('position');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(JobOrderRevision::class)->orderByDesc('revision');
    }

    public function rfqs(): HasMany
    {
        return $this->hasMany(Rfq::class);
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class);
    }

    /** POs carry the Job Order No. as text, so ones typed or scanned by hand are found too. */
    public function purchaseOrders(): Builder
    {
        return PurchaseOrder::query()->where('job_order_no', $this->job_order_no);
    }

    /** The job orders this account may see. Drafts belong to their owner until handed over. */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->isAdmin()) {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q->whereRaw('1 = 0')
            ->when($user->canUse('job_orders.create'), fn (Builder $w) => $w->orWhere('owner_id', $user->id))
            ->when($user->canUse('job_orders.view'), fn (Builder $w) => $w->orWhere('status', '!=', self::STATUS_DRAFT))
            ->when($user->canUse('warehouse'), fn (Builder $w) => $w->orWhere('status', self::STATUS_BOOKED)));
    }

    public function isEditable(): bool
    {
        return in_array($this->status, [self::STATUS_DRAFT, self::STATUS_RETURNED], true);
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE_STATUSES, true);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_DRAFT => 'Draft',
            self::STATUS_HANDED_OVER => 'Waiting for secretary',
            self::STATUS_RETURNED => 'Returned to owner',
            self::STATUS_BOOKED => 'Booked',
            self::STATUS_CANCELLED => 'Cancelled',
            default => ucfirst($this->status),
        };
    }

    public function statusColor(): string
    {
        return match ($this->status) {
            self::STATUS_HANDED_OVER => 'warning',
            self::STATUS_RETURNED => 'danger',
            self::STATUS_BOOKED => 'success',
            default => 'secondary',
        };
    }

    /**
     * The BOM, one row per item: needed, set aside, sent to delivery, on order and still to order.
     *
     * @return Collection<string, object{key: string, item: ?Item, item_id: ?int, description: string, unit: string, needed: float, reserved: float, delivered: float, to_buy: float, on_order: float, to_order: float}>
     */
    public function materials(): Collection
    {
        $onOrder = PurchaseOrderItem::query()
            ->whereHas('purchaseOrder', fn (Builder $q) => $q->incoming()->where('job_order_no', $this->job_order_no))
            ->get()
            ->groupBy('item_id')
            ->map(fn (Collection $lines) => $lines->sum(fn (PurchaseOrderItem $l) => $l->remaining()));

        return $this->lines()->with('item.defaultSupplier')->get()
            ->groupBy(fn (JobOrderLine $line) => $line->key())
            ->map(function (Collection $lines, string $key) use ($onOrder): object {
                $first = $lines->first();
                $sum = fn (string $column) => round($lines->sum(fn (JobOrderLine $l) => (float) $l->{$column}), 2);
                $toBuy = round($lines->sum(fn (JobOrderLine $l) => $l->toBuy()), 2);
                $ordered = $first->item_id === null ? 0.0 : (float) ($onOrder[$first->item_id] ?? 0);

                return (object) [
                    'key' => $key,
                    'section' => $first->sectionName(),
                    'item' => $first->item,
                    'item_id' => $first->item_id,
                    'description' => $first->item?->name ?? $first->description,
                    'unit' => $first->unit,
                    'needed' => $sum('quantity_needed'),
                    'reserved' => $sum('quantity_reserved'),
                    'delivered' => $sum('quantity_delivered'),
                    'to_buy' => $toBuy,
                    'on_order' => $ordered,
                    'to_order' => max(0.0, round($toBuy - $ordered, 2)),
                ];
            });
    }

    /** @param  bool  $saving  true inside the transaction that uses the number, see NextNumber */
    public static function nextJobOrderNo(bool $saving = false): string
    {
        $prefix = 'JO-'.now()->format('Y').'-';

        return NextNumber::after($prefix, static::query()->where('job_order_no', 'like', $prefix.'%')->when($saving, fn ($q) => $q->lockForUpdate())->pluck('job_order_no')
            ->concat(PurchaseOrder::query()->where('job_order_no', 'like', $prefix.'%')->pluck('job_order_no')));
    }

    /** ASVI-26-0038, continuing from the highest number the system knows. */
    public static function nextProjectNo(bool $saving = false): string
    {
        $prefix = 'ASVI-'.now()->format('y').'-';

        return NextNumber::after($prefix, static::query()->where('project_no', 'like', $prefix.'%')->when($saving, fn ($q) => $q->lockForUpdate())->pluck('project_no')
            ->concat(Project::query()->where('code', 'like', $prefix.'%')->pluck('code')));
    }
}
