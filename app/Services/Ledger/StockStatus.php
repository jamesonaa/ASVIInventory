<?php

namespace App\Services\Ledger;

/**
 * The Status column of the ledger's Stock On Hand tab.
 */
final class StockStatus
{
    public const OK = 'OK';
    public const REORDER = 'Reorder';
    public const OUT_OF_STOCK = 'Out of stock';
    public const NEGATIVE = 'Check: negative';

    public const ALL = [self::OK, self::REORDER, self::OUT_OF_STOCK, self::NEGATIVE];

    public static function label(float|int|string $onHand, float|int|string|null $reorderLevel): string
    {
        $onHand = round((float) $onHand, 2);
        $reorder = (float) $reorderLevel;

        if ($onHand < 0) {
            return self::NEGATIVE;
        }
        if ($onHand == 0.0) {
            return self::OUT_OF_STOCK;
        }
        if ($reorder > 0 && $onHand <= $reorder) {
            return self::REORDER;
        }

        return self::OK;
    }

    public static function badgeClass(string $label): string
    {
        return match ($label) {
            self::OK => 'bg-success',
            self::REORDER => 'bg-warning text-dark',
            self::NEGATIVE => 'bg-danger',
            default => 'bg-secondary',
        };
    }
}
