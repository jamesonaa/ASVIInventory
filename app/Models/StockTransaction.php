<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockTransaction extends Model
{
    use HasFactory;

    public const TYPE_RECEIVE = 'receive';
    public const TYPE_ISSUE = 'issue';
    public const TYPE_RETURN = 'return';
    public const TYPE_ADJUSTMENT = 'adjustment';
    public const TYPE_COUNT = 'count';

    public const SOURCE_APP = 'app';
    public const SOURCE_SHEET = 'sheet';

    public const TYPES = [
        self::TYPE_RECEIVE,
        self::TYPE_ISSUE,
        self::TYPE_RETURN,
        self::TYPE_ADJUSTMENT,
        self::TYPE_COUNT,
    ];

    protected $fillable = [
        'item_id',
        'user_id',
        'supplier_id',
        'project_id',
        'supplier_receipt_id',
        'material_request_id',
        'delivery_receipt_id',
        'type',
        'source',
        'sheet_tab',
        'sheet_row',
        'quantity',
        'balance_after',
        'unit_cost',
        'transaction_date',
        'reference',
        'handled_by',
        'reason',
        'notes',
        'is_opening_balance',
        'condition',
        'is_quarantine',
        'reversed_transaction_id',
        'reversed_by',
        'reversed_at',
        'reversal_reason',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:2',
            'balance_after' => 'decimal:2',
            'unit_cost' => 'decimal:2',
            'transaction_date' => 'date',
            'is_opening_balance' => 'boolean',
            'is_quarantine' => 'boolean',
            'reversed_at' => 'datetime',
        ];
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function supplierReceipt(): BelongsTo
    {
        return $this->belongsTo(SupplierReceipt::class);
    }

    public function materialRequest(): BelongsTo
    {
        return $this->belongsTo(MaterialRequest::class);
    }

    public function deliveryReceipt(): BelongsTo
    {
        return $this->belongsTo(DeliveryReceipt::class);
    }

    public function reversedTransaction(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversed_transaction_id');
    }

    public function reverser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by');
    }

    public function isReversed(): bool
    {
        return $this->reversed_at !== null;
    }
}
