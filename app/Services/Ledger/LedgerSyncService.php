<?php

namespace App\Services\Ledger;

use App\Models\Category;
use App\Models\Item;
use App\Models\LookupValue;
use App\Models\Project;
use App\Models\Role;
use App\Models\SheetSyncRun;
use App\Models\StockTransaction;
use App\Models\Supplier;
use App\Models\User;
use App\Services\JobOrders\JobOrderService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * One-way sync: Google Sheet ledger -> MySQL. The sheet is the master copy.
 */
class LedgerSyncService
{
    public const SYNC_USER_EMAIL = 'sheet-sync@apollosolar.local';

    /** Fixed 3-letter codes for the ledger's categories. Unknown categories get a generated code. */
    public const CATEGORY_CODES = [
        'Solar Panels' => 'PNL',
        'Inverters' => 'INV',
        'Battery' => 'BAT',
        'Mounting Accessories' => 'MNT',
        'FEEO DC Breakers' => 'BRK',
        'RAPID SHUTDOWN' => 'RSD',
        'Lightning Arrester' => 'LAR',
        'PV Cable Tray' => 'CTR',
        'Pipe Cables' => 'PIP',
        'CONNECTORS' => 'CON',
        'METERS / CT SENSORS' => 'MTR',
        'OPTIMIZERS' => 'OPT',
    ];

    /** @var array<string, int> */
    private array $counts = [];

    /** @var list<array{tab:string,row:int,message:string}> */
    private array $errors = [];

    /**
     * Fetch, parse and sync, recording the outcome. Never throws: failures are returned as a failed run.
     */
    public function run(LedgerSource $source, string $trigger, bool $dryRun = false): SheetSyncRun
    {
        $lock = Cache::lock('asvi-sheet-sync', 600);
        if (! $lock->get()) {
            return $this->failedRun($trigger, 'Another sync is already running. Try again in a minute.', $dryRun);
        }

        try {
            $snapshot = (new LedgerParser)->parse($source->fetch());

            return $this->sync($snapshot, $trigger, $dryRun);
        } catch (Throwable $e) {
            Log::warning('Google Sheet sync failed: '.$e->getMessage());

            return $this->failedRun($trigger, $e->getMessage(), $dryRun);
        } finally {
            $lock->release();
        }
    }

    public function sync(LedgerSnapshot $snapshot, string $trigger, bool $dryRun = false): SheetSyncRun
    {
        $this->counts = array_fill_keys([
            'items_created', 'items_updated', 'items_deactivated',
            'movements_created', 'movements_updated', 'movements_deleted',
            'projects_created', 'suppliers_created', 'categories_created',
        ], 0);
        $this->errors = $snapshot->errors;
        $startedAt = now();

        DB::beginTransaction();
        try {
            $this->syncLookups($snapshot);
            $categories = $this->syncCategories($snapshot);
            $suppliers = $this->syncSuppliers($snapshot);
            $projects = $this->syncProjects($snapshot);
            $items = $this->syncItems($snapshot, $categories, $suppliers);
            $onHand = $this->syncMovements($snapshot, $items, $suppliers, $projects);
            $this->updateStock($items, $onHand);
            $mismatches = $this->compare($snapshot, $items, $onHand);

            $run = new SheetSyncRun([
                'trigger' => $trigger,
                'status' => SheetSyncRun::STATUS_SUCCESS,
                'started_at' => $startedAt,
                'finished_at' => now(),
                'counts' => $this->counts,
                'errors' => $this->errors,
                'mismatches' => $mismatches,
                'message' => $dryRun ? 'Dry run: nothing was saved.' : null,
            ]);

            if ($dryRun) {
                DB::rollBack();
            } else {
                $run->save();
                DB::commit();
                $this->tellJobOrders();
            }

            return $run;
        } catch (Throwable $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /** New or renamed items may be what a job order is waiting for. A problem here must not undo the sync. */
    private function tellJobOrders(): void
    {
        if ($this->counts['items_created'] + $this->counts['items_updated'] === 0) {
            return;
        }
        try {
            app(JobOrderService::class)->linkNewItems();
        } catch (Throwable $e) {
            report($e);
        }
    }

    public static function syncUser(): User
    {
        return User::query()->firstOrCreate(
            ['email' => self::SYNC_USER_EMAIL],
            [
                'role_id' => Role::query()->where('slug', Role::SLUG_STAFF)->value('id'),
                'name' => 'Google Sheet Sync',
                'password' => Hash::make(Str::random(40)),
                'is_active' => false,
            ]
        );
    }

    private function failedRun(string $trigger, string $message, bool $dryRun): SheetSyncRun
    {
        $run = new SheetSyncRun([
            'trigger' => $trigger,
            'status' => SheetSyncRun::STATUS_FAILED,
            'started_at' => now(),
            'finished_at' => now(),
            'message' => Str::limit($message, 2000),
        ]);
        if (! $dryRun) {
            $run->save();
        }

        return $run;
    }

    private function syncLookups(LedgerSnapshot $s): void
    {
        foreach ([LookupValue::LIST_UNIT => $s->units, LookupValue::LIST_ADJUSTMENT_REASON => $s->adjustmentReasons] as $list => $values) {
            foreach ($values as $i => $value) {
                $row = LookupValue::query()->firstOrNew(['list' => $list, 'value' => $value]);
                $row->sort_order = $i;
                if ($row->isDirty()) {
                    $row->save();
                }
            }
            LookupValue::query()->where('list', $list)->whereNotIn('value', $values ?: [''])->delete();
        }
    }

    /**
     * @return array<string, int> category name => id
     */
    private function syncCategories(LedgerSnapshot $s): array
    {
        $boqByCategory = [];
        foreach ($s->items as $item) {
            $boqByCategory[$item['category']] ??= $item['boq_part'];
        }

        $existing = Category::query()->get()->keyBy(fn (Category $c) => mb_strtolower($c->name));
        $takenCodes = Category::query()->pluck('code')->map(fn ($c) => strtoupper($c))->all();
        $ids = [];

        foreach ($boqByCategory as $name => $boqPart) {
            $category = $existing->get(mb_strtolower($name));
            if ($category === null) {
                $code = $this->uniqueCode(self::CATEGORY_CODES[$name] ?? $this->codeFromName($name), $takenCodes);
                $takenCodes[] = $code;
                $category = Category::query()->create(['name' => $name, 'code' => $code, 'boq_part' => $boqPart]);
                $this->counts['categories_created']++;
            } elseif ($category->boq_part !== $boqPart) {
                $category->update(['boq_part' => $boqPart]);
            }
            $ids[$name] = $category->id;
        }

        return $ids;
    }

    private function codeFromName(string $name): string
    {
        $letters = strtoupper((string) preg_replace('/[^A-Za-z]/', '', $name));

        return str_pad(substr($letters, 0, 3), 3, 'X');
    }

    /**
     * @param  list<string>  $taken
     */
    private function uniqueCode(string $code, array $taken): string
    {
        if (! in_array($code, $taken, true)) {
            return $code;
        }
        for ($n = 1; $n <= 9; $n++) {
            $candidate = substr($code, 0, 2).$n;
            if (! in_array($candidate, $taken, true)) {
                return $candidate;
            }
        }

        return strtoupper(Str::random(3));
    }

    /**
     * @return array<string, int> lower-cased supplier name => id
     */
    private function syncSuppliers(LedgerSnapshot $s): array
    {
        $names = [];
        foreach ($s->items as $item) {
            if ($item['supplier'] !== null) {
                $names[] = $item['supplier'];
            }
        }
        foreach ($s->movements as $m) {
            if ($m['supplier'] !== null) {
                $names[] = $m['supplier'];
            }
        }

        $ids = Supplier::query()->get()->mapWithKeys(fn (Supplier $sup) => [mb_strtolower($sup->name) => $sup->id])->all();
        foreach ($names as $name) {
            $key = mb_strtolower($name);
            if (! isset($ids[$key])) {
                $ids[$key] = Supplier::query()->create(['name' => Str::limit($name, 150, ''), 'is_active' => true])->id;
                $this->counts['suppliers_created']++;
            }
        }

        return $ids;
    }

    /**
     * @return array<string, int> lower-cased project name => id
     */
    private function syncProjects(LedgerSnapshot $s): array
    {
        $names = $s->projects;
        foreach ($s->movements as $m) {
            if ($m['project'] !== null) {
                $names[] = $m['project'];
            }
        }

        $ids = Project::query()->get()->mapWithKeys(fn (Project $p) => [mb_strtolower($p->name) => $p->id])->all();
        $codes = Project::query()->pluck('code')->all();

        foreach ($names as $name) {
            $key = mb_strtolower($name);
            if (isset($ids[$key])) {
                continue;
            }
            $base = Str::limit(trim((string) preg_replace('/[^A-Z0-9]+/', '-', strtoupper(Str::ascii($name))), '-'), 26, '') ?: 'PROJECT';
            $code = $base;
            for ($n = 2; in_array($code, $codes, true); $n++) {
                $code = $base.'-'.$n;
            }
            $codes[] = $code;
            $ids[$key] = Project::query()->create([
                'code' => $code,
                'name' => Str::limit($name, 150, ''),
                'status' => Project::STATUS_ONGOING,
            ])->id;
            $this->counts['projects_created']++;
        }

        return $ids;
    }

    /**
     * @return array<string, Item> sku => item (only items present in the sheet)
     */
    private function syncItems(LedgerSnapshot $s, array $categories, array $suppliers): array
    {
        $existing = Item::withTrashed()->get()->keyBy(fn (Item $i) => strtoupper($i->sku));
        $synced = [];

        foreach ($s->items as $code => $row) {
            $item = $existing->get($code) ?? new Item(['sku' => $code]);
            $isNew = ! $item->exists;
            $categoryId = $categories[$row['category']];

            $item->fill([
                'name' => Str::limit($row['name'], 150, ''),
                'spec' => $row['spec'] === null ? null : Str::limit($row['spec'], 255, ''),
                'unit' => Str::limit($row['unit'], 30, ''),
                'category_id' => $categoryId,
                'brand' => $row['brand'] === null ? null : Str::limit($row['brand'], 100, ''),
                'model' => $row['model'] === null ? null : Str::limit($row['model'], 100, ''),
                'default_supplier_id' => $row['supplier'] === null ? null : $suppliers[mb_strtolower($row['supplier'])],
                'min_stock_level' => $row['reorder_level'],
                'is_active' => $row['active'],
            ]);
            if ($item->subcategory_id !== null && $item->isDirty('category_id')) {
                $item->subcategory_id = null;
            }
            if ($item->trashed()) {
                $item->deleted_at = null;
            }

            if ($isNew) {
                $item->save();
                $this->counts['items_created']++;
            } elseif ($item->isDirty()) {
                $item->save();
                $this->counts['items_updated']++;
            }
            $synced[$code] = $item;
        }

        foreach ($existing as $code => $item) {
            if (! isset($synced[$code]) && $item->is_active) {
                $item->is_active = false;
                $item->save();
                $this->counts['items_deactivated']++;
            }
        }

        return $synced;
    }

    /**
     * @return array<string, float> sku => on hand, from sheet movements
     */
    private function syncMovements(LedgerSnapshot $s, array $items, array $suppliers, array $projects): array
    {
        $tabOrder = array_flip(LedgerParser::MOVEMENT_TABS);
        $movements = $s->movements;
        usort($movements, fn ($a, $b) => [$a['date'], $tabOrder[$a['tab']], $a['row']] <=> [$b['date'], $tabOrder[$b['tab']], $b['row']]);

        $existing = StockTransaction::query()
            ->where('source', StockTransaction::SOURCE_SHEET)
            ->get()
            ->keyBy(fn (StockTransaction $t) => $t->sheet_tab.'|'.$t->sheet_row);
        $userId = self::syncUser()->id;
        $balances = [];
        $kept = [];

        foreach ($movements as $m) {
            $item = $items[$m['item_code']] ?? null;
            if ($item === null) {
                $this->errors[] = [
                    'tab' => $m['tab'],
                    'row' => $m['row'],
                    'message' => "Item Code {$m['item_code']} is not on the Items tab; the row was not synced.",
                ];
                continue;
            }

            $delta = $m['type'] === StockTransaction::TYPE_ISSUE ? -$m['quantity'] : $m['quantity'];
            $balances[$m['item_code']] = round(($balances[$m['item_code']] ?? 0.0) + $delta, 2);

            $key = $m['tab'].'|'.$m['row'];
            $tx = $existing->get($key) ?? new StockTransaction([
                'source' => StockTransaction::SOURCE_SHEET,
                'sheet_tab' => $m['tab'],
                'sheet_row' => $m['row'],
                'user_id' => $userId,
            ]);
            $tx->fill([
                'item_id' => $item->id,
                'type' => $m['type'],
                'quantity' => $m['quantity'],
                'balance_after' => $balances[$m['item_code']],
                'transaction_date' => $m['date'],
                'is_opening_balance' => $m['is_opening'],
                'supplier_id' => $m['supplier'] === null ? null : $suppliers[mb_strtolower($m['supplier'])],
                'project_id' => $m['project'] === null ? null : $projects[mb_strtolower($m['project'])],
                'reference' => $m['reference'] === null ? null : Str::limit($m['reference'], 100, ''),
                'handled_by' => $m['handled_by'] === null ? null : Str::limit($m['handled_by'], 120, ''),
                'reason' => $m['reason'] === null ? null : Str::limit($m['reason'], 60, ''),
                'notes' => $m['notes'],
            ]);

            if (! $tx->exists) {
                $tx->save();
                $this->counts['movements_created']++;
            } elseif ($tx->isDirty()) {
                $tx->save();
                $this->counts['movements_updated']++;
            }
            $kept[$key] = true;
        }

        $staleIds = $existing->reject(fn ($t, $key) => isset($kept[$key]))->pluck('id');
        if ($staleIds->isNotEmpty()) {
            StockTransaction::query()->whereIn('reversed_transaction_id', $staleIds)->update(['reversed_transaction_id' => null]);
            StockTransaction::query()->whereIn('id', $staleIds)->delete();
            $this->counts['movements_deleted'] = $staleIds->count();
        }

        return $balances;
    }

    private function updateStock(array $items, array $onHand): void
    {
        foreach ($items as $code => $item) {
            $value = $onHand[$code] ?? 0.0;
            if (round((float) $item->current_stock, 2) !== round($value, 2)) {
                Item::withTrashed()->whereKey($item->id)->update(['current_stock' => $value]);
                $item->current_stock = $value;
            }
        }
    }

    /**
     * @return list<array{item_code:string,sheet_on_hand:float,db_on_hand:float}>
     */
    private function compare(LedgerSnapshot $s, array $items, array $onHand): array
    {
        if ($s->stockOnHand === null) {
            return [];
        }

        $mismatches = [];
        foreach ($s->stockOnHand as $code => $sheetValue) {
            if (! isset($items[$code])) {
                continue;
            }
            $dbValue = round($onHand[$code] ?? 0.0, 2);
            if (abs($dbValue - $sheetValue) > 0.001) {
                $mismatches[] = ['item_code' => $code, 'sheet_on_hand' => $sheetValue, 'db_on_hand' => $dbValue];
            }
        }

        return $mismatches;
    }
}
