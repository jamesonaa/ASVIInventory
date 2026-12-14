<?php

namespace App\Services\Bom;

use App\Models\BomImport;
use App\Models\BomLine;

/**
 * Compares each line of a saved BOQ with the stock available now (on hand minus reserved),
 * read live from the items table every time, so a check opened next week shows next week's
 * stock. Nothing here writes stock.
 */
class BomComparison
{
    public const IN_STOCK = 'in_stock';

    public const PARTIAL = 'partial';

    public const OUT = 'out';

    public const UNMATCHED = 'unmatched';

    public const NO_QTY = 'no_qty';

    /** @var array<string, array{label: string, fill: string, ink: string}> */
    public const STATUSES = [
        self::IN_STOCK => ['label' => 'In stock', 'fill' => 'C6EFCE', 'ink' => '0B6623'],
        self::PARTIAL => ['label' => 'Partly in stock', 'fill' => 'FFEB9C', 'ink' => '7A5A00'],
        self::OUT => ['label' => 'Out of stock', 'fill' => 'FFC7CE', 'ink' => '9C0006'],
        self::UNMATCHED => ['label' => 'Not in catalog', 'fill' => 'E7E6E6', 'ink' => '4D4D4D'],
        self::NO_QTY => ['label' => 'No quantity', 'fill' => 'E7E6E6', 'ink' => '4D4D4D'],
    ];

    /** @var array<string, array<int, string>> */
    private const UNIT_GROUPS = [
        'count' => ['pc', 'pcs', 'piece', 'pieces', 'unit', 'units', 'ea', 'each', 'no', 'nos', 'qty'],
        'length' => ['m', 'meter', 'meters', 'metre', 'metres', 'mtr', 'mtrs', 'lm', 'ft', 'feet'],
        'roll' => ['roll', 'rolls'],
        'box' => ['box', 'boxes', 'bx'],
        'pair' => ['pair', 'pairs', 'pr'],
        'pack' => ['pack', 'packs', 'pk', 'pkt', 'packet', 'packets', 'bag', 'bags'],
        'set' => ['set', 'sets', 'lot', 'lots', 'kit', 'kits'],
    ];

    /**
     * @return array{
     *     rows: array<int, array<string, mixed>>,
     *     summary: array<string, int>,
     *     to_buy: array<int, array<string, mixed>>
     * }
     */
    public function compare(BomImport $import): array
    {
        $import->loadMissing('lines.item');

        $summary = array_fill_keys(array_keys(self::STATUSES), 0);
        $summary['items'] = 0;
        $rows = [];
        $toBuy = [];

        foreach ($import->lines as $line) {
            if (! $line->isItem()) {
                $rows[] = ['line' => $line, 'kind' => BomLine::KIND_SECTION];

                continue;
            }

            $row = $this->compareLine($line);
            $rows[] = $row;
            $summary['items']++;
            $summary[$row['status']]++;

            if (in_array($row['status'], [self::PARTIAL, self::OUT, self::UNMATCHED], true)) {
                $toBuy[] = $row;
            }
        }

        return ['rows' => $rows, 'summary' => $summary, 'to_buy' => $toBuy];
    }

    /**
     * @return array<string, mixed>
     */
    public function compareLine(BomLine $line): array
    {
        $item = $line->item;
        $required = $line->quantity !== null ? (float) $line->quantity : null;
        $available = $item !== null ? max(0.0, (float) $item->current_stock - (float) $item->reserved_stock) : null;

        $status = match (true) {
            $item === null => self::UNMATCHED,
            $required === null => self::NO_QTY,
            $available >= $required => self::IN_STOCK,
            $available > 0 => self::PARTIAL,
            default => self::OUT,
        };

        $short = match ($status) {
            self::PARTIAL, self::OUT => $required - $available,
            self::UNMATCHED => $required,
            default => 0.0,
        };

        return [
            'line' => $line,
            'kind' => BomLine::KIND_ITEM,
            'item' => $item,
            'required' => $required,
            'available' => $available,
            'short' => $short,
            'status' => $status,
            'status_label' => self::STATUSES[$status]['label'],
            'unit_mismatch' => $item !== null && $this->unitsDiffer($line->unit, $item->unit),
            'confidence' => $this->confidence($line),
        ];
    }

    /** "sure", "check", "confirmed" or null when there is no match. */
    public function confidence(BomLine $line): ?string
    {
        if ($line->item_id === null) {
            return null;
        }

        if (in_array($line->match_source, [BomLine::SOURCE_MANUAL, BomLine::SOURCE_ALIAS], true)) {
            return 'confirmed';
        }

        return $line->match_score >= BomMatcher::SURE_SCORE ? 'sure' : 'check';
    }

    public function unitsDiffer(?string $boqUnit, ?string $itemUnit): bool
    {
        $a = $this->unitGroup($boqUnit);
        $b = $this->unitGroup($itemUnit);
        if ($a === null || $b === null) {
            return false;
        }

        return $a !== $b;
    }

    private function unitGroup(?string $unit): ?string
    {
        $unit = trim(mb_strtolower(rtrim((string) $unit, '.')));
        if ($unit === '') {
            return null;
        }

        foreach (self::UNIT_GROUPS as $group => $names) {
            if (in_array($unit, $names, true)) {
                return $group;
            }
        }

        return $unit;
    }

    public static function formatQuantity(?float $value): string
    {
        if ($value === null) {
            return '';
        }

        return rtrim(rtrim(number_format($value, 3, '.', ','), '0'), '.');
    }
}
