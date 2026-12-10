<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchaseOrderItem extends Model
{
    protected $fillable = [
        'purchase_order_id',
        'item_id',
        'quantity_ordered',
        'unit_price',
        'quantity_received',
    ];

    protected function casts(): array
    {
        return [
            'quantity_ordered' => 'decimal:2',
            'unit_price' => 'decimal:2',
            'quantity_received' => 'decimal:2',
        ];
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withTrashed();
    }

    /** Amount (PHP) = qty ordered x unit price. */
    public function amount(): ?float
    {
        return $this->unit_price === null ? null : round((float) $this->quantity_ordered * (float) $this->unit_price, 2);
    }

    public function remaining(): float
    {
        return max(0.0, round((float) $this->quantity_ordered - (float) $this->quantity_received, 2));
    }
}
