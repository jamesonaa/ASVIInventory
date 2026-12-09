<?php

namespace App\Services\Ledger;

use RuntimeException;

/**
 * The sheet's tabs or column headers do not match what the sync expects.
 * Nothing is written when this is thrown.
 */
class LedgerHeaderException extends RuntimeException
{
}
