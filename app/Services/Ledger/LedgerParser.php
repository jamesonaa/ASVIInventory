<?php

namespace App\Services\Ledger;

/**
 * Turns the raw tabs of the ASVI Inventory Ledger into a validated LedgerSnapshot.
 *
 * Columns are located by header name, so their order may change and extra columns are allowed.
 * A missing tab or column throws LedgerHeaderException. A bad row is skipped and listed in errors.
 */
class LedgerParser
{
    public const TAB_ITEMS = 'Items';
    public const TAB_LISTS = 'Lists';
    public const TAB_BEGINNING = 'Beginning Inventory';
    public const TAB_DELIVERIES = 'Deliveries';
    public const TAB_ISSUED = 'Issued';
    public const TAB_ADJUSTMENTS = 'Adjustments';
    public const TAB_STOCK_ON_HAND = 'Stock On Hand';

    /** Order in which movements of the same date are applied. */
    public const MOVEMENT_TABS = [self::TAB_BEGINNING, self::TAB_DELIVERIES, self::TAB_ISSUED, self::TAB_ADJUSTMENTS];

    public const REQUIRED_HEADERS = [
        self::TAB_ITEMS => ['Item Code', 'Particular', 'Specs', 'Unit', 'BOQ Part', 'Category', 'Brand', 'Model', 'Supplier', 'Reorder Level', 'Status'],
        self::TAB_LISTS => ['Projects', 'Adjustment Reasons', 'Units'],
        self::TAB_BEGINNING => ['Item Code', 'Opening Qty', 'Count Date', 'Counted By', 'Remarks'],
        self::TAB_DELIVERIES => ['Date', 'Item (pick from list)', 'Item Code', 'Qty Received', 'Supplier', 'DR / Invoice No.', 'Received By', 'Remarks'],
        self::TAB_ISSUED => ['Date', 'Item (pick from list)', 'Item Code', 'Qty Issued', 'Project', 'MRS / Ref No.', 'Issued To', 'Remarks'],
        self::TAB_ADJUSTMENTS => ['Date', 'Item (pick from list)', 'Item Code', 'Qty Change (+/-)', 'Reason', 'Approved By', 'Remarks'],
    ];

    public const OPTIONAL_HEADERS = [
        self::TAB_STOCK_ON_HAND => ['Item Code', 'On Hand'],
    ];

    /**
     * Per movement tab: [qty column, date column, handled-by column, type, is_opening, party column, party kind, reference column, reason column].
     */
    private const MOVEMENT_COLUMNS = [
        self::TAB_BEGINNING => ['qty' => 'Opening Qty', 'date' => 'Count Date', 'handled_by' => 'Counted By', 'type' => 'receive', 'opening' => true],
        self::TAB_DELIVERIES => ['qty' => 'Qty Received', 'date' => 'Date', 'handled_by' => 'Received By', 'type' => 'receive', 'opening' => false, 'supplier' => 'Supplier', 'reference' => 'DR / Invoice No.'],
        self::TAB_ISSUED => ['qty' => 'Qty Issued', 'date' => 'Date', 'handled_by' => 'Issued To', 'type' => 'issue', 'opening' => false, 'project' => 'Project', 'reference' => 'MRS / Ref No.'],
        self::TAB_ADJUSTMENTS => ['qty' => 'Qty Change (+/-)', 'date' => 'Date', 'handled_by' => 'Approved By', 'type' => 'adjustment', 'opening' => false, 'reason' => 'Reason'],
    ];

    /** @var list<array{tab:string,row:int,message:string}> */
    private array $errors = [];

    /**
     * @param  array<string, list<list<string>>>  $tabs
     */
    public function parse(array $tabs): LedgerSnapshot
    {
        $this->errors = [];

        $columns = [];
        foreach (self::REQUIRED_HEADERS as $tab => $headers) {
            if (! array_key_exists($tab, $tabs)) {
                throw new LedgerHeaderException("The \"{$tab}\" tab is missing from the Google Sheet.");
            }
            $columns[$tab] = $this->locateColumns($tab, $tabs[$tab][0] ?? [], $headers);
        }

        $stockOnHand = null;
        if (array_key_exists(self::TAB_STOCK_ON_HAND, $tabs)) {
            $sohColumns = $this->locateColumns(self::TAB_STOCK_ON_HAND, $tabs[self::TAB_STOCK_ON_HAND][0] ?? [], self::OPTIONAL_HEADERS[self::TAB_STOCK_ON_HAND]);
            $stockOnHand = $this->parseStockOnHand($tabs[self::TAB_STOCK_ON_HAND], $sohColumns);
        }

        $items = $this->parseItems($tabs[self::TAB_ITEMS], $columns[self::TAB_ITEMS]);
        [$projects, $reasons, $units] = $this->parseLists($tabs[self::TAB_LISTS], $columns[self::TAB_LISTS]);

        $movements = [];
        foreach (self::MOVEMENT_TABS as $tab) {
            array_push($movements, ...$this->parseMovements($tab, $tabs[$tab], $columns[$tab]));
        }

        return new LedgerSnapshot($items, $projects, $units, $reasons, $movements, $stockOnHand, $this->errors);
    }

    /**
     * @param  list<string>  $headerRow
     * @param  list<string>  $required
     * @return array<string, int> header => column index
     */
    private function locateColumns(string $tab, array $headerRow, array $required): array
    {
        $normalized = array_map(fn ($h) => mb_strtolower(trim((string) $h)), $headerRow);
        $found = [];
        $missing = [];

        foreach ($required as $header) {
            $index = array_search(mb_strtolower($header), $normalized, true);
            if ($index === false) {
                $missing[] = $header;
            } else {
                $found[$header] = $index;
            }
        }

        if ($missing !== []) {
            throw new LedgerHeaderException(sprintf(
                'The "%s" tab is missing the column(s): %s. Restore the header row in the Google Sheet; nothing was synced.',
                $tab,
                implode(', ', $missing)
            ));
        }

        return $found;
    }

    private function cell(array $row, array $columns, string $header): string
    {
        return trim((string) ($row[$columns[$header]] ?? ''));
    }

    private function nullable(string $value): ?string
    {
        return $value === '' ? null : $value;
    }

    private function error(string $tab, int $row, string $message): void
    {
        $this->errors[] = ['tab' => $tab, 'row' => $row, 'message' => $message];
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function parseItems(array $rows, array $c): array
    {
        $items = [];

        foreach (array_slice($rows, 1) as $i => $row) {
            $sheetRow = $i + 2;
            $code = strtoupper($this->cell($row, $c, 'Item Code'));
            if ($code === '') {
                continue;
            }

            if (isset($items[$code])) {
                $this->error(self::TAB_ITEMS, $sheetRow, "Duplicate Item Code {$code} (first used on row {$items[$code]['row']}); this row was ignored.");
                continue;
            }

            $name = $this->cell($row, $c, 'Particular');
            if ($name === '') {
                $this->error(self::TAB_ITEMS, $sheetRow, "Item {$code} has no Particular; it was not synced.");
                continue;
            }

            $reorder = $this->cell($row, $c, 'Reorder Level');
            $reorderLevel = $reorder === '' ? 0.0 : $this->number($reorder);
            if ($reorderLevel === null || $reorderLevel < 0) {
                $this->error(self::TAB_ITEMS, $sheetRow, "Item {$code} has an invalid Reorder Level \"{$reorder}\"; 0 was used.");
                $reorderLevel = 0.0;
            }

            $items[$code] = [
                'code' => $code,
                'name' => $name,
                'spec' => $this->nullable($this->cell($row, $c, 'Specs')),
                'unit' => $this->cell($row, $c, 'Unit'),
                'boq_part' => $this->nullable($this->cell($row, $c, 'BOQ Part')),
                'category' => $this->cell($row, $c, 'Category') ?: 'Uncategorized',
                'brand' => $this->nullable($this->cell($row, $c, 'Brand')),
                'model' => $this->nullable($this->cell($row, $c, 'Model')),
                'supplier' => $this->nullable($this->cell($row, $c, 'Supplier')),
                'reorder_level' => $reorderLevel,
                'active' => strcasecmp($this->cell($row, $c, 'Status'), 'Inactive') !== 0,
                'row' => $sheetRow,
            ];
        }

        return $items;
    }

    /**
     * @return array{0: list<string>, 1: list<string>, 2: list<string>}
     */
    private function parseLists(array $rows, array $c): array
    {
        $lists = ['Projects' => [], 'Adjustment Reasons' => [], 'Units' => []];

        foreach (array_slice($rows, 1) as $row) {
            foreach (array_keys($lists) as $header) {
                $value = $this->cell($row, $c, $header);
                if ($value !== '' && ! in_array($value, $lists[$header], true)) {
                    $lists[$header][] = $value;
                }
            }
        }

        return [$lists['Projects'], $lists['Adjustment Reasons'], $lists['Units']];
    }

    /**
     * @return array<string, float>
     */
    private function parseStockOnHand(array $rows, array $c): array
    {
        $onHand = [];
        foreach (array_slice($rows, 1) as $row) {
            $code = strtoupper($this->cell($row, $c, 'Item Code'));
            $value = $this->number($this->cell($row, $c, 'On Hand'));
            if ($code !== '' && $value !== null) {
                $onHand[$code] = $value;
            }
        }

        return $onHand;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function parseMovements(string $tab, array $rows, array $c): array
    {
        $spec = self::MOVEMENT_COLUMNS[$tab];
        $hasLabel = isset($c['Item (pick from list)']);
        $movements = [];

        foreach (array_slice($rows, 1) as $i => $row) {
            $sheetRow = $i + 2;
            $remarks = $this->cell($row, $c, 'Remarks');
            if (stripos($remarks, 'SAMPLE') === 0) {
                continue;
            }

            $code = strtoupper($this->cell($row, $c, 'Item Code'));
            $label = $hasLabel ? $this->cell($row, $c, 'Item (pick from list)') : '';
            if ($code === '' && $label !== '') {
                $code = strtoupper(trim(explode('|', $label, 2)[0]));
            }
            $qtyText = $this->cell($row, $c, $spec['qty']);
            $dateText = $this->cell($row, $c, $spec['date']);

            if ($tab === self::TAB_BEGINNING) {
                if ($qtyText === '' || $this->number($qtyText) === 0.0) {
                    continue;
                }
            } elseif ($code === '' && $qtyText === '' && $dateText === '') {
                continue;
            }

            if ($code === '') {
                $this->error($tab, $sheetRow, 'No item selected; the row was not synced.');
                continue;
            }

            $qty = $this->number($qtyText);
            if ($qty === null) {
                $this->error($tab, $sheetRow, "Quantity \"{$qtyText}\" for {$code} is not a number; the row was not synced.");
                continue;
            }
            if ($spec['type'] === 'adjustment' ? $qty == 0.0 : $qty <= 0) {
                $this->error($tab, $sheetRow, $spec['type'] === 'adjustment'
                    ? "Qty Change for {$code} is 0; the row was not synced."
                    : "Quantity for {$code} must be greater than 0; the row was not synced.");
                continue;
            }

            $date = $this->date($dateText);
            if ($date === null) {
                $this->error($tab, $sheetRow, "Missing or invalid date \"{$dateText}\" for {$code} (use mm/dd/yyyy); the row was not synced.");
                continue;
            }

            $movements[] = [
                'tab' => $tab,
                'row' => $sheetRow,
                'item_code' => $code,
                'date' => $date,
                'quantity' => $qty,
                'type' => $spec['type'],
                'is_opening' => $spec['opening'],
                'supplier' => isset($spec['supplier']) ? $this->nullable($this->cell($row, $c, $spec['supplier'])) : null,
                'project' => isset($spec['project']) ? $this->nullable($this->cell($row, $c, $spec['project'])) : null,
                'reference' => isset($spec['reference']) ? $this->nullable($this->cell($row, $c, $spec['reference'])) : null,
                'handled_by' => $this->nullable($this->cell($row, $c, $spec['handled_by'])),
                'reason' => isset($spec['reason']) ? $this->nullable($this->cell($row, $c, $spec['reason'])) : null,
                'notes' => $this->nullable($remarks),
            ];
        }

        return $movements;
    }

    private function number(string $text): ?float
    {
        $clean = str_replace([',', ' '], '', $text);
        if ($clean === '' || ! is_numeric($clean)) {
            return null;
        }

        return round((float) $clean, 2);
    }

    /**
     * Accepts mm/dd/yyyy (with or without leading zeros), yyyy-mm-dd, or a Sheets date serial.
     */
    private function date(string $text): ?string
    {
        if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $text, $m)) {
            [$month, $day, $year] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('#^(\d{4})-(\d{2})-(\d{2})$#', $text, $m)) {
            [$year, $month, $day] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('#^\d{5}(\.\d+)?$#', $text)) {
            return (new \DateTimeImmutable('1899-12-30'))->modify('+'.(int) $text.' days')->format('Y-m-d');
        } else {
            return null;
        }

        return checkdate($month, $day, $year) ? sprintf('%04d-%02d-%02d', $year, $month, $day) : null;
    }
}
