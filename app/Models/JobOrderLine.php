<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobOrderLine extends Model
{
    protected $fillable = [
        'job_order_id', 'position', 'section', 'item_id', 'description', 'unit', 'quantity', 'quantity_needed',
        'quantity_reserved', 'quantity_delivered',
    ];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'quantity' => 'decimal:4',
            'quantity_needed' => 'decimal:2',
            'quantity_reserved' => 'decimal:2',
            'quantity_delivered' => 'decimal:2',
        ];
    }

    public function jobOrder(): BelongsTo
    {
        return $this->belongsTo(JobOrder::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withTrashed();
    }

    /** A BOQ may say 0.25 pcs; only whole pieces can be issued or bought, so round up. */
    public static function neededFor(float $quantity, string $unit): float
    {
        return Item::allowsDecimals($unit)
            ? ceil(round($quantity * 100, 6)) / 100
            : ceil(round($quantity, 6));
    }

    /** Lines for the same thing share a key: the catalog item, or the typed description and unit. */
    public function key(): string
    {
        return $this->item_id !== null
            ? 'item-'.$this->item_id
            : 'text-'.md5(mb_strtolower(trim((string) preg_replace('/\s+/', ' ', $this->description)).'|'.$this->unit));
    }

    /** The BOQ section this line is shown under. */
    public function sectionName(): string
    {
        return filled($this->section) ? $this->section : 'Other items';
    }

    public function toBuy(): float
    {
        return max(0.0, round((float) $this->quantity_needed - (float) $this->quantity_reserved - (float) $this->quantity_delivered, 2));
    }

    /** 0.25, 12, 1.5: the BOQ figure without trailing zeros. */
    public function quantityLabel(): string
    {
        return rtrim(rtrim(number_format((float) $this->quantity, 4), '0'), '.');
    }
}
