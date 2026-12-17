<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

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

    /** Page to open for this entry, or null when it no longer exists. */
    public function url(): ?string
    {
        if ($this->subject_id === null) {
            return null;
        }

        return match ($this->subject_type) {
            'purchase_order' => PurchaseOrder::query()->whereKey($this->subject_id)->exists() ? route('purchase-orders.show', $this->subject_id) : null,
            'po_receipt' => ($po = PurchaseOrderReceipt::query()->whereKey($this->subject_id)->value('purchase_order_id')) ? route('purchase-orders.show', $po) : null,
            'delivery' => Delivery::query()->whereKey($this->subject_id)->exists() ? route('warehouse.schedules.index') : null,
            // BOM Check is Admin only: others see the calendar entry without a link.
            'bom_import' => auth()->user()?->hasRole(Role::SLUG_ADMIN) && BomImport::query()->whereKey($this->subject_id)->exists() ? route('bom.show', $this->subject_id) : null,
            default => null,
        };
    }
}
