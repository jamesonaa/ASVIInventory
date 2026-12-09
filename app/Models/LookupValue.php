<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Dropdown values mirrored from the Lists tab of the Google Sheet ledger.
 */
class LookupValue extends Model
{
    public const LIST_UNIT = 'unit';
    public const LIST_ADJUSTMENT_REASON = 'adjustment_reason';

    protected $fillable = [
        'list',
        'value',
        'sort_order',
    ];

    /**
     * @return list<string>
     */
    public static function valuesFor(string $list): array
    {
        return self::query()
            ->where('list', $list)
            ->orderBy('sort_order')
            ->pluck('value')
            ->all();
    }
}
