<?php

namespace App\Http\Controllers;

use App\Models\BomAlias;
use App\Models\BomImport;
use App\Models\BomLine;
use App\Models\Item;
use App\Models\Project;
use App\Services\Bom\BomComparison;
use App\Services\Bom\BomExporter;
use App\Services\Bom\BomMatcher;
use App\Services\Bom\BoqParser;
use App\Services\Bom\SpreadsheetReader;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * BOM Check: upload a BOQ / BOM sheet, match each line to a catalog item, and see which lines
 * are in stock (green), partly in stock (amber), out of stock (red) or not in the catalog
 * (grey). Read-only against stock: nothing here changes items, stock or the Google Sheet.
 */
class BomController extends Controller
{
    public function index(BomComparison $comparison): View
    {
        $imports = BomImport::query()->with(['project', 'creator'])->latest('id')->limit(20)->get();

        return view('bom.index', [
            'imports' => $imports,
            // Live stock coverage of each recent check, for its small bar.
            'summaries' => $imports->mapWithKeys(fn (BomImport $import) => [$import->id => $comparison->compare($import)['summary']]),
            'projects' => Project::query()->orderBy('name')->get(['id', 'code', 'name']),
        ]);
    }

    public function store(Request $request, SpreadsheetReader $reader, BoqParser $parser, BomMatcher $matcher): RedirectResponse
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'max:10240'],
            'project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')],
        ], [], ['file' => 'BOQ file']);

        $file = $request->file('file');
        $extension = strtolower($file->getClientOriginalExtension());

        try {
            $parsed = $parser->parseWorkbook($reader->readSheets($file->getRealPath(), $extension));
            $sheet = ['sheet' => $parsed['sheet']];
        } catch (RuntimeException $e) {
            // Keep a private copy of a file that could not be read, so it can be looked at.
            $kept = $file->storeAs('bom-uploads/unreadable', now()->format('Ymd-His').'-'.Str::random(6).'.'.$extension);
            Log::info('BOM Check upload not readable', [
                'file' => $file->getClientOriginalName(), 'kept_as' => $kept, 'user_id' => $request->user()?->id,
                'reason' => Str::limit($e->getMessage(), 1000),
            ]);

            throw ValidationException::withMessages(['file' => $e->getMessage()]);
        }

        $stored = $file->storeAs('bom-uploads', now()->format('Ymd-His').'-'.Str::random(6).'.'.$extension);

        $import = DB::transaction(function () use ($parsed, $file, $stored, $sheet, $data, $request, $matcher): BomImport {
            $import = BomImport::query()->create([
                'title' => Str::limit($parsed['title'], 250, ''),
                'subtitle' => $parsed['subtitle'] !== null ? Str::limit($parsed['subtitle'], 250, '') : null,
                'project_id' => $data['project_id'] ?? null,
                'original_name' => Str::limit($file->getClientOriginalName(), 250, ''),
                'stored_path' => $stored ?: null,
                'sheet_name' => $sheet['sheet'],
                'header_row' => $parsed['header_row'],
                'headers' => $parsed['headers'],
                'columns' => $parsed['columns'],
                'preamble' => $parsed['preamble'],
                'created_by' => $request->user()?->id,
            ]);

            foreach ($parsed['lines'] as $position => $line) {
                $match = $line['kind'] === BomLine::KIND_ITEM
                    ? $matcher->match($line['description'], $line['section'], $line['brand'])
                    : ['item_id' => null, 'score' => 0, 'source' => BomLine::SOURCE_AUTO];

                $import->lines()->create([
                    'position' => $position + 1,
                    'source_row' => $line['row'],
                    'kind' => $line['kind'],
                    'section' => $line['section'] !== null ? Str::limit($line['section'], 250, '') : null,
                    'item_no' => $line['item_no'] !== null ? Str::limit($line['item_no'], 40, '') : null,
                    'description' => $line['description'],
                    'quantity' => $line['quantity'],
                    'unit' => $line['unit'] !== null ? Str::limit($line['unit'], 40, '') : null,
                    'brand' => $line['brand'] !== null ? Str::limit($line['brand'], 250, '') : null,
                    'supplier' => $line['supplier'] !== null ? Str::limit($line['supplier'], 250, '') : null,
                    'cells' => $line['cells'],
                    'item_id' => $match['item_id'],
                    'match_score' => $match['score'],
                    'match_source' => $match['source'],
                ]);
            }

            return $import;
        });

        return redirect()->route('bom.show', $import)->with('success', 'BOQ checked against stock. Look over the amber "check" matches, then download the result.');
    }

    public function show(BomImport $bom, BomComparison $comparison, BomMatcher $matcher): View
    {
        $bom->load(['project', 'creator']);

        $result = $comparison->compare($bom);

        // A few likely items for each line that needs a person's eye (no match, or "check").
        $suggestions = [];
        foreach ($result['rows'] as $row) {
            if ($row['kind'] !== BomLine::KIND_ITEM || in_array($row['confidence'], ['sure', 'confirmed'], true)) {
                continue;
            }
            $line = $row['line'];
            $suggestions[$line->id] = $matcher->candidates((string) $line->description, $line->section, $line->brand, 4)
                ->reject(fn (array $c) => $c['item']->id === $line->item_id || $c['score'] < 35)
                ->take(3)->values()->all();
        }

        return view('bom.show', [
            'import' => $bom,
            'result' => $result,
            'suggestions' => $suggestions,
            'catalog' => Item::query()->where('is_active', true)->orderBy('sku')->get(['id', 'sku', 'name', 'unit']),
        ]);
    }

    public function updateLine(Request $request, BomImport $bom, BomLine $line): RedirectResponse
    {
        abort_unless($line->bom_import_id === $bom->id && $line->isItem(), 404);

        $data = $request->validate([
            'action' => ['required', Rule::in(['match', 'none', 'auto'])],
            'item' => ['required_if:action,match', 'nullable', 'string', 'max:300'],
        ]);

        if ($data['action'] === 'auto') {
            BomAlias::query()->where('description_key', BomAlias::key((string) $line->description))->delete();
            $match = app(BomMatcher::class)->match((string) $line->description, $line->section, $line->brand);
            $line->update(['item_id' => $match['item_id'], 'match_score' => $match['score'], 'match_source' => $match['source']]);

            return redirect()->to(route('bom.show', $bom).'#line-'.$line->id)->with('success', 'Line '.($line->item_no ?? '').' matched again automatically.');
        }

        $itemId = null;
        if ($data['action'] === 'match') {
            $item = $this->findItem((string) $data['item']);
            if ($item === null) {
                throw ValidationException::withMessages(['item' => 'Pick an item from the list (type its ASVI code or name).']);
            }
            $itemId = $item->id;
        }

        DB::transaction(function () use ($line, $itemId, $request): void {
            $line->update([
                'item_id' => $itemId,
                'match_score' => $itemId ? 100 : 0,
                'match_source' => $itemId ? BomLine::SOURCE_MANUAL : BomLine::SOURCE_NONE,
            ]);

            // Remember it, so the same description matches by itself in the next BOQ.
            BomAlias::query()->updateOrCreate(
                ['description_key' => BomAlias::key((string) $line->description)],
                ['description' => Str::limit((string) $line->description, 250, ''), 'item_id' => $itemId, 'created_by' => $request->user()?->id],
            );
        });

        return redirect()->to(route('bom.show', $bom).'#line-'.$line->id)->with('success', $itemId
            ? 'Matched and remembered: "'.$line->description.'" will match this item in future BOQs.'
            : 'Marked as not in our catalog, and remembered for future BOQs.');
    }

    public function export(BomImport $bom, string $format, BomExporter $exporter): BinaryFileResponse|StreamedResponse
    {
        $name = Str::slug(Str::limit($bom->subtitle ?: $bom->title, 60, '')) ?: 'bom';
        $name = 'BOM-check-'.$name.'-'.now()->format('Y-m-d');

        if ($format === 'csv') {
            $rows = $exporter->csvRows($bom);

            return response()->streamDownload(function () use ($rows): void {
                $out = fopen('php://output', 'wb');
                fwrite($out, "\xEF\xBB\xBF");
                foreach ($rows as $row) {
                    fputcsv($out, array_map(fn ($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) && ! is_numeric($v) ? "'".$v : $v, $row), ',', '"', '');
                }
                fclose($out);
            }, $name.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
        }

        $path = tempnam(sys_get_temp_dir(), 'bom');
        $exporter->xlsx($bom, $path);

        return response()->download($path, $name.'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    public function print(BomImport $bom, BomComparison $comparison): View
    {
        return view('bom.print', ['import' => $bom->load('project'), 'result' => $comparison->compare($bom)]);
    }

    public function original(BomImport $bom): StreamedResponse
    {
        abort_unless($bom->stored_path && Storage::disk('local')->exists($bom->stored_path), 404);

        return Storage::disk('local')->download($bom->stored_path, $bom->original_name);
    }

    private function findItem(string $value): ?Item
    {
        $value = trim($value);
        $sku = trim(Str::before($value, ' — '));
        $sku = trim(Str::before($sku, ' | '));

        return Item::query()->where('is_active', true)->where('sku', $sku)->first()
            ?? Item::query()->where('is_active', true)->where('name', $value)->first();
    }
}
