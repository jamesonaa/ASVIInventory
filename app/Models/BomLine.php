<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BomLine extends Model
{
    public const KIND_SECTION = 'section';

    public const KIND_ITEM = 'item';

    public const SOURCE_AUTO = 'auto';

    public const SOURCE_ALIAS = 'alias';

    public const SOURCE_MANUAL = 'manual';

    public const SOURCE_NONE = 'none';

    protected $fillable = [
        'bom_import_id', 'position', 'source_row', 'kind', 'section', 'item_no', 'description', 'quantity',
        'unit', 'brand', 'supplier', 'cells', 'item_id', 'match_score', 'match_source',
    ];

    protected function casts(): array
    {
        return [
            'cells' => 'array',
            'quantity' => 'decimal:3',
            'match_score' => 'integer',
        ];
    }

    public function bomImport(): BelongsTo
    {
        return $this->belongsTo(BomImport::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function isItem(): bool
    {
        return $this->kind === self::KIND_ITEM;
    }
}
