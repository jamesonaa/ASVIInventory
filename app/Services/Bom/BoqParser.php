<?php

namespace App\Services\Bom;

use RuntimeException;

/**
 * Turns the rows of an uploaded BOQ / BOM sheet into a title, the header row and a list of
 * section headings and item lines, keeping every original cell so the export can repeat them.
 *
 * Expected layout (as in the "52kWp DOH RIETA" BOQ): a few title rows, a header row with at
 * least a description column and a quantity column, then section rows ("A. MAIN COMPONENTS")
 * and numbered item rows. Column names are found case-insensitively.
 */
class BoqParser
{
    private const HEADER_SCAN_ROWS = 40;

    /**
     * Recognised column names, after normalising (lower case, no punctuation or line breaks).
     * Each entry is an exact name or a regex (starting with "/"); earlier entries win, so a
     * sheet with both "Item" and "Description" uses "Description".
     *
     * @var array<string, array<int, string>>
     */
    private const COLUMN_NAMES = [
        'description' => [
            'description', 'item description', 'particulars', 'particular', 'material description',
            'description of materials', 'description of work', 'description of items', 'specification', 'specifications',
            '/\\bdescription\\b/', '/\\bparticulars?\\b/', '/^materials?\\b(?! (cost|price|amount))/',
            'item name', 'product', 'product name', 'items', 'item', 'equipment', 'scope of work',
        ],
        'quantity' => [
            'qty', 'quantity', 'q ty', 'qnty', 'qty req', 'required qty', 'total qty', 'no of units', 'nos',
            '/^(total |req(uired)? |est(imated)? |proposed |bom |boq )?(qty|q ty|qnty|quantity)\\b/',
        ],
        'unit' => ['unit', 'units', 'uom', 'u m', 'unit of measure', 'unit of measurement', '/^(unit|uom)\\b(?! ?(price|cost|rate|amount))/'],
        'item_no' => ['item no', 'item #', 'item number', 'no', '#', 'line', 'line no', 'ref', 'sr no', 's no', 'sl no', 'nos no', '/^(item|line|sr|sl|s) ?(no|#|number)\\b/'],
        'brand' => ['brand', 'brand make', 'make', 'manufacturer', '/\\bbrand\\b/'],
        'supplier' => ['supplier', 'suppliers', 'vendor', 'source', '/\\bsuppliers?\\b/'],
    ];

    /**
     * Tries every worksheet and uses the first one with a recognisable header row.
     *
     * @param  array<string, array<int, array<int, string>>>  $sheets  Sheet name => rows.
     * @return array<string, mixed> As parse(), plus "sheet".
     */
    public function parseWorkbook(array $sheets): array
    {
        $seen = [];
        foreach ($sheets as $name => $rows) {
            if ($this->findHeader($rows) === null) {
                $seen[$name] = $this->firstTexts($rows);

                continue;
            }

            return ['sheet' => (string) $name] + $this->parse($rows);
        }

        $detail = collect($seen)->map(fn (array $texts, $name) => '"'.$name.'"'.($texts === [] ? ' (empty)' : ': '.implode(' | ', $texts)))->implode('; ');

        throw new RuntimeException('The header row was not found. The sheet needs a "Description" column and a "Qty" (or "Quantity") column in its first '
            .self::HEADER_SCAN_ROWS.' rows. Sheets looked at: '.$detail);
    }

    /**
     * @param  array<int, array<int, string>>  $rows  Rows keyed by sheet row number.
     * @return array{
     *     title: string,
     *     subtitle: ?string,
     *     preamble: array<int, string>,
     *     header_row: int,
     *     headers: array<int, string>,
     *     columns: array<string, ?int>,
     *     lines: array<int, array{kind: string, row: int, section: ?string, item_no: ?string, description: ?string, quantity: ?float, unit: ?string, brand: ?string, supplier: ?string, cells: array<int, string>}>
     * }
     */
    public function parse(array $rows): array
    {
        $found = $this->findHeader($rows);
        if ($found === null) {
            throw new RuntimeException('The header row was not found. The sheet needs a "Description" column and a "Qty" (or "Quantity") column in its first '
                .self::HEADER_SCAN_ROWS.' rows. First cells seen: '.implode(' | ', $this->firstTexts($rows)));
        }
        [$headerRow, $columns, $headerCells, $firstHeaderRow] = $found;

        $lastColumn = max(array_keys($headerCells));
        $headers = [];
        for ($i = 0; $i <= $lastColumn; $i++) {
            $headers[$i] = $headerCells[$i] ?? '';
        }

        $preamble = [];
        foreach ($rows as $number => $cells) {
            if ($number >= $firstHeaderRow) {
                break;
            }
            $preamble[] = implode(' ', $cells);
        }

        $lines = [];
        $section = null;
        foreach ($rows as $number => $cells) {
            if ($number <= $headerRow) {
                continue;
            }

            $description = $this->cell($cells, $columns['description']);
            $quantityText = $this->cell($cells, $columns['quantity']);
            $quantity = $this->quantity($quantityText);

            if ($description !== null && preg_match('/^(grand\s+)?(sub\s*-?\s*)?total\b/i', $description)) {
                continue;
            }

            if ($quantity === null && (count($cells) === 1 || $description === null)) {
                $text = trim(implode(' ', $cells));
                if ($text === '') {
                    continue;
                }
                $section = $text;
                $lines[] = [
                    'kind' => 'section', 'row' => $number, 'section' => $section, 'item_no' => null,
                    'description' => $text, 'quantity' => null, 'unit' => null, 'brand' => null, 'supplier' => null,
                    'cells' => $cells,
                ];

                continue;
            }

            if ($description === null) {
                continue;
            }

            $lines[] = [
                'kind' => 'item',
                'row' => $number,
                'section' => $section,
                'item_no' => $this->cell($cells, $columns['item_no']),
                'description' => $description,
                'quantity' => $quantity,
                'unit' => $this->cell($cells, $columns['unit']) ?? $this->unitFromQuantity($quantityText),
                'brand' => $this->cell($cells, $columns['brand']),
                'supplier' => $this->cell($cells, $columns['supplier']),
                'cells' => $cells,
            ];
        }

        if (collect($lines)->where('kind', 'item')->isEmpty()) {
            throw new RuntimeException('No item lines were found under the header row (row '.$headerRow.').');
        }

        return [
            'title' => $preamble[0] ?? 'Bill of Quantities',
            'subtitle' => $preamble[1] ?? null,
            'preamble' => $preamble,
            'header_row' => $headerRow,
            'headers' => $headers,
            'columns' => $columns,
            'lines' => $lines,
        ];
    }

    /**
     * Finds the header row: the first row (or pair of rows, for a header split over two rows
     * or with merged cells) that has a description column and a quantity column.
     *
     * @param  array<int, array<int, string>>  $rows
     * @return array{0: int, 1: array<string, ?int>, 2: array<int, string>, 3: int}|null
     *                                                                                   [last header row, columns, header cells, first header row]
     */
    private function findHeader(array $rows): ?array
    {
        $numbers = array_slice(array_keys($rows), 0, self::HEADER_SCAN_ROWS);
        foreach ($numbers as $i => $number) {
            $cells = $rows[$number];
            $single = $this->columnsFor($cells);
            $singleFound = $single['description'] !== null && $single['quantity'] !== null;

            // Header over two rows ("Description" above, "Qty | Unit" below, or merged cells).
            $next = $numbers[$i + 1] ?? null;
            if ($next !== null && $next === $number + 1 && ! $this->looksLikeData($rows[$next], $single)) {
                $combined = $cells;
                foreach ($rows[$next] as $c => $value) {
                    $combined[$c] = isset($combined[$c]) ? $combined[$c].' '.$value : $value;
                }
                ksort($combined);
                $columns = $this->columnsFor($combined);
                $combinedFound = $columns['description'] !== null && $columns['quantity'] !== null;
                if ($combinedFound && (! $singleFound || count(array_filter($columns, fn ($c) => $c !== null)) > count(array_filter($single, fn ($c) => $c !== null)))) {
                    return [$next, $columns, $combined, $number];
                }
            }

            if ($singleFound) {
                return [$number, $single, $cells, $number];
            }
        }

        return null;
    }

    /**
     * @param  array<int, string>  $cells
     * @return array<string, ?int>
     */
    private function columnsFor(array $cells): array
    {
        $columns = array_fill_keys(array_keys(self::COLUMN_NAMES), null);
        $taken = [];
        foreach (self::COLUMN_NAMES as $key => $names) {
            $bestRank = null;
            foreach ($cells as $index => $value) {
                if (isset($taken[$index]) || mb_strlen($value) > 60) {
                    continue;
                }
                $name = $this->normaliseHeader($value);
                foreach ($names as $rank => $pattern) {
                    $hit = str_starts_with($pattern, '/') ? (bool) preg_match($pattern, $name) : $name === $pattern;
                    if ($hit) {
                        if ($bestRank === null || $rank < $bestRank) {
                            $bestRank = $rank;
                            $columns[$key] = $index;
                        }
                        break;
                    }
                }
            }
            if ($columns[$key] !== null) {
                $taken[$columns[$key]] = true;
            }
        }

        return $columns;
    }

    /**
     * A row with a number under the quantity header is an item, not the second header row.
     *
     * @param  array<int, string>  $cells
     * @param  array<string, ?int>  $columns
     */
    private function looksLikeData(array $cells, array $columns): bool
    {
        if ($columns['quantity'] !== null && is_numeric(str_replace(',', '', $cells[$columns['quantity']] ?? ''))) {
            return true;
        }

        return $columns['item_no'] !== null && is_numeric($cells[$columns['item_no']] ?? '');
    }

    /**
     * @param  array<int, array<int, string>>  $rows
     * @return array<int, string>
     */
    private function firstTexts(array $rows): array
    {
        $texts = [];
        foreach ($rows as $cells) {
            foreach ($cells as $value) {
                $texts[] = '"'.mb_strimwidth(trim((string) preg_replace('/\s+/u', ' ', $value)), 0, 40, '…').'"';
                if (count($texts) >= 8) {
                    return $texts;
                }
            }
        }

        return $texts;
    }

    private function normaliseHeader(string $value): string
    {
        $value = mb_strtolower(str_replace(["\u{00A0}", "'", '’', '`'], [' ', '', '', ''], $value));
        $value = (string) preg_replace('/[^\p{L}\p{N}#]+/u', ' ', $value);

        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }

    /**
     * @param  array<int, string>  $cells
     */
    private function cell(array $cells, ?int $column): ?string
    {
        if ($column === null) {
            return null;
        }

        $value = trim($cells[$column] ?? '');

        return $value === '' ? null : $value;
    }

    private function quantity(?string $text): ?float
    {
        if ($text === null) {
            return null;
        }

        if (! preg_match('/-?\d[\d,]*(?:\.\d+)?|-?\.\d+/', $text, $m)) {
            return null;
        }

        $number = (float) str_replace(',', '', $m[0]);

        return $number > 0 ? $number : null;
    }

    private function unitFromQuantity(?string $text): ?string
    {
        if ($text === null || ! preg_match('/\d\s*([a-z]+\.?)\s*$/i', $text, $m)) {
            return null;
        }

        return $m[1];
    }
}
