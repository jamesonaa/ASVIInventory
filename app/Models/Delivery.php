<?php

namespace App\Models;

use App\Support\NextNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Items going out to one client. pending = no dispatch date yet, scheduled = on the dispatch
 * schedule, dispatched = left the warehouse (written to the sheet's Issued tab), cancelled.
 */
class Delivery extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_SCHEDULED = 'scheduled';
    public const STATUS_DISPATCHED = 'dispatched';
    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'delivery_no', 'client_id', 'job_order_id', 'status', 'batch_key', 'dispatch_date', 'dispatch_time',
        'vehicle', 'driver', 'notes', 'created_by', 'dispatched_by', 'dispatched_at',
        'cancelled_by', 'cancelled_at', 'sheet_range',
    ];

    protected function casts(): array
    {
        return [
            'dispatch_date' => 'date',
            'dispatched_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function jobOrder(): BelongsTo
    {
        return $this->belongsTo(JobOrder::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(DeliveryItem::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function dispatcher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dispatched_by');
    }

    /** Still to go out: set aside in stock, not yet dispatched. */
    public function scopeOutgoing(Builder $query): Builder
    {
        return $query->whereIn('status', [self::STATUS_PENDING, self::STATUS_SCHEDULED]);
    }

    public function isOpen(): bool
    {
        return in_array($this->status, [self::STATUS_PENDING, self::STATUS_SCHEDULED], true);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_PENDING => 'needs a schedule',
            self::STATUS_SCHEDULED => 'scheduled',
            self::STATUS_DISPATCHED => 'dispatched',
            self::STATUS_CANCELLED => 'cancelled',
            default => $this->status,
        };
    }

    public function whenLabel(): string
    {
        if ($this->dispatch_date === null) {
            return 'No date yet';
        }
        $label = $this->dispatch_date->format('D, M j, Y');
        if ($this->dispatch_time) {
            $label .= ' · '.\Illuminate\Support\Carbon::createFromFormat('H:i', $this->dispatch_time)->format('g:i A');
        }

        return $label;
    }

    public static function nextNumber(): string
    {
        $prefix = 'DLV-'.now()->format('Y').'-';

        // The ledger's Issued rows count too: they may come from another copy of the app.
        return NextNumber::after($prefix, static::query()->where('delivery_no', 'like', $prefix.'%')->lockForUpdate()->pluck('delivery_no')
            ->concat(StockTransaction::query()->where('reference', 'like', $prefix.'%')->distinct()->pluck('reference')));
    }
}
