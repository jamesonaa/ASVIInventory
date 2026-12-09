<?php

namespace App\Services\Ledger;

/**
 * Supplies the raw cells of the ASVI Inventory Ledger, one entry per tab.
 */
interface LedgerSource
{
    /**
     * @return array<string, list<list<string>>> Tab name => rows (row 0 = header row). Rows keep
     *                                           their sheet position, so an empty sheet row is [].
     */
    public function fetch(): array;
}
