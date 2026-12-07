<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockCorrectionRequest extends Model
{
    use HasFactory;

    public const DIRECTION_ADD = 'add';
    public const DIRECTION_REMOVE = 'remove';

    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'item_id',
        'requested_by',
        'direction',
        'quantity',
        'reason',
        'notes',
        'status',
        'reviewed_by',
        'reviewed_at',
        'review_notes',
        'stock_transaction_id',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:2',
            'reviewed_at' => 'datetime',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function stockTransaction(): BelongsTo
    {
        return $this->belongsTo(StockTransaction::class);
    }
}
