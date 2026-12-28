<?php

namespace App\Support;

/** Document numbers such as DLV-2026-0004: one more than the highest already used, compared as numbers. */
class NextNumber
{
    /** @param  iterable<int, string|null>  $used */
    public static function after(string $prefix, iterable $used, int $pad = 4): string
    {
        $highest = 0;
        foreach ($used as $number) {
            if (preg_match('/^'.preg_quote($prefix, '/').'(\d+)$/i', trim((string) $number), $m)) {
                $highest = max($highest, (int) $m[1]);
            }
        }

        return $prefix.str_pad((string) ($highest + 1), $pad, '0', STR_PAD_LEFT);
    }
}
