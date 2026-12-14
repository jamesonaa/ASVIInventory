<?php

namespace App\Services\Bom;

use App\Models\BomImport;
use App\Models\BomLine;

/**
 * Builds the downloadable result: the uploaded BOQ in its own layout (title, sections, every
 * original column) with the stock columns added and each line filled green / amber / red /
 * grey, plus a "To buy" sheet. Also a CSV of the same main table.
 */
class BomExporter
{
    private const ADDED_HEADERS = ['ASVI code', 'Matched item', 'Stock unit', 'Available now', 'Short by', 'Status', 'Note'];

    public function __construct(private readonly BomComparison $comparison) {}

    public function xlsx(BomImport $import, string $path): void
    {
        $result = $this->comparison->compare($import);
        $headers = $this->originalHeaders($import);
        $width = count($headers);
        $columns = $import->columns ?? [];

        $rows = [];
        foreach ($import->preamble ?? [] as $i => $text) {
            $rows[] = [[$text, $i === 0 ? 'title' : 'subtitle']];
        }
        $s = $result['summary'];
        $rows[] = [['Stock check '.now()->format('M j, Y g:i A').' · '
            .$s[BomComparison::IN_STOCK].' in stock · '.$s[BomComparison::PARTIAL].' partly · '
            .$s[BomComparison::OUT].' out of stock · '.$s[BomComparison::UNMATCHED].' not in catalog'
            .' (of '.$s['items'].' lines). Available = on hand minus reserved.', 'note']];
        $rows[] = [];

        $headerRow = [];
        foreach (array_merge($headers, self::ADDED_HEADERS) as $text) {
            $headerRow[] = [$text, 'header'];
        }
        $rows[] = $headerRow;
        $freeze = count($rows);

        foreach ($result['rows'] as $row) {
            /** @var BomLine $line */
            $line = $row['line'];
            if ($row['kind'] === BomLine::KIND_SECTION) {
                $cells = [];
                for ($c = 0; $c < $width + count(self::ADDED_HEADERS); $c++) {
                    $cells[] = [$c === 0 ? $line->description : '', 'section'];
                }
                $rows[] = $cells;

                continue;
            }

            $style = $this->styleFor($row['status']);
            $cells = [];
            for ($c = 0; $c < $width; $c++) {
                $value = $line->cells[$c] ?? ($line->cells[(string) $c] ?? '');
                if ($c === ($columns['quantity'] ?? -1) && $line->quantity !== null) {
                    $value = (float) $line->quantity;
                } elseif (is_string($value) && preg_match('/^-?(0|[1-9]\d{0,14})(\.\d+)?$/', $value)) {
                    $value = (float) $value; // numbers stay numbers, as in the uploaded sheet
                }
                $cells[] = [$value, $style];
            }
            foreach ($this->addedValues($row) as $value) {
                $cells[] = [$value, $style];
            }
            $rows[] = $cells;
        }

        $rows[] = [];
        $rows[] = [['Legend', 'bold']];
        foreach ([BomComparison::IN_STOCK => 'Enough stock for the full quantity',
            BomComparison::PARTIAL => 'Some stock, not enough (see Short by)',
            BomComparison::OUT => 'Matched item, nothing available',
            BomComparison::UNMATCHED => 'No matching item in the ASVI catalog'] as $status => $meaning) {
            $rows[] = [[BomComparison::STATUSES[$status]['label'], $this->styleFor($status)], [$meaning, 'default']];
        }

        $widths = [];
        foreach ($headers as $c => $text) {
            $widths[$c] = $c === ($columns['description'] ?? -1) ? 42 : max(9, min(30, mb_strlen($text) + 4));
        }
        foreach ([12, 44, 10, 12, 10, 15, 30] as $i => $w) {
            $widths[$width + $i] = $w;
        }

        $writer = new XlsxWriter;
        $writer->addSheet('BOM check', $rows, $widths, $freeze);
        $writer->addSheet('To buy', $this->toBuyRows($result['to_buy']), [26, 8, 42, 10, 8, 12, 10, 15, 12, 44, 22, 28], 1);
        $writer->save($path);
    }

    /**
     * @return array<int, array<int, string>>
     */
    public function csvRows(BomImport $import): array
    {
        $result = $this->comparison->compare($import);
        $headers = $this->originalHeaders($import);
        $width = count($headers);

        $rows = [array_merge($headers, self::ADDED_HEADERS)];
        foreach ($result['rows'] as $row) {
            $line = $row['line'];
            if ($row['kind'] === BomLine::KIND_SECTION) {
                $rows[] = array_merge([(string) $line->description], array_fill(0, $width + count(self::ADDED_HEADERS) - 1, ''));

                continue;
            }
            $cells = [];
            for ($c = 0; $c < $width; $c++) {
                $cells[] = (string) ($line->cells[$c] ?? ($line->cells[(string) $c] ?? ''));
            }
            $rows[] = array_merge($cells, array_map(fn ($v) => is_float($v) ? BomComparison::formatQuantity($v) : (string) $v, $this->addedValues($row)));
        }

        return $rows;
    }

    /**
     * @return array<int, string>
     */
    private function originalHeaders(BomImport $import): array
    {
        $headers = array_values(array_map('strval', $import->headers ?? []));

        return $headers === [] ? ['Description', 'Qty', 'Unit'] : $headers;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<int, string|float>
     */
    private function addedValues(array $row): array
    {
        $item = $row['item'];
        $note = [];
        if ($row['unit_mismatch']) {
            $note[] = 'Unit differs: BOQ '.$row['line']->unit.', stock in '.$item->unit;
        }
        if ($row['confidence'] === 'check') {
            $note[] = 'Match to be checked';
        }

        return [
            $item?->sku ?? '',
            $item?->name ?? '',
            $item?->unit ?? '',
            $row['available'] ?? '',
            $row['short'] > 0 ? (float) $row['short'] : '',
            $row['status_label'],
            implode('; ', $note),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $toBuy
     * @return array<int, array<int, array{0: mixed, 1?: string}|null>>
     */
    private function toBuyRows(array $toBuy): array
    {
        $rows = [[
            ['Section', 'header'], ['Item No.', 'header'], ['Description', 'header'], ['Required', 'header'], ['Unit', 'header'],
            ['Available now', 'header'], ['Short by', 'header'], ['Status', 'header'], ['ASVI code', 'header'],
            ['Matched item', 'header'], ['Brand (BOQ)', 'header'], ['Supplier (BOQ)', 'header'],
        ]];

        foreach ($toBuy as $row) {
            $line = $row['line'];
            $style = $this->styleFor($row['status']);
            $rows[] = array_map(fn ($v) => [$v, $style], [
                (string) $line->section, (string) $line->item_no, (string) $line->description,
                $row['required'] ?? '', (string) $line->unit, $row['available'] ?? '', (float) $row['short'],
                $row['status_label'], $row['item']?->sku ?? '', $row['item']?->name ?? '',
                (string) $line->brand, (string) $line->supplier,
            ]);
        }

        if (count($rows) === 1) {
            $rows[] = [['Nothing to buy: every line is in stock.', 'note']];
        }

        return $rows;
    }

    private function styleFor(string $status): string
    {
        return match ($status) {
            BomComparison::IN_STOCK => 'in_stock',
            BomComparison::PARTIAL => 'partial',
            BomComparison::OUT => 'out',
            default => 'grey',
        };
    }
}
