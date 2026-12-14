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
    private const HEADER_SCAN_ROWS = 30;

    /** @var array<string, array<int, string>> */
    private const COLUMN_NAMES = [
        'description' => ['description', 'item description', 'particulars', 'particular', 'materials', 'material', 'material description', 'item name', 'items', 'item'],
        'quantity' => ['qty', 'qty.', 'quantity', "q'ty", 'qnty', 'no. of units', 'required qty', 'total qty'],
        'unit' => ['unit', 'units', 'uom', 'u/m', 'unit of measure', 'unit of measurement'],
        'item_no' => ['item no.', 'item no', 'item #', 'no.', 'no', '#', 'line', 'line no.', 'ref', 'ref.'],
        'brand' => ['brand', 'brand/make', 'make', 'manufacturer'],
        'supplier' => ['supplier', 'suppliers', 'vendor', 'source'],
    ];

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
        [$headerRow, $columns] = $this->findHeader($rows);

        $headerCells = $rows[$headerRow];
        $lastColumn = max(array_keys($headerCells));
        $headers = [];
        for ($i = 0; $i <= $lastColumn; $i++) {
            $headers[$i] = $headerCells[$i] ?? '';
        }

        $preamble = [];
        foreach ($rows as $number => $cells) {
            if ($number >= $headerRow) {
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
     * @param  array<int, array<int, string>>  $rows
     * @return array{0: int, 1: array<string, ?int>}
     */
    private function findHeader(array $rows): array
    {
        $scanned = 0;
        foreach ($rows as $number => $cells) {
            if (++$scanned > self::HEADER_SCAN_ROWS) {
                break;
            }

            // For each column kind, the header whose name is earliest in its list wins, so a
            // sheet with both "Item" and "Description" uses "Description".
            $columns = array_fill_keys(array_keys(self::COLUMN_NAMES), null);
            $rank = [];
            $taken = [];
            foreach (self::COLUMN_NAMES as $key => $names) {
                foreach ($cells as $index => $value) {
                    if (isset($taken[$index])) {
                        continue;
                    }
                    $position = array_search($this->normaliseHeader($value), $names, true);
                    if ($position !== false && (! isset($rank[$key]) || $position < $rank[$key])) {
                        $rank[$key] = $position;
                        $columns[$key] = $index;
                    }
                }
                if ($columns[$key] !== null) {
                    $taken[$columns[$key]] = true;
                }
            }

            if ($columns['description'] !== null && $columns['quantity'] !== null) {
                return [$number, $columns];
            }
        }

        throw new RuntimeException('The header row was not found. The sheet needs a "Description" column and a "Qty" (or "Quantity") column near the top.');
    }

    private function normaliseHeader(string $value): string
    {
        return trim((string) preg_replace('/\s+/', ' ', mb_strtolower($value)));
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
