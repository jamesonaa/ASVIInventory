<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A BOQ description someone matched by hand (item_id null = "not in our catalog"). */
class BomAlias extends Model
{
    protected $fillable = ['description_key', 'description', 'item_id', 'created_by'];

    public static function key(string $description): string
    {
        $key = mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $description)));

        return mb_substr($key, 0, 191);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }
}
