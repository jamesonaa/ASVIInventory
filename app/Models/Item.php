<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class Item extends Model
{
    use HasFactory, SoftDeletes;

    public const UNITS = ['pc', 'm', 'kg', 'set', 'roll', 'box'];
    public const DECIMAL_UNITS = ['m', 'kg'];

    /** QR identifiers look like ASVI-QR-7K3M9P2X (no 0/O/1/I/L, so they are easy to read on a label). */
    public const QR_PREFIX = 'ASVI-QR-';
    public const QR_PATTERN = '/^ASVI-QR-[23456789ABCDEFGHJKMNPQRSTUVWXYZ]{8}$/';
    private const QR_ALPHABET = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';

    protected $fillable = [
        'name',
        'sku',
        'category_id',
        'subcategory_id',
        'brand',
        'model',
        'spec',
        'old_name',
        'default_supplier_id',
        'description',
        'unit',
        'min_stock_level',
        'reorder_qty',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'min_stock_level' => 'decimal:2',
            'reorder_qty' => 'decimal:2',
            'current_stock' => 'decimal:2',
            'reserved_stock' => 'decimal:2',
            'quarantine_stock' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // Every new item gets its own permanent QR identifier.
        static::creating(function (Item $item): void {
            if (empty($item->qr_code)) {
                $item->qr_code = static::newQrCode();
            }
        });

        // The QR identifier never changes once assigned, so printed labels keep working.
        static::updating(function (Item $item): void {
            $original = $item->getOriginal('qr_code');
            if ($item->isDirty('qr_code') && ! empty($original)) {
                $item->qr_code = $original;
            }
        });
    }

    public static function randomQrCode(): string
    {
        $code = '';
        for ($i = 0; $i < 8; $i++) {
            $code .= self::QR_ALPHABET[random_int(0, strlen(self::QR_ALPHABET) - 1)];
        }

        return self::QR_PREFIX.$code;
    }

    /** A QR identifier no other item (archived ones included) already has. */
    public static function newQrCode(): string
    {
        do {
            $code = static::randomQrCode();
        } while (static::withTrashed()->where('qr_code', $code)->exists());

        return $code;
    }

    public static function isValidQrCode(?string $value): bool
    {
        return is_string($value) && preg_match(self::QR_PATTERN, $value) === 1;
    }

    /** Give a QR identifier to any item that is missing one. Returns how many were filled in. */
    public static function assignMissingQrCodes(): int
    {
        $count = 0;
        static::withTrashed()->whereNull('qr_code')->orderBy('id')->each(function (Item $item) use (&$count): void {
            $item->qr_code = static::newQrCode();
            $item->saveQuietly();
            $count++;
        });

        return $count;
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function subcategory(): BelongsTo
    {
        return $this->belongsTo(Subcategory::class);
    }

    public function defaultSupplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class, 'default_supplier_id');
    }

    public function stockTransactions(): HasMany
    {
        return $this->hasMany(StockTransaction::class);
    }

    public function materialRequestItems(): HasMany
    {
        return $this->hasMany(MaterialRequestItem::class);
    }

    public function physicalCounts(): HasMany
    {
        return $this->hasMany(PhysicalCount::class);
    }

    public function deliveryReceiptItems(): HasMany
    {
        return $this->hasMany(DeliveryReceiptItem::class);
    }

    public function stockCorrectionRequests(): HasMany
    {
        return $this->hasMany(StockCorrectionRequest::class);
    }

    public static function allowsDecimals(?string $unit): bool
    {
        return in_array($unit, self::DECIMAL_UNITS, true);
    }

    public static function formatQuantity(float|int|string $quantity, ?string $unit = null): string
    {
        $numeric = round((float) $quantity, 2);

        if ($unit !== null && ! self::allowsDecimals($unit)) {
            return number_format($numeric, 0);
        }

        $formatted = number_format($numeric, 2);

        return str_contains($formatted, '.')
            ? rtrim(rtrim($formatted, '0'), '.')
            : $formatted;
    }

    /**
     * Generate the next sequential ASVI-{CAT3}-{NNNN} SKU for the given category.
     */
    public static function generateNextSku(Category $category): string
    {
        $prefix = 'ASVI-'.strtoupper($category->code).'-';

        $existing = self::withTrashed()
            ->where('sku', 'like', $prefix.'%')
            ->pluck('sku');

        $maxSequence = 0;
        $pattern = '/^'.preg_quote($prefix, '/').'(\d+)$/';

        foreach ($existing as $sku) {
            if (preg_match($pattern, $sku, $matches)) {
                $maxSequence = max($maxSequence, (int) $matches[1]);
            }
        }

        return $prefix.str_pad((string) ($maxSequence + 1), 4, '0', STR_PAD_LEFT);
    }

    /**
     * Usable stock not currently reserved by approved Material Requests.
     */
    public function getAvailableStockAttribute(): float
    {
        return max(0.0, round((float) $this->current_stock - (float) $this->reserved_stock, 2));
    }

    /**
     * Compute stock status label for badges and filtering.
     */
    public function getStockStatusAttribute(): string
    {
        $available = $this->available_stock;
        $minimum = (float) $this->min_stock_level;

        if ($available <= 0) {
            return 'Out of stock';
        }

        if ($minimum > 0 && $available <= $minimum) {
            return 'Below minimum';
        }

        return 'In stock';
    }

    /**
     * Determine whether the item has transaction history beyond its opening balance.
     */
    public function hasNonOpeningTransactions(): bool
    {
        return $this->stockTransactions()
            ->where('is_opening_balance', false)
            ->exists();
    }

    /**
     * Earliest active receipt date (YYYY-MM-DD) for backdate validation.
     */
    public function earliestReceiptDate(): ?string
    {
        $earliest = $this->stockTransactions()
            ->where('type', StockTransaction::TYPE_RECEIVE)
            ->whereNull('reversed_at')
            ->get(['transaction_date', 'created_at'])
            ->map(fn (StockTransaction $tx): ?string => ($tx->transaction_date ?? $tx->created_at)?->toDateString())
            ->filter()
            ->min();

        return $earliest ?: null;
    }

    /**
     * Record a stock transaction and atomically update current_stock (or quarantine_stock).
     *
     * @param  array{
     *     type: string,
     *     quantity: float|int|string,
     *     user_id: int,
     *     supplier_id?: int|null,
     *     project_id?: int|null,
     *     supplier_receipt_id?: int|null,
     *     material_request_id?: int|null,
     *     delivery_receipt_id?: int|null,
     *     unit_cost?: float|int|string|null,
     *     transaction_date?: string|null,
     *     reference?: string|null,
     *     notes?: string|null,
     *     is_opening_balance?: bool,
     *     condition?: string|null,
     *     is_quarantine?: bool,
     *     reversed_transaction_id?: int|null
     * }  $payload
     */
    public function recordTransaction(array $payload): StockTransaction
    {
        $type = $payload['type'];
        $quantity = round((float) $payload['quantity'], 2);
        $isOpening = (bool) ($payload['is_opening_balance'] ?? false);
        $isQuarantine = (bool) ($payload['is_quarantine'] ?? false);

        if (! in_array($type, StockTransaction::TYPES, true)) {
            throw new InvalidArgumentException("Unsupported transaction type [{$type}].");
        }

        return DB::transaction(function () use ($payload, $type, $quantity, $isOpening, $isQuarantine): StockTransaction {
            $lockedItem = self::query()->withTrashed()->whereKey($this->getKey())->lockForUpdate()->firstOrFail();

            if ($isQuarantine) {
                $quarantineDelta = $type === StockTransaction::TYPE_RETURN ? abs($quantity) : $quantity;
                $newQuarantine = round((float) $lockedItem->quarantine_stock + $quarantineDelta, 2);

                if ($newQuarantine < 0) {
                    throw new InvalidArgumentException(
                        "Insufficient quarantine stock for [{$lockedItem->sku}]."
                    );
                }

                $lockedItem->quarantine_stock = $newQuarantine;
                $lockedItem->save();
                $this->quarantine_stock = $lockedItem->quarantine_stock;

                return $lockedItem->stockTransactions()->create([
                    'user_id' => $payload['user_id'],
                    'supplier_id' => $payload['supplier_id'] ?? null,
                    'project_id' => $payload['project_id'] ?? null,
                    'supplier_receipt_id' => $payload['supplier_receipt_id'] ?? null,
                    'material_request_id' => $payload['material_request_id'] ?? null,
                    'delivery_receipt_id' => $payload['delivery_receipt_id'] ?? null,
                    'type' => $type,
                    'quantity' => $quarantineDelta,
                    'balance_after' => (float) $lockedItem->current_stock,
                    'unit_cost' => $payload['unit_cost'] ?? null,
                    'transaction_date' => $payload['transaction_date'] ?? now()->toDateString(),
                    'reference' => $payload['reference'] ?? null,
                    'notes' => $payload['notes'] ?? null,
                    'is_opening_balance' => $isOpening,
                    'condition' => $payload['condition'] ?? null,
                    'is_quarantine' => true,
                    'reversed_transaction_id' => $payload['reversed_transaction_id'] ?? null,
                ]);
            }

            $delta = match ($type) {
                StockTransaction::TYPE_RECEIVE, StockTransaction::TYPE_RETURN => abs($quantity),
                StockTransaction::TYPE_ISSUE => -abs($quantity),
                StockTransaction::TYPE_ADJUSTMENT, StockTransaction::TYPE_COUNT => $quantity,
            };

            $newBalance = round((float) $lockedItem->current_stock + $delta, 2);

            if ($newBalance < 0) {
                throw new InvalidArgumentException(
                    "Insufficient stock for [{$lockedItem->sku}]. Resulting stock cannot be negative."
                );
            }

            $lockedItem->current_stock = $newBalance;
            $lockedItem->save();

            $this->current_stock = $lockedItem->current_stock;

            return $lockedItem->stockTransactions()->create([
                'user_id' => $payload['user_id'],
                'supplier_id' => $payload['supplier_id'] ?? null,
                'project_id' => $payload['project_id'] ?? null,
                'supplier_receipt_id' => $payload['supplier_receipt_id'] ?? null,
                'material_request_id' => $payload['material_request_id'] ?? null,
                'delivery_receipt_id' => $payload['delivery_receipt_id'] ?? null,
                'type' => $type,
                'quantity' => $type === StockTransaction::TYPE_ISSUE ? abs($quantity) : $delta,
                'balance_after' => $newBalance,
                'unit_cost' => $payload['unit_cost'] ?? null,
                'transaction_date' => $payload['transaction_date'] ?? now()->toDateString(),
                'reference' => $payload['reference'] ?? null,
                'notes' => $payload['notes'] ?? null,
                'is_opening_balance' => $isOpening,
                'condition' => $payload['condition'] ?? null,
                'is_quarantine' => false,
                'reversed_transaction_id' => $payload['reversed_transaction_id'] ?? null,
            ]);
        });
    }
}
