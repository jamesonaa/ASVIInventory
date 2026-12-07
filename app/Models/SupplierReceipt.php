<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SupplierReceipt extends Model
{
    use HasFactory;

    protected $fillable = [
        'supplier_id',
        'project_id',
        'user_id',
        'dr_number',
        'received_date',
        'is_opening_balance',
        'is_direct_purchase',
        'remarks',
    ];

    protected function casts(): array
    {
        return [
            'received_date' => 'date',
            'is_opening_balance' => 'boolean',
            'is_direct_purchase' => 'boolean',
        ];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function stockTransactions(): HasMany
    {
        return $this->hasMany(StockTransaction::class);
    }

    public function deliveryReceipts(): HasMany
    {
        return $this->hasMany(DeliveryReceipt::class);
    }
}
