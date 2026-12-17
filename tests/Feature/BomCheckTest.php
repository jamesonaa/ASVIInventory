<?php

namespace Tests\Feature;

use App\Models\BomAlias;
use App\Models\BomImport;
use App\Models\BomLine;
use App\Models\Category;
use App\Models\Item;
use App\Models\Role;
use App\Models\User;
use App\Services\Bom\BomComparison;
use App\Services\Bom\BoqParser;
use App\Services\Bom\SpreadsheetReader;
use App\Services\Bom\XlsxWriter;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class BomCheckTest extends TestCase
{
    use RefreshDatabase;

    private Item $panel;

    private Item $inverter;

    private Item $battery;

    private Item $rail;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed(RoleSeeder::class);

        $main = Category::query()->create(['name' => 'Solar Panels', 'code' => 'SPN', 'boq_part' => 'A. MAIN COMPONENTS']);
        $inverters = Category::query()->create(['name' => 'Inverters', 'code' => 'INV', 'boq_part' => 'A. MAIN COMPONENTS']);
        $mounting = Category::query()->create(['name' => 'Mounting Accessories', 'code' => 'MNT', 'boq_part' => 'B. MOUNTING SYSTEM']);

        $this->panel = $this->item('ASVI-001', 'JINKO JKM620N-78HL4 - Solar Panel', '620W N-Type Bifacial', 'pc', $main, 100);
        $this->item('ASVI-002', 'JA SOLAR JAM66D45 625 LB - Solar Panel', '625W N-Type Bifacial', 'pc', $main, 500);
        $this->inverter = $this->item('ASVI-051', 'SOLIS S6-EH1P12K03-NV-YD-L - Hybrid On-Grid Inverter, Single Phase', '12 kW', 'unit', $inverters, 1);
        $this->item('ASVI-049', 'SOLIS S6-EH1P8K-L-PLUS - Hybrid On-Grid Inverter, Single Phase', '8 kW', 'unit', $inverters, 9);
        $this->battery = $this->item('ASVI-111', 'DYNESS PowerBrick SC - Low Voltage LiFePO4 Battery', '51.2V 314Ah; 16 kWh', 'unit', $main, 0);
        $this->rail = $this->item('ASVI-166', 'UNIVERSE (UI) PRTS-UI-R13-2400 - PV Rail R13', '2400mm extruded aluminum', 'pc', $mounting, 200);
        $this->item('ASVI-197', 'UNIVERSE (UI) PRTS-UI-GL - Grounding Lug', 'SUS304', 'pc', $mounting, 50);
    }

    public function test_reader_and_parser_follow_the_boq_layout(): void
    {
        $path = $this->boqFile();
        $sheet = (new SpreadsheetReader)->read($path, 'xlsx');
        $parsed = (new BoqParser)->parse($sheet['rows']);

        $this->assertSame('BOQ', $sheet['sheet']);
        $this->assertSame('BILL OF QUANTITIES (BOQ)', $parsed['title']);
        $this->assertSame('52kWp DOH RIETA – Option A (Hybrid System)', $parsed['subtitle']);
        $this->assertSame(4, $parsed['header_row']);
        $this->assertSame(['Item No.', 'Description', 'Qty', 'Unit', 'BRAND', 'SUPPLIER'], $parsed['headers']);
        $this->assertSame(['A. MAIN COMPONENTS', 'B. MOUNTING SYSTEM', 'D. WIRES & CONDUITS'],
            collect($parsed['lines'])->where('kind', 'section')->pluck('description')->all());

        $items = collect($parsed['lines'])->where('kind', 'item')->values();
        $this->assertCount(7, $items);
        $this->assertSame('620W PV Panel', $items[0]['description']);
        $this->assertSame(84.0, $items[0]['quantity']);
        $this->assertSame('pcs', $items[0]['unit']);
        $this->assertSame('JINKO/JA/SERAPHIM', $items[0]['brand']);
        $this->assertSame('A. MAIN COMPONENTS', $items[0]['section']);
        $this->assertSame('Twincore PV Cable 6mm²', $items[6]['description']);
        $this->assertSame(600.0, $items[6]['quantity']);
    }

    public function test_upload_matches_lines_and_colours_them_by_stock(): void
    {
        $user = $this->user(Role::SLUG_ADMIN);

        $this->actingAs($user)->get(route('bom.index'))->assertOk()->assertSee('Check BOQ against stock');

        $response = $this->actingAs($user)->post(route('bom.store'), [
            'file' => $this->upload(),
        ]);

        $import = BomImport::query()->firstOrFail();
        $response->assertRedirect(route('bom.show', $import));
        $this->assertSame('52kWp DOH RIETA – Option A (Hybrid System)', $import->subtitle);
        $this->assertNotNull($import->stored_path);
        Storage::disk('local')->assertExists($import->stored_path);

        $lines = $import->lines()->where('kind', BomLine::KIND_ITEM)->get()->keyBy('description');
        $this->assertSame($this->panel->id, $lines['620W PV Panel']->item_id, 'picks the 620W panel, not the 625W one');
        $this->assertSame($this->inverter->id, $lines['Hybrid Inverter 12kW']->item_id, 'picks the 12 kW inverter, not the 8 kW');
        $this->assertSame($this->battery->id, $lines['Battery 51.2V 314AH']->item_id);
        $this->assertSame($this->rail->id, $lines['Railings 2.4 meters']->item_id, '2.4 m = 2400 mm');
        $this->assertNull($lines['Cable Tie']->item_id);
        $this->assertNull($lines['Twincore PV Cable 6mm²']->item_id);

        $page = $this->actingAs($user)->get(route('bom.show', $import))->assertOk();
        $page->assertSee('bom-line is-in_stock', false)      // 84 panels, 100 available
            ->assertSee('bom-line is-partial', false)        // 3 inverters, 1 available
            ->assertSee('bom-line is-out', false)            // 3 batteries, 0 available
            ->assertSee('bom-line is-unmatched', false)      // cable tie
            ->assertSee('Partly in stock')
            ->assertSee('To buy: 5 lines')                        // inverter, battery, lug short, cable tie, PV cable
            ->assertDontSee('Unit differs');                 // pcs and unit are both counts

        // Reserved stock is not available.
        $this->panel->forceFill(['reserved_stock' => 50])->save();
        $this->actingAs($user)->get(route('bom.show', $import))->assertOk()
            ->assertSee('id="line-'.$lines['620W PV Panel']->id.'"', false);
        $this->assertSame('partial', app(BomComparison::class)->compareLine($lines['620W PV Panel']->fresh('item'))['status']);
    }

    public function test_excel_and_csv_exports_keep_the_layout_and_the_colours(): void
    {
        $user = $this->user(Role::SLUG_ADMIN);
        $this->actingAs($user)->post(route('bom.store'), ['file' => $this->upload()]);
        $import = BomImport::query()->firstOrFail();

        $response = $this->actingAs($user)->get(route('bom.export', [$import, 'xlsx']))->assertOk();
        $this->assertStringContainsString('.xlsx', (string) $response->headers->get('content-disposition'));
        $file = $response->getFile()->getPathname();
        $copy = tempnam(sys_get_temp_dir(), 'bomt');
        copy($file, $copy);

        // Every font in the download is Times New Roman.
        $zip = new ZipArchive;
        $zip->open($copy);
        $styles = (string) $zip->getFromName('xl/styles.xml');
        $zip->close();
        $this->assertSame(5, substr_count($styles, '<name val="Times New Roman"/>'));
        $this->assertStringNotContainsString('Calibri', $styles);

        $sheet = (new SpreadsheetReader)->read($copy, 'xlsx');
        $rows = array_values($sheet['rows']);
        $this->assertSame('BILL OF QUANTITIES (BOQ)', $rows[0][0]);
        $this->assertSame('52kWp DOH RIETA – Option A (Hybrid System)', $rows[1][0]);
        $header = collect($rows)->first(fn ($r) => ($r[1] ?? null) === 'Description');
        $this->assertSame(['Item No.', 'Description', 'Qty', 'Unit', 'BRAND', 'SUPPLIER', 'ASVI code', 'Matched item', 'Stock unit', 'Available now', 'Short by', 'Status', 'Note'], array_values($header));
        $panelRow = collect($rows)->first(fn ($r) => ($r[1] ?? null) === '620W PV Panel');
        $this->assertSame(['1', '620W PV Panel', '84', 'pcs', 'JINKO/JA/SERAPHIM', 'IAN SOLAR/PHOTONERGY', 'ASVI-001'], array_slice(array_values($panelRow), 0, 7));
        $this->assertSame('In stock', $panelRow[11]);
        $inverterRow = collect($rows)->first(fn ($r) => ($r[1] ?? null) === 'Hybrid Inverter 12kW');
        $this->assertSame('2', $inverterRow[10]);
        $this->assertSame('Partly in stock', $inverterRow[11]);

        // Fills: green, amber, red and grey styles are used; a second "To buy" sheet exists.
        $zip = new ZipArchive;
        $zip->open($copy);
        $xml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $this->assertStringContainsString('FFC6EFCE', (string) $zip->getFromName('xl/styles.xml'));
        foreach (['s="6"', 's="7"', 's="8"', 's="9"'] as $style) {
            $this->assertStringContainsString($style, (string) $xml);
        }
        $this->assertStringContainsString('To buy', (string) $zip->getFromName('xl/workbook.xml'));
        $zip->close();
        @unlink($copy);

        $csv = $this->actingAs($user)->get(route('bom.export', [$import, 'csv']))->assertOk()->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('Partly in stock', $csv);
        $this->assertStringContainsString('A. MAIN COMPONENTS', $csv);

        $this->actingAs($user)->get(route('bom.print', $import))->assertOk()->assertSee('Out of stock');
    }

    public function test_a_corrected_match_is_remembered_for_the_next_boq(): void
    {
        $user = $this->user(Role::SLUG_ADMIN);
        $this->actingAs($user)->post(route('bom.store'), ['file' => $this->upload()]);
        $first = BomImport::query()->firstOrFail();
        $tie = $first->lines()->where('description', 'Cable Tie')->firstOrFail();
        $lug = Item::query()->where('sku', 'ASVI-197')->firstOrFail();

        $this->actingAs($user)->from(route('bom.show', $first))
            ->patch(route('bom.lines.update', [$first, $tie]), ['action' => 'match', 'item' => 'ASVI-197 — '.$lug->name])
            ->assertRedirect(route('bom.show', $first).'#line-'.$tie->id);

        $this->assertSame($lug->id, $tie->fresh()->item_id);
        $this->assertSame(BomLine::SOURCE_MANUAL, $tie->fresh()->match_source);
        $this->assertSame($lug->id, BomAlias::query()->where('description_key', 'cable tie')->value('item_id'));

        // Marking a line "not in our catalog" is remembered too.
        $cable = $first->lines()->where('description', 'Twincore PV Cable 6mm²')->firstOrFail();
        $this->actingAs($user)->patch(route('bom.lines.update', [$first, $cable]), ['action' => 'none'])->assertRedirect();

        $this->actingAs($user)->post(route('bom.store'), ['file' => $this->upload()]);
        $second = BomImport::query()->latest('id')->firstOrFail();
        $this->assertNotSame($first->id, $second->id);
        $secondTie = $second->lines()->where('description', 'Cable Tie')->firstOrFail();
        $this->assertSame($lug->id, $secondTie->item_id);
        $this->assertSame(BomLine::SOURCE_ALIAS, $secondTie->match_source);
        $this->assertSame(BomLine::SOURCE_NONE, $second->lines()->where('description', 'Twincore PV Cable 6mm²')->value('match_source'));

        // An unknown item code is refused.
        $this->actingAs($user)->patch(route('bom.lines.update', [$first, $tie]), ['action' => 'match', 'item' => 'NOPE-1'])
            ->assertSessionHasErrors('item');
    }

    public function test_bad_files_and_roles(): void
    {
        $staff = $this->user(Role::SLUG_ADMIN);

        $this->actingAs($staff)->post(route('bom.store'), [
            'file' => UploadedFile::fake()->createWithContent('old.xls', 'not really excel'),
        ])->assertSessionHasErrors(['file' => 'Old Excel files (.xls) cannot be read. In Excel, choose File › Save As › Excel Workbook (.xlsx), then upload that file.']);

        $this->actingAs($staff)->post(route('bom.store'), [
            'file' => UploadedFile::fake()->createWithContent('list.csv', "Name,Price\nA,1\n"),
        ])->assertSessionHasErrors('file');

        $csv = "Item No.,Description,Qty,Unit\n,A. MAIN COMPONENTS,,\n1,Hybrid Inverter 12kW,2,pcs\n";
        $this->actingAs($staff)->post(route('bom.store'), [
            'file' => UploadedFile::fake()->createWithContent('boq.csv', $csv),
        ])->assertRedirect();
        $this->assertSame($this->inverter->id, BomLine::query()->where('kind', 'item')->value('item_id'));

        $this->assertSame(0, BomImport::query()->whereNull('stored_path')->count());
        $this->assertSame(1, BomImport::query()->count());

        $crew = $this->user(Role::SLUG_CREW_LEAD);
        $this->actingAs($crew)->get(route('bom.index'))->assertForbidden();

        $this->actingAs($this->user(Role::SLUG_ADMIN))->get(route('portal.index'))->assertOk()->assertSee('BOM Check');

        // BOM Check is Admin only: Staff and Warehouse Staff get no page and no menu link.
        foreach ([Role::SLUG_STAFF, Role::SLUG_WAREHOUSE] as $slug) {
            $other = $this->user($slug);
            $this->actingAs($other)->get(route('bom.index'))->assertForbidden();
            $this->actingAs($other)->post(route('bom.store'), [])->assertForbidden();
            $this->actingAs($other)->get(route('items.index'))->assertOk()->assertDontSee('href="'.route('bom.index').'"', false);
        }
    }

    public function test_header_is_found_on_a_later_sheet_with_other_names_and_two_rows(): void
    {
        $h = fn (string $v) => [$v, 'header'];
        $path = tempnam(sys_get_temp_dir(), 'boq').'.xlsx';
        (new XlsxWriter)
            ->addSheet('Cover', [[['APOLLO SOLAR VENTURES INC.', 'title']], [['Proposal for a hybrid system']]])
            ->addSheet('Materials', [
                [['PROJECT: Sample Rooftop', 'title']],
                [],
                [null, null, $h('ITEM'), $h("ITEM DESCRIPTION /\nSPECIFICATION"), $h('QUANTITY'), $h('')],
                [null, null, $h('NO.'), $h(''), $h('(req\'d)'), $h('U/M')],
                [null, null, ['I. MAIN EQUIPMENT']],
                [null, null, ['1'], ['Hybrid Inverter 12kW'], ['2'], ['units']],
                [null, null, ['2'], ['Railings 2.4 meters'], ['10'], ['pcs']],
                [null, null, null, ['TOTAL'], ['12']],
            ])
            ->save($path);

        $user = $this->user(Role::SLUG_ADMIN);
        $this->actingAs($user)->post(route('bom.store'), [
            'file' => new UploadedFile($path, 'proposal.xlsx', null, null, true),
        ])->assertSessionHasNoErrors()->assertRedirect();

        $import = BomImport::query()->firstOrFail();
        $this->assertSame('Materials', $import->sheet_name);
        $this->assertSame(4, $import->header_row);
        $lines = $import->lines()->get();
        $this->assertSame(['section', 'item', 'item'], $lines->pluck('kind')->all());
        $this->assertSame('I. MAIN EQUIPMENT', $lines[1]->section);
        $this->assertSame('2.000', (string) $lines[1]->quantity);
        $this->assertSame('units', $lines[1]->unit);
        $this->assertSame('1', $lines[1]->item_no);
        $this->assertSame($this->inverter->id, $lines[1]->item_id);
        $this->assertSame($this->rail->id, $lines[2]->item_id);
    }

    public function test_a_sheet_without_a_header_says_what_was_looked_at(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'boq').'.xlsx';
        (new XlsxWriter)
            ->addSheet('Summary', [[['Total cost']], [['PHP 1,200,000']]])
            ->addSheet('Prices', [[['Part'], ['Price']], [['Panel'], [9000]]])
            ->save($path);

        $response = $this->actingAs($this->user(Role::SLUG_ADMIN))->post(route('bom.store'), [
            'file' => new UploadedFile($path, 'prices.xlsx', null, null, true),
        ])->assertSessionHasErrors('file');

        $message = session('errors')->first('file');
        $this->assertStringContainsString('"Summary": "Total cost"', $message);
        $this->assertStringContainsString('"Prices": "Part" | "Price"', $message);
        $this->assertSame(0, BomImport::query()->count());
        $this->assertCount(1, Storage::disk('local')->files('bom-uploads/unreadable'));
    }

    private function item(string $sku, string $name, string $spec, string $unit, Category $category, float $stock): Item
    {
        $item = Item::query()->create([
            'sku' => $sku, 'name' => $name, 'spec' => $spec, 'unit' => $unit,
            'category_id' => $category->id, 'is_active' => true,
        ]);
        $item->forceFill(['current_stock' => $stock, 'reserved_stock' => 0])->save();

        return $item;
    }

    private function user(string $slug): User
    {
        static $n = 0;
        $n++;

        return User::query()->create([
            'role_id' => Role::query()->where('slug', $slug)->value('id'),
            'name' => ucfirst($slug).' '.$n,
            'email' => $slug.$n.'@example.test',
            'password' => Hash::make('Secret123'),
            'is_active' => true,
        ]);
    }

    private function upload(): UploadedFile
    {
        return new UploadedFile($this->boqFile(), '52kWp_DOH_RIETA_Option_A_BOQ_List.xlsx', null, null, true);
    }

    /** A copy of the sample BOQ's layout (title rows, header on row 4, section rows, items). */
    private function boqFile(): string
    {
        $h = fn (string $v) => [$v, 'header'];
        $row = fn (...$cells) => array_map(fn ($v) => [$v], $cells);
        $rows = [
            [['BILL OF QUANTITIES (BOQ)', 'title']],
            [['52kWp DOH RIETA – Option A (Hybrid System)', 'subtitle']],
            [],
            [$h('Item No.'), $h('Description'), $h('Qty'), $h('Unit'), $h('BRAND'), $h('SUPPLIER')],
            [['A. MAIN COMPONENTS', 'section']],
            $row(1, '620W PV Panel', 84, 'pcs', 'JINKO/JA/SERAPHIM', 'IAN SOLAR/PHOTONERGY'),
            $row(2, 'Hybrid Inverter 12kW', 3, 'pcs', 'SOLIS', 'IAN SOLAR'),
            $row(3, 'Battery 51.2V 314AH', 3, 'pcs', 'DYNESS', 'IAN SOLAR/PHOTONERGY'),
            [['B. MOUNTING SYSTEM', 'section']],
            $row(4, 'Railings 2.4 meters', 132, 'pcs', 'ANY BRAND', 'IAN SOLAR/PHOTONERGY/TECHNOCORP'),
            $row(6, 'Grounding Lugs', 108, 'pcs', 'ANY BRAND', 'IAN SOLAR/PHOTONERGY/TECHNOCORP'),
            [],
            [['D. WIRES & CONDUITS', 'section']],
            $row(32, 'Cable Tie', 4, 'packs', 'ANY BRAND', 'Hardware Store'),
            $row(17, 'Twincore PV Cable 6mm²', 600, 'meters', 'ANY BRAND', 'IAN SOLAR/PHOTONERGY'),
        ];

        $path = tempnam(sys_get_temp_dir(), 'boq').'.xlsx';
        (new XlsxWriter)->addSheet('BOQ', $rows, [10, 40, 8, 8, 20, 30])->save($path);

        return $path;
    }
}
