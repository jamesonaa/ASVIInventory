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
        'supplier_id',
        'order_date',
        'expected_date',
        'status',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'order_date' => 'date',
            'expected_date' => 'date',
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
