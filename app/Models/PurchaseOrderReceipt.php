<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseOrderReceipt extends Model
{
    protected $fillable = [
        'purchase_order_id',
        'received_by',
        'received_date',
        'supplier_dr_no',
        'comment',
        'scan_confirmed',
        'idempotency_key',
        'sheet_range',
    ];

    protected function casts(): array
    {
        return [
            'received_date' => 'date',
            'scan_confirmed' => 'boolean',
        ];
    }

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseOrderReceiptLine::class);
    }
}
