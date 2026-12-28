<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RfqLine extends Model
{
    /** Where list_price came from when it is not the pricelist. */
    public const TYPED_IN = 'Typed in';

    /** list_price is what ASVI expects to pay; unit_price is what the supplier quoted. */
    protected $fillable = ['rfq_id', 'line_key', 'item_id', 'description', 'spec', 'quantity', 'unit', 'unit_price', 'warranty', 'list_price', 'list_price_note'];

    protected function casts(): array
    {
        return ['quantity' => 'decimal:2', 'unit_price' => 'decimal:2', 'list_price' => 'decimal:2'];
    }

    public function rfq(): BelongsTo
    {
        return $this->belongsTo(Rfq::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class)->withTrashed();
    }

    public function unitPriceVatEx(): ?float
    {
        if ($this->unit_price === null) {
            return null;
        }

        return round((float) $this->unit_price / ($this->rfq->vat_mode === Rfq::VAT_INCLUSIVE ? 1 + Rfq::VAT_RATE : 1), 2);
    }

    /** What is really paid per unit; the figure suppliers are compared on and the PO is made with. */
    public function unitPriceVatInc(): ?float
    {
        if ($this->unit_price === null) {
            return null;
        }

        return round((float) $this->unit_price * ($this->rfq->vat_mode === Rfq::VAT_EXCLUSIVE ? 1 + Rfq::VAT_RATE : 1), 2);
    }
}
