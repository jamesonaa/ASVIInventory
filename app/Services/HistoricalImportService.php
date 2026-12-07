<?php

namespace App\Services;

use App\Http\Controllers\TransactionHistoryController;
use App\Models\Category;
use App\Models\DeliveryReceipt;
use App\Models\ImportLog;
use App\Models\Item;
use App\Models\Project;
use App\Models\StockTransaction;
use App\Models\Supplier;
use App\Models\SupplierReceipt;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class HistoricalImportService
{
    public const MAX_ROWS = 500;

    /**
     * @return array<string, array<int, string>>
     */
    public static function templates(): array
    {
        return [
            'projects' => ['code', 'name', 'location', 'status', 'start_date', 'end_date', 'description'],
            'items' => ['name', 'category_code', 'unit', 'min_stock_level', 'initial_stock', 'brand', 'model', 'spec', 'old_name'],
            'receipts' => ['supplier_name', 'dr_number', 'received_date', 'item_sku', 'quantity', 'unit_cost', 'remarks'],
            'releases' => ['project_code', 'released_date', 'item_sku', 'quantity', 'released_to_name', 'notes'],
        ];
    }

    /**
     * Parse and validate a CSV upload without writing anything to the database.
     *
     * @return array{
     *     import_type: string,
     *     filename: string,
     *     headers: array<int, string>,
     *     rows: array<int, array<string, mixed>>,
     *     valid_count: int,
     *     error_count: int
     * }
     */
    public function preview(string $type, UploadedFile $file): array
    {
        $expectedHeaders = self::templates()[$type] ?? throw new InvalidArgumentException("Unsupported import type [{$type}].");
        $handle = fopen($file->getRealPath(), 'r');
        if ($handle === false) {
            throw new InvalidArgumentException('Unable to read uploaded CSV file.');
        }

        $rawHeaders = fgetcsv($handle);
        if (! is_array($rawHeaders) || count($rawHeaders) === 0) {
            fclose($handle);
            throw new InvalidArgumentException('CSV file is empty or missing a header row.');
        }

        $headers = array_map(fn ($h) => strtolower(trim((string) preg_replace('/^\xEF\xBB\xBF/', '', (string) $h))), $rawHeaders);
        foreach ($expectedHeaders as $requiredHeader) {
            if (! in_array($requiredHeader, $headers, true)) {
                fclose($handle);
                throw new InvalidArgumentException("Missing required CSV column [{$requiredHeader}].");
            }
        }

        $rows = [];
        $lineNumber = 1;
        while (($rawRow = fgetcsv($handle)) !== false) {
            $lineNumber++;
            if (count(array_filter($rawRow, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }
            if (count($rows) >= self::MAX_ROWS) {
                fclose($handle);
                throw new InvalidArgumentException('CSV exceeds maximum of '.self::MAX_ROWS.' data rows per import.');
            }

            $assoc = [];
            foreach ($headers as $idx => $col) {
                $assoc[$col] = trim((string) ($rawRow[$idx] ?? ''));
            }
            $rows[] = ['line' => $lineNumber, 'data' => $assoc];
        }
        fclose($handle);

        if (count($rows) === 0) {
            throw new InvalidArgumentException('CSV contains no data rows.');
        }

        $validatedRows = $this->validateRows($type, $rows);
        $errorCount = count(array_filter($validatedRows, fn ($r) => count($r['errors']) > 0));

        return [
            'import_type' => $type,
            'filename' => TransactionHistoryController::sanitizeCsvCell($file->getClientOriginalName()),
            'headers' => $expectedHeaders,
            'rows' => $validatedRows,
            'valid_count' => count($validatedRows) - $errorCount,
            'error_count' => $errorCount,
        ];
    }

    /**
     * @param  array<int, array{line: int, data: array<string, string>}>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function validateRows(string $type, array $rows): array
    {
        $today = now()->toDateString();
        $results = [];

        $categoriesByCode = Category::query()->get()->keyBy(fn ($c) => strtoupper($c->code));
        $suppliersByName = Supplier::query()->get()->keyBy(fn ($s) => strtolower($s->name));
        $projectsByCode = Project::query()->get()->keyBy(fn ($p) => strtoupper($p->code));
        $itemsBySku = Item::query()->where('is_active', true)->get()->keyBy(fn ($i) => strtoupper($i->sku));

        $seenProjectCodes = [];
        $seenProjectNames = [];
        $runningAvailable = [];
        foreach ($itemsBySku as $sku => $item) {
            $runningAvailable[$sku] = $item->available_stock;
        }

        foreach ($rows as $entry) {
            $line = $entry['line'];
            $d = $entry['data'];
            $errors = [];

            if ($type === 'projects') {
                $code = strtoupper($d['code'] ?? '');
                $name = $d['name'] ?? '';
                $status = strtolower($d['status'] ?? 'pending');

                if ($code === '' || strlen($code) > 30) {
                    $errors[] = 'Code is required (max 30 chars).';
                } elseif (Project::query()->where('code', $code)->exists() || in_array($code, $seenProjectCodes, true)) {
                    $errors[] = "Project code [{$code}] already exists or is duplicated.";
                }

                if ($name === '' || strlen($name) > 150) {
                    $errors[] = 'Name is required (max 150 chars).';
                } elseif (Project::query()->where('name', $name)->exists() || in_array(strtolower($name), $seenProjectNames, true)) {
                    $errors[] = "Project name [{$name}] already exists or is duplicated.";
                }

                if (! in_array($status, Project::STATUSES, true)) {
                    $errors[] = 'Status must be pending, ongoing, or finished.';
                }

                if (($d['start_date'] ?? '') !== '' && ! $this->isValidDate($d['start_date'])) {
                    $errors[] = 'Invalid start_date (use YYYY-MM-DD).';
                }
                if (($d['end_date'] ?? '') !== '' && ! $this->isValidDate($d['end_date'])) {
                    $errors[] = 'Invalid end_date (use YYYY-MM-DD).';
                }

                $seenProjectCodes[] = $code;
                $seenProjectNames[] = strtolower($name);
                $d['code'] = $code;
                $d['status'] = $status;
            } elseif ($type === 'items') {
                $catCode = strtoupper($d['category_code'] ?? '');
                $unit = strtolower($d['unit'] ?? '');
                $min = $d['min_stock_level'] ?? '';
                $init = $d['initial_stock'] ?? '';

                if (($d['name'] ?? '') === '') {
                    $errors[] = 'Item name is required.';
                }
                if (! $categoriesByCode->has($catCode)) {
                    $errors[] = "Unknown category_code [{$catCode}].";
                }
                if (! in_array($unit, Item::UNITS, true)) {
                    $errors[] = 'Unit must be one of: '.implode(', ', Item::UNITS).'.';
                }
                if (! is_numeric($min) || (float) $min < 0) {
                    $errors[] = 'min_stock_level must be >= 0.';
                } elseif (in_array($unit, Item::UNITS, true) && ! Item::allowsDecimals($unit) && fmod((float) $min, 1.0) !== 0.0) {
                    $errors[] = "min_stock_level decimals allowed only for m/kg ({$unit}).";
                }
                if (! is_numeric($init) || (float) $init < 0) {
                    $errors[] = 'initial_stock must be >= 0.';
                } elseif (in_array($unit, Item::UNITS, true) && ! Item::allowsDecimals($unit) && fmod((float) $init, 1.0) !== 0.0) {
                    $errors[] = "initial_stock decimals allowed only for m/kg ({$unit}).";
                }

                $d['category_code'] = $catCode;
                $d['unit'] = $unit;
            } elseif ($type === 'receipts') {
                $supplierName = strtolower($d['supplier_name'] ?? '');
                $drNumber = $d['dr_number'] ?? '';
                $receivedDate = $d['received_date'] ?? '';
                $sku = strtoupper($d['item_sku'] ?? '');
                $qty = $d['quantity'] ?? '';
                $unitCost = $d['unit_cost'] ?? '';

                $supplier = $suppliersByName->get($supplierName);
                if (! $supplier) {
                    $errors[] = "Unknown supplier [{$d['supplier_name']}].";
                }
                if ($drNumber === '') {
                    $errors[] = 'dr_number is required.';
                } elseif ($supplier && SupplierReceipt::query()->where('supplier_id', $supplier->id)->where('dr_number', $drNumber)->exists()) {
                    $errors[] = "DR [{$drNumber}] already exists for supplier [{$supplier->name}].";
                }

                if (! $this->isValidDate($receivedDate)) {
                    $errors[] = 'received_date must be YYYY-MM-DD.';
                } elseif ($receivedDate > $today) {
                    $errors[] = 'received_date cannot be in the future.';
                }

                $item = $itemsBySku->get($sku);
                if (! $item) {
                    $errors[] = "Unknown active item_sku [{$sku}].";
                }

                if (! is_numeric($qty) || (float) $qty <= 0) {
                    $errors[] = 'quantity must be > 0.';
                } elseif ($item && ! Item::allowsDecimals($item->unit) && fmod((float) $qty, 1.0) !== 0.0) {
                    $errors[] = "Decimals only allowed for m/kg ({$item->sku} is {$item->unit}).";
                }

                if ($unitCost !== '' && (! is_numeric($unitCost) || (float) $unitCost < 0)) {
                    $errors[] = 'unit_cost must be >= 0.';
                }

                $d['item_sku'] = $sku;
            } elseif ($type === 'releases') {
                $projectCode = strtoupper($d['project_code'] ?? '');
                $releasedDate = $d['released_date'] ?? '';
                $sku = strtoupper($d['item_sku'] ?? '');
                $qty = $d['quantity'] ?? '';

                $project = $projectsByCode->get($projectCode);
                if (! $project) {
                    $errors[] = "Unknown project_code [{$projectCode}].";
                }

                if (! $this->isValidDate($releasedDate)) {
                    $errors[] = 'released_date must be YYYY-MM-DD.';
                } elseif ($releasedDate > $today) {
                    $errors[] = 'released_date cannot be in the future.';
                }

                $item = $itemsBySku->get($sku);
                if (! $item) {
                    $errors[] = "Unknown active item_sku [{$sku}].";
                } else {
                    $earliest = $item->earliestReceiptDate();
                    if ($earliest !== null && $this->isValidDate($releasedDate) && $releasedDate < $earliest) {
                        $errors[] = "Cannot backdate before [{$sku}] earliest receipt date ({$earliest}).";
                    }
                }

                if (! is_numeric($qty) || (float) $qty <= 0) {
                    $errors[] = 'quantity must be > 0.';
                } elseif ($item) {
                    if (! Item::allowsDecimals($item->unit) && fmod((float) $qty, 1.0) !== 0.0) {
                        $errors[] = "Decimals only allowed for m/kg ({$item->sku} is {$item->unit}).";
                    } elseif ((float) $qty > ($runningAvailable[$sku] ?? 0)) {
                        $errors[] = "Insufficient available stock for [{$sku}].";
                    } else {
                        $runningAvailable[$sku] = round($runningAvailable[$sku] - (float) $qty, 2);
                    }
                }

                $d['project_code'] = $projectCode;
                $d['item_sku'] = $sku;
            }

            $results[] = [
                'line' => $line,
                'data' => $d,
                'errors' => $errors,
            ];
        }

        return $results;
    }

    /**
     * Commit a validated preview atomically inside a single DB transaction.
     *
     * @param  array{import_type: string, filename: string, rows: array<int, array<string, mixed>>, error_count: int}  $preview
     */
    public function commit(array $preview, User $admin): ImportLog
    {
        if (($preview['error_count'] ?? 1) > 0 || count($preview['rows'] ?? []) === 0) {
            throw new InvalidArgumentException('Cannot commit import while errors exist.');
        }

        $type = $preview['import_type'];

        return DB::transaction(function () use ($type, $preview, $admin): ImportLog {
            $count = 0;

            if ($type === 'projects') {
                foreach ($preview['rows'] as $row) {
                    $d = $row['data'];
                    Project::query()->create([
                        'code' => $d['code'],
                        'name' => $d['name'],
                        'location' => $d['location'] ?: null,
                        'status' => $d['status'],
                        'start_date' => $d['start_date'] ?: null,
                        'end_date' => $d['end_date'] ?: null,
                        'description' => $d['description'] ?: null,
                    ]);
                    $count++;
                }
            } elseif ($type === 'items') {
                $categoriesByCode = Category::query()->get()->keyBy(fn ($c) => strtoupper($c->code));

                foreach ($preview['rows'] as $row) {
                    $d = $row['data'];
                    $category = $categoriesByCode->get($d['category_code']);
                    $item = Item::query()->create([
                        'name' => $d['name'],
                        'sku' => Item::generateNextSku($category),
                        'category_id' => $category->id,
                        'brand' => $d['brand'] ?: null,
                        'model' => $d['model'] ?: null,
                        'spec' => $d['spec'] ?: null,
                        'old_name' => $d['old_name'] ?: null,
                        'unit' => $d['unit'],
                        'min_stock_level' => round((float) $d['min_stock_level'], 2),
                        'is_active' => true,
                    ]);

                    $receipt = SupplierReceipt::query()->create([
                        'user_id' => $admin->id,
                        'received_date' => now()->toDateString(),
                        'is_opening_balance' => true,
                        'is_direct_purchase' => false,
                        'remarks' => "Historical import opening balance ({$preview['filename']}).",
                    ]);

                    $item->recordTransaction([
                        'type' => StockTransaction::TYPE_RECEIVE,
                        'quantity' => round((float) $d['initial_stock'], 2),
                        'user_id' => $admin->id,
                        'supplier_receipt_id' => $receipt->id,
                        'transaction_date' => now()->toDateString(),
                        'reference' => 'OPENING-BALANCE',
                        'notes' => "Historical import ({$preview['filename']}).",
                        'is_opening_balance' => true,
                    ]);
                    $count++;
                }
            } elseif ($type === 'receipts') {
                $suppliersByName = Supplier::query()->get()->keyBy(fn ($s) => strtolower($s->name));
                $itemsBySku = Item::query()->get()->keyBy(fn ($i) => strtoupper($i->sku));

                $grouped = [];
                foreach ($preview['rows'] as $row) {
                    $d = $row['data'];
                    $key = strtolower($d['supplier_name']).'|'.$d['dr_number'];
                    $grouped[$key][] = $d;
                }

                foreach ($grouped as $lines) {
                    $first = $lines[0];
                    $supplier = $suppliersByName->get(strtolower($first['supplier_name']));

                    $receipt = SupplierReceipt::query()->create([
                        'supplier_id' => $supplier->id,
                        'user_id' => $admin->id,
                        'dr_number' => $first['dr_number'],
                        'received_date' => $first['received_date'],
                        'is_opening_balance' => false,
                        'is_direct_purchase' => false,
                        'remarks' => $first['remarks'] ?: "Historical import ({$preview['filename']}).",
                    ]);

                    foreach ($lines as $d) {
                        $item = $itemsBySku->get($d['item_sku']);
                        $item->recordTransaction([
                            'type' => StockTransaction::TYPE_RECEIVE,
                            'quantity' => round((float) $d['quantity'], 2),
                            'user_id' => $admin->id,
                            'supplier_id' => $supplier->id,
                            'supplier_receipt_id' => $receipt->id,
                            'unit_cost' => $d['unit_cost'] !== '' ? round((float) $d['unit_cost'], 2) : null,
                            'transaction_date' => $d['received_date'],
                            'reference' => $d['dr_number'],
                            'notes' => $d['remarks'] ?: "Historical import ({$preview['filename']}).",
                        ]);
                        $count++;
                    }
                }
            } elseif ($type === 'releases') {
                $projectsByCode = Project::query()->get()->keyBy(fn ($p) => strtoupper($p->code));
                $itemsBySku = Item::query()->get()->keyBy(fn ($i) => strtoupper($i->sku));

                $grouped = [];
                foreach ($preview['rows'] as $row) {
                    $d = $row['data'];
                    $key = $d['project_code'].'|'.$d['released_date'];
                    $grouped[$key][] = $d;
                }

                foreach ($grouped as $lines) {
                    $first = $lines[0];
                    $project = $projectsByCode->get($first['project_code']);

                    $dr = DeliveryReceipt::query()->create([
                        'dr_number' => DeliveryReceipt::generateNextNumber(),
                        'project_id' => $project->id,
                        'released_by' => $admin->id,
                        'released_to_name' => $first['released_to_name'] ?: null,
                        'is_direct_purchase' => false,
                        'released_date' => $first['released_date'],
                        'status' => DeliveryReceipt::STATUS_ISSUED,
                        'notes' => $first['notes'] ?: "Historical import ({$preview['filename']}).",
                    ]);

                    foreach ($lines as $d) {
                        $item = $itemsBySku->get($d['item_sku']);
                        $qty = round((float) $d['quantity'], 2);

                        $dr->items()->create([
                            'item_id' => $item->id,
                            'quantity' => $qty,
                        ]);

                        $item->recordTransaction([
                            'type' => StockTransaction::TYPE_ISSUE,
                            'quantity' => $qty,
                            'user_id' => $admin->id,
                            'project_id' => $project->id,
                            'delivery_receipt_id' => $dr->id,
                            'transaction_date' => $d['released_date'],
                            'reference' => $dr->dr_number,
                            'notes' => $d['notes'] ?: "Historical import ({$preview['filename']}).",
                        ]);
                        $count++;
                    }
                }
            }

            return ImportLog::query()->create([
                'user_id' => $admin->id,
                'import_type' => $type,
                'filename' => $preview['filename'],
                'rows_imported' => $count,
            ]);
        });
    }

    private function isValidDate(string $value): bool
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return false;
        }

        try {
            $parsed = Carbon::createFromFormat('Y-m-d', $value);

            return $parsed !== false && $parsed->format('Y-m-d') === $value;
        } catch (\Throwable) {
            return false;
        }
    }
}
