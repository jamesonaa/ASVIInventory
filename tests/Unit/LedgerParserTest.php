<?php

namespace Tests\Unit;

use App\Services\Ledger\ExportFileLedgerSource;
use App\Services\Ledger\LedgerHeaderException;
use App\Services\Ledger\LedgerParser;
use PHPUnit\Framework\TestCase;

class LedgerParserTest extends TestCase
{
    private function tabs(): array
    {
        return (new ExportFileLedgerSource(__DIR__.'/../Fixtures/asvi_ledger_export.txt'))->fetch();
    }

    public function test_export_file_source_reads_all_tabs(): void
    {
        $tabs = $this->tabs();

        foreach (['Stock On Hand', 'Beginning Inventory', 'Deliveries', 'Issued', 'Adjustments', 'Items', 'Lists'] as $tab) {
            $this->assertArrayHasKey($tab, $tabs);
        }
        $this->assertSame('Item Code', $tabs['Items'][0][0]);
        $this->assertCount(484, $tabs['Items']);
    }

    public function test_parses_all_483_items(): void
    {
        $s = (new LedgerParser)->parse($this->tabs());

        $this->assertCount(483, $s->items);
        $this->assertSame('A. MAIN COMPONENTS', $s->items['ASVI-001']['boq_part']);
        $this->assertSame('Solar Panels', $s->items['ASVI-001']['category']);
        $this->assertSame('IAN SOLAR', $s->items['ASVI-001']['supplier']);
        $this->assertSame('IAN SOLAR IAN670-132BCDGF - Solar Panel', $s->items['ASVI-001']['name']);
        $this->assertSame('670W N-Type Bifacial BC', $s->items['ASVI-001']['spec']);
        $this->assertSame(20.0, $s->items['ASVI-001']['reorder_level']);
        $this->assertTrue($s->items['ASVI-001']['active']);
        $this->assertNull($s->items['ASVI-481']['spec']);
        $this->assertSame([], $s->errors);
    }

    public function test_skips_sample_rows(): void
    {
        $s = (new LedgerParser)->parse($this->tabs());

        $this->assertSame([], $s->movements);
    }

    public function test_lists(): void
    {
        $s = (new LedgerParser)->parse($this->tabs());

        $this->assertCount(15, $s->projects);
        $this->assertContains('Sto. Nino', $s->projects);
        $this->assertContains('Dr. Jhiao', $s->projects);
        $this->assertSame(['pc', 'unit', 'set', 'pair', 'm', 'roll', 'box', 'pack', 'tube', 'lot'], $s->units);
        $this->assertCount(6, $s->adjustmentReasons);
    }

    public function test_stock_on_hand_is_read(): void
    {
        $s = (new LedgerParser)->parse($this->tabs());

        $this->assertSame(39.0, $s->stockOnHand['ASVI-001']);
        $this->assertSame(-1.0, $s->stockOnHand['ASVI-412']);
    }

    public function test_parses_non_sample_movement(): void
    {
        $tabs = $this->tabs();
        $tabs['Adjustments'][1][7] = 'cracked glass';

        $s = (new LedgerParser)->parse($tabs);

        $this->assertCount(1, $s->movements);
        $m = $s->movements[0];
        $this->assertSame('Adjustments', $m['tab']);
        $this->assertSame(2, $m['row']);
        $this->assertSame('ASVI-001', $m['item_code']);
        $this->assertSame('adjustment', $m['type']);
        $this->assertSame(-1.0, $m['quantity']);
        $this->assertSame('Damaged', $m['reason']);
        $this->assertSame('Operations Manager', $m['handled_by']);
        $this->assertSame('2026-12-04', $m['date']);
    }

    public function test_parses_each_movement_tab(): void
    {
        $tabs = $this->tabs();
        $tabs['Beginning Inventory'][1][7] = '';
        $tabs['Deliveries'][1][8] = '';
        $tabs['Issued'][1][8] = '';

        $s = (new LedgerParser)->parse($tabs);
        $byTab = [];
        foreach ($s->movements as $m) {
            $byTab[$m['tab']] = $m;
        }

        $this->assertTrue($byTab['Beginning Inventory']['is_opening']);
        $this->assertSame(40.0, $byTab['Beginning Inventory']['quantity']);
        $this->assertSame('2026-12-01', $byTab['Beginning Inventory']['date']);
        $this->assertSame('receive', $byTab['Deliveries']['type']);
        $this->assertSame('IAN SOLAR', $byTab['Deliveries']['supplier']);
        $this->assertSame('DR-10231', $byTab['Deliveries']['reference']);
        $this->assertSame('issue', $byTab['Issued']['type']);
        $this->assertSame(36.0, $byTab['Issued']['quantity']);
        $this->assertSame('STALLION', $byTab['Issued']['project']);
        $this->assertSame('Site engineer', $byTab['Issued']['handled_by']);
    }

    public function test_rejects_missing_header(): void
    {
        $tabs = $this->tabs();
        $tabs['Issued'][0][4] = 'Quantity';

        $this->expectException(LedgerHeaderException::class);
        $this->expectExceptionMessageMatches('/Issued.*Qty Issued/');

        (new LedgerParser)->parse($tabs);
    }

    public function test_rejects_missing_tab(): void
    {
        $tabs = $this->tabs();
        unset($tabs['Deliveries']);

        $this->expectException(LedgerHeaderException::class);
        $this->expectExceptionMessageMatches('/Deliveries/');

        (new LedgerParser)->parse($tabs);
    }

    public function test_label_fallback_when_code_blank(): void
    {
        $tabs = $this->tabs();
        $tabs['Deliveries'][2][2] = '';
        $tabs['Deliveries'][2][8] = '';

        $s = (new LedgerParser)->parse($tabs);

        $this->assertSame('ASVI-380', $s->movements[0]['item_code']);
    }

    public function test_bad_date_and_zero_qty_become_row_errors(): void
    {
        $tabs = $this->tabs();
        $tabs['Deliveries'][1][0] = '31/31/2026';
        $tabs['Deliveries'][1][8] = '';
        $tabs['Deliveries'][2][4] = '0';
        $tabs['Deliveries'][2][8] = '';

        $s = (new LedgerParser)->parse($tabs);

        $this->assertSame([], $s->movements);
        $this->assertCount(2, $s->errors);
        $this->assertSame(['tab' => 'Deliveries', 'row' => 2], array_intersect_key($s->errors[0], ['tab' => 1, 'row' => 1]));
        $this->assertStringContainsString('date', strtolower($s->errors[0]['message']));
        $this->assertSame(3, $s->errors[1]['row']);
    }

    public function test_accepts_dates_without_leading_zeros_and_numbers_with_commas(): void
    {
        $tabs = $this->tabs();
        $tabs['Deliveries'][1][0] = '1/5/2027';
        $tabs['Deliveries'][1][4] = '1,200';
        $tabs['Deliveries'][1][8] = '';

        $s = (new LedgerParser)->parse($tabs);

        $this->assertSame('2027-01-05', $s->movements[0]['date']);
        $this->assertSame(1200.0, $s->movements[0]['quantity']);
    }

    public function test_blank_rows_are_ignored_and_row_numbers_kept(): void
    {
        $tabs = $this->tabs();
        $tabs['Issued'][1] = [];
        $tabs['Issued'][2][8] = '';

        $s = (new LedgerParser)->parse($tabs);

        $this->assertCount(1, $s->movements);
        $this->assertSame(3, $s->movements[0]['row']);
    }
}
