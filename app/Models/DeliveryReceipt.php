<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DeliveryReceipt extends Model
{
    use HasFactory;

    public const STATUS_ISSUED = 'issued';
    public const STATUS_VOIDED = 'voided';

    protected $fillable = [
        'dr_number',
        'project_id',
        'material_request_id',
        'supplier_receipt_id',
        'released_by',
        'created_by',
        'approved_by',
        'released_to_user_id',
        'released_to_name',
        'is_direct_purchase',
        'released_date',
        'status',
        'approved_at',
        'voided_by',
        'voided_at',
        'void_reason',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'is_direct_purchase' => 'boolean',
            'released_date' => 'date',
            'approved_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    public function materialRequest(): BelongsTo
    {
        return $this->belongsTo(MaterialRequest::class);
    }

    public function supplierReceipt(): BelongsTo
    {
        return $this->belongsTo(SupplierReceipt::class);
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'released_by');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function releasedToUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'released_to_user_id');
    }

    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(DeliveryReceiptItem::class);
    }

    public function stockTransactions(): HasMany
    {
        return $this->hasMany(StockTransaction::class);
    }

    /**
     * Safely generate the next sequential DR-YYYY-NNNN number inside a DB transaction.
     */
    public static function generateNextNumber(): string
    {
        $year = now()->format('Y');
        $prefix = "DR-{$year}-";

        $latest = self::query()
            ->where('dr_number', 'like', $prefix.'%')
            ->lockForUpdate()
            ->orderByRaw('LENGTH(dr_number) DESC')
            ->orderByDesc('dr_number')
            ->value('dr_number');

        $nextSequence = 1;
        if ($latest && preg_match('/^'.preg_quote($prefix, '/').'(\d+)$/', $latest, $matches)) {
            $nextSequence = ((int) $matches[1]) + 1;
        }

        return $prefix.str_pad((string) $nextSequence, 4, '0', STR_PAD_LEFT);
    }
}
