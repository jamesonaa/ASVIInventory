<?php

namespace App\Models;

use App\Support\NextNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Request for quotation to one supplier for items a job order still has to buy. */
class Rfq extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_SENT = 'sent';

    public const STATUS_REPLIED = 'replied';

    public const STATUS_CANCELLED = 'cancelled';

    public const VAT_RATE = 0.12;

    public const VAT_EXCLUSIVE = 'exclusive';

    public const VAT_INCLUSIVE = 'inclusive';

    public const VAT_NONE = 'none';

    public const VAT_MODES = [
        self::VAT_EXCLUSIVE => 'Prices do not include VAT yet',
        self::VAT_INCLUSIVE => 'Prices already include VAT',
        self::VAT_NONE => 'Supplier is not VAT-registered',
    ];

    protected $fillable = [
        'rfq_no', 'job_order_id', 'supplier_id', 'status', 'reply_by', 'notes', 'quote_no', 'quote_date', 'vat_mode',
        'reply_notes', 'sent_at', 'replied_at', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'reply_by' => 'date',
            'quote_date' => 'date',
            'sent_at' => 'datetime',
            'replied_at' => 'datetime',
        ];
    }

    public function jobOrder(): BelongsTo
    {
        return $this->belongsTo(JobOrder::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(RfqLine::class)->orderBy('id');
    }

    public function emails(): HasMany
    {
        return $this->hasMany(RfqEmail::class)->orderByDesc('id');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', '!=', self::STATUS_CANCELLED);
    }

    public function isDraft(): bool
    {
        return $this->status === self::STATUS_DRAFT;
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_DRAFT => 'Not sent yet',
            self::STATUS_SENT => 'Waiting for reply',
            self::STATUS_REPLIED => 'Quoted',
            self::STATUS_CANCELLED => 'Cancelled',
            default => ucfirst($this->status),
        };
    }

    public function statusColor(): string
    {
        return match ($this->status) {
            self::STATUS_SENT => 'warning',
            self::STATUS_REPLIED => 'success',
            default => 'secondary',
        };
    }

    public static function nextNumber(): string
    {
        $prefix = 'RFQ-'.now()->format('Y').'-';

        return NextNumber::after($prefix, static::query()->where('rfq_no', 'like', $prefix.'%')->lockForUpdate()->pluck('rfq_no'));
    }
}
