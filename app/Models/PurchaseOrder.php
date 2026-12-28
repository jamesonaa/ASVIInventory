<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseOrder extends Model
{
    public const STATUS_OPEN = 'open';

    public const STATUS_PARTIAL = 'partial';

    public const STATUS_RECEIVED = 'received';

    public const STATUS_CANCELLED = 'cancelled';

    /** Statuses that still have something to receive. */
    public const INCOMING_STATUSES = [self::STATUS_OPEN, self::STATUS_PARTIAL];

    protected $fillable = [
        'po_number',
        'job_order_no',
        'pr_no',
        'supplier_id',
        'supplier_contact_person',
        'supplier_contact_mobile',
        'supplier_address',
        'quotation_no',
        'quotation_date',
        'deliver_to',
        'order_date',
        'expected_date',
        'payment_terms',
        'cheque_no',
        'cheque_date',
        'site_contact',
        'approved_by_name',
        'status',
        'notes',
        'created_by',
        'rfq_id',
    ];

    /** Common payment terms offered on the PO form (free text is still allowed). */
    public const PAYMENT_TERMS = ['COD (cash on delivery)', 'Cash in advance', '50% down, 50% on delivery', 'Post-dated cheque', '15 days', '30 days', '60 days'];

    protected function casts(): array
    {
        return [
            'order_date' => 'date',
            'expected_date' => 'date',
            'quotation_date' => 'date',
            'cheque_date' => 'date',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PurchaseOrderItem::class);
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(PurchaseOrderReceipt::class);
    }

    /** Total PO amount (PHP): sum of qty ordered x unit price. Null when no prices were entered (older POs). */
    public function totalAmount(): ?float
    {
        $lines = $this->relationLoaded('items') ? $this->items : $this->items()->get();
        if ($lines->every(fn (PurchaseOrderItem $l) => $l->unit_price === null)) {
            return null;
        }

        return round($lines->sum(fn (PurchaseOrderItem $l) => (float) ($l->amount() ?? 0)), 2);
    }

    /** 1 -> "1st", 2 -> "2nd", 11 -> "11th" (for the 1st / 2nd / 3rd delivery columns). */
    public static function ordinal(int $n): string
    {
        $suffix = in_array($n % 100, [11, 12, 13], true) ? 'th' : (['th', 'st', 'nd', 'rd'][$n % 10] ?? 'th');

        return $n.$suffix;
    }

    public function scopeIncoming(Builder $query): Builder
    {
        return $query->whereIn('status', self::INCOMING_STATUSES);
    }

    public function isReceivable(): bool
    {
        return in_array($this->status, self::INCOMING_STATUSES, true);
    }

    /** Recompute open / partial / received from the line quantities. Cancelled stays cancelled. */
    public function refreshStatus(): void
    {
        if ($this->status === self::STATUS_CANCELLED) {
            return;
        }

        $lines = $this->items()->get();
        $anyReceived = $lines->contains(fn (PurchaseOrderItem $l) => (float) $l->quantity_received > 0);
        $allReceived = $lines->isNotEmpty() && $lines->every(fn (PurchaseOrderItem $l) => $l->remaining() <= 0);

        $this->status = $allReceived ? self::STATUS_RECEIVED : ($anyReceived ? self::STATUS_PARTIAL : self::STATUS_OPEN);
        $this->save();
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_OPEN => 'Waiting',
            self::STATUS_PARTIAL => 'Partly received',
            self::STATUS_RECEIVED => 'Received',
            self::STATUS_CANCELLED => 'Cancelled',
            default => ucfirst($this->status),
        };
    }
}
