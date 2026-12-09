# Google Sheet Ledger Sync Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Make the MySQL database a faithful, automatically refreshed mirror of the "ASVI Inventory Ledger" Google Sheet, with the app's inventory screens laid out like the sheet's tabs.

**Architecture:** A one-way sync (Sheet → MySQL). A `LedgerSource` fetches all tabs as raw rows, either from the Google Sheets API (service account) or from an exported file used for tests and offline runs. `LedgerParser` validates headers and turns rows into typed records, skipping SAMPLE and blank rows. `LedgerSyncService` upserts master data and stock rows in one DB transaction, keyed by (tab, sheet row). It then recomputes `items.current_stock` and cross-checks it against the sheet's own Stock On Hand tab. The sync runs every 5 minutes from the Laravel scheduler, through `php artisan asvi:sync-sheet`, and from a "Sync now" button. Because the sheet is the master, the app's own stock-changing and catalog-editing screens become read-only.

**Tech Stack:** Laravel 12, PHP 8.2, MySQL (XAMPP), `google/auth` + Laravel `Http` client (Sheets API v4 `values:batchGet`), PHPUnit on SQLite in-memory.

**Spec:** The user's request plus their decisions (2026-12-09). Source sheet: `https://docs.google.com/spreadsheets/d/1QiUwVjibYxkbCX9ZXp6W7i5FVLznFpmZLxTp1Itind0`. The reference export is `ASVI_Inventory_Ledger` (tabs: How to Use, Stock On Hand, Beginning Inventory, Deliveries, Issued, Adjustments, Items, Lists).
- Replace the seeded demo catalog with the sheet's data. Users and roles stay.
- Skip rows whose Remarks start with `SAMPLE`.
- "The excel and database should match. Database should rely on the excel file for the update for the inventory."
- Live Google sync.

## Global Constraints

- Direction is Sheet → DB only. The sync never writes to the Google Sheet.
- Item Code from the sheet (`ASVI-001` … `ASVI-483`) is stored verbatim in `items.sku` and is the item's identity. It is never regenerated.
- Never hard-delete synced master rows (items, categories, suppliers, projects). An item missing from the sheet becomes `is_active = false`. Removed suppliers and projects are left in place.
- Stock rows: `stock_transactions` rows with `source = 'sheet'` are upserted by `(sheet_tab, sheet_row)`. Sheet rows that no longer exist are deleted from the DB.
- One sync = one DB transaction. If header validation fails, nothing is written and the run is logged as `failed`.
- Dates in the sheet are `mm/dd/yyyy` (parse with `Carbon::createFromFormat('m/d/Y')`).
- SAMPLE rule: skip a row when its trimmed Remarks starts with `SAMPLE` (case-insensitive).
- On Hand = Beginning + Delivered − Issued + Adjustments.
- Status (same labels as the sheet): On Hand < 0 → `Check: negative`; On Hand = 0 → `Out of stock`; Reorder Level > 0 and On Hand ≤ Reorder Level → `Reorder`; otherwise `OK`.
- Credentials: `GOOGLE_SHEETS_SPREADSHEET_ID` and `GOOGLE_SERVICE_ACCOUNT_JSON` (a path, default `storage/app/private/google-service-account.json`, gitignored). No key material goes in git.
- Never run `migrate:fresh` on the XAMPP database (README rule).

## Key decision (needs user sign-off)

Because the sheet is the master, any stock movement typed into the app would be overwritten or contradicted on the next sync. This plan therefore **locks** these screens behind a config flag `inventory.sheet_is_master` (default `true`): Items/Categories/Suppliers/Projects create-edit-delete, Receive Stock, Issue/Release posting, Returns and Corrections, Physical Count approval, Transaction reversal, and the Historical CSV import. They stay visible but read-only, with the notice "Managed in the Google Sheet." Material Requests keep working, since they only reserve stock. A later phase could add two-way sync, where app entries append rows to the sheet. That is out of scope here.

## Mapping (sheet → DB)

| Sheet | DB |
|---|---|
| Items: Item Code, Particular, Specs, Unit, Brand, Model, Supplier, Reorder Level, Status | items: sku, name, spec, unit, brand, model, default_supplier_id, min_stock_level, is_active (`Active` → true) |
| Items: Category / BOQ Part | categories.name / categories.boq_part (new). code comes from the fixed map below. Subcategory left null. |
| Lists: Projects | projects.name. code = uppercase name, non-alphanumerics → `-`, max 30, `-2`… on collision. status `ongoing` |
| Lists: Units, Adjustment Reasons | lookup_values (list = `unit` / `adjustment_reason`) |
| Beginning Inventory (Opening Qty > 0) | stock_transactions type `receive`, is_opening_balance true, transaction_date = Count Date, handled_by = Counted By |
| Deliveries | type `receive`, supplier_id (upsert by name), reference = DR / Invoice No., handled_by = Received By |
| Issued | type `issue`, project_id (match by name, create if missing), reference = MRS / Ref No., handled_by = Issued To |
| Adjustments | type `adjustment`, quantity signed, reason, handled_by = Approved By |
| Remarks (all tabs) | notes |
| Stock On Hand | read only, for the verification cross-check |

Category code map: Solar Panels PNL, Inverters INV, Battery BAT, Mounting Accessories MNT, FEEO DC Breakers BRK, RAPID SHUTDOWN RSD, Lightning Arrester LAR, PV Cable Tray CTR, Pipe Cables PIP, CONNECTORS CON, METERS / CT SENSORS MTR, OPTIMIZERS OPT. An unknown category gets the first 3 letters of its name, uppercased, with a digit suffix on collision.

Item code resolution on transaction tabs: use the `Item Code` column. If it is empty, take the text before ` | ` in "Item (pick from list)". If the code is unknown, record a row error and skip the row.

## Review Focus

1. **Header drift:** a renamed or moved column in any tab should abort the whole sync with the tab and column named. Partial data must not be written. (Task 2 test `test_rejects_missing_header`)
2. **Unknown item code / project on a transaction row:** skip that row, record `{tab,row,message}` in the run's errors, and sync everything else. (Task 3 `test_unknown_item_row_is_reported_not_fatal`)
3. **Re-running the sync:** a second run with an unchanged sheet should create no duplicates and leave counts the same. (Task 3 `test_sync_is_idempotent`)
4. **Negative stock (more issued than received):** it should be stored as negative with status `Check: negative`, not clamped or rejected. (Task 3 `test_negative_on_hand_matches_sheet`)
5. **Google unreachable / bad credentials:** the scheduled run should log `failed` with the message, keep the existing data, and let the next run proceed. (Task 4 `test_failed_fetch_keeps_data_and_logs_run`)

---

### Task 1: Schema for ledger fields, lookups and sync runs

**Files:**
- Create: `database/migrations/2026_12_09_000025_add_ledger_fields.php` (categories.boq_part string 50 nullable; stock_transactions: `source` string 10 default `app` indexed, `sheet_tab` string 30 nullable, `sheet_row` unsigned int nullable, `handled_by` string 120 nullable, `reason` string 60 nullable, unique `(sheet_tab, sheet_row)`)
- Create: `database/migrations/2026_12_09_000026_create_lookup_values_table.php` (id, list string 30, value string 100, sort_order unsigned smallint, timestamps, unique(list,value))
- Create: `database/migrations/2026_12_09_000027_create_sheet_sync_runs_table.php` (id, trigger string 20 [`schedule`/`manual`/`cli`], status string 20 [`running`/`success`/`failed`], started_at, finished_at nullable, counts json nullable, errors json nullable, mismatches json nullable, message text nullable, timestamps)
- Create: `app/Models/LookupValue.php`, `app/Models/SheetSyncRun.php` (casts counts/errors/mismatches → array)
- Modify: `app/Models/StockTransaction.php` (fillable += source, sheet_tab, sheet_row, handled_by, reason; const `SOURCE_SHEET = 'sheet'`)
- Modify: `app/Models/Category.php` (fillable += boq_part)
- Test: `tests/Feature/DatabaseSchemaTest.php`

**Interfaces:**
- Produces: tables/columns above; `LookupValue::LIST_UNIT = 'unit'`, `LookupValue::LIST_ADJUSTMENT_REASON = 'adjustment_reason'`; `SheetSyncRun` statuses as constants.

- [ ] Step 1: Add `test_ledger_columns_exist` asserting `Schema::hasColumns('stock_transactions', ['source','sheet_tab','sheet_row','handled_by','reason'])`, `Schema::hasColumn('categories','boq_part')`, `Schema::hasTable('lookup_values')`, `Schema::hasTable('sheet_sync_runs')`.
- [ ] Step 2: `php artisan test --filter=test_ledger_columns_exist` → FAIL.
- [ ] Step 3: Write the migrations and models (each `down()` reverses its `up()`).
- [ ] Step 4: Same command → PASS. Run the full suite: `php artisan test` → still green.
- [ ] Step 5: `git commit -m "feat: schema for sheet ledger sync"`

### Task 2: LedgerSource + LedgerParser

**Files:**
- Create: `app/Services/Ledger/LedgerSource.php` (interface `fetch(): array<string, list<list<string>>>`, keyed by tab name, first row = headers, all cells strings)
- Create: `app/Services/Ledger/ExportFileLedgerSource.php` (constructor `string $path`; parses the `## Sheet name: X` + CSV export format of the uploaded file)
- Create: `app/Services/Ledger/LedgerParser.php` → `parse(array $tabs): LedgerSnapshot`
- Create: `app/Services/Ledger/LedgerSnapshot.php` (readonly props: `items`, `projects`, `units`, `adjustmentReasons`, `movements` [each: tab, row, itemCode, date, quantity(float, signed for adjustments, positive otherwise), type, isOpening, supplier?, project?, reference?, handledBy?, reason?, notes?], `stockOnHand` [itemCode → onHand float], `errors` list<{tab,row,message}>)
- Create: `app/Services/Ledger/LedgerHeaderException.php`
- Create: `tests/Fixtures/asvi_ledger_export.txt` (copy of the uploaded export, unchanged)
- Test: `tests/Unit/LedgerParserTest.php`

**Interfaces:**
- Produces: `LedgerSource::fetch()`, `LedgerParser::parse()`, `LedgerSnapshot`, and the constant `LedgerParser::REQUIRED_HEADERS` (tab → exact header list as in the export, e.g. Deliveries = `Date, Item (pick from list), Item Code, Unit, Qty Received, Supplier, DR / Invoice No., Received By, Remarks`). Header match is trimmed and case-insensitive. Extra trailing columns are allowed. Column positions are looked up by header name, not by index.

- [ ] Step 1: Tests on the fixture:
  - `test_parses_all_483_items` → `count($s->items) === 483`, `$s->items['ASVI-001']['boq_part'] === 'A. MAIN COMPONENTS'`, `['category'] === 'Solar Panels'`, `['supplier'] === 'IAN SOLAR'`
  - `test_skips_sample_rows` → `$s->movements === []` (every movement row in the fixture is SAMPLE)
  - `test_lists` → 15 projects incl. `'Dr. Jhiao'`; units `['pc','unit','set','pair','m','roll','box','pack','tube','lot']`; 6 reasons
  - `test_parses_non_sample_movement`: fixture with the Remarks of Adjustments row 2 cleared → one movement, quantity `-1.0`, type `adjustment`, reason `'Damaged'`, date `2026-12-04`
  - `test_rejects_missing_header`: rename `Qty Issued` → `LedgerHeaderException` whose message contains `Issued` and `Qty Issued`
  - `test_label_fallback_when_code_blank`: blank Item Code, label `ASVI-380 | JOCA …` → itemCode `ASVI-380`
  - `test_bad_date_and_zero_qty_become_row_errors`
- [ ] Step 2: `php artisan test tests/Unit/LedgerParserTest.php` → FAIL.
- [ ] Step 3: Implement. Skip blank rows (no item code and no qty). On Beginning Inventory, skip a row when Opening Qty is empty or 0. Quantities in Deliveries and Issued must be > 0. Adjustments must be ≠ 0.
- [ ] Step 4: Same command → PASS.
- [ ] Step 5: `git commit -m "feat: ledger export parser"`

### Task 3: LedgerSyncService

**Files:**
- Create: `app/Services/Ledger/LedgerSyncService.php` → `sync(LedgerSnapshot $s, string $trigger): SheetSyncRun`
- Create: `app/Services/Ledger/StockStatus.php` → `static label(float $onHand, float $reorderLevel): string` (the rule in Global Constraints)
- Create: `database/seeders/SheetSyncUserSeeder.php` (user `sheet-sync@apollosolar.local`, name "Google Sheet Sync", role staff, `is_active=false`, random password)
- Test: `tests/Feature/LedgerSyncTest.php`

**Interfaces:**
- Consumes: `LedgerSnapshot` (Task 2), models from Task 1.
- Produces: `LedgerSyncService::sync()`, which returns the run with `counts` keys `items_created, items_updated, items_deactivated, movements_upserted, movements_deleted, projects_created, suppliers_created` and `mismatches` = list of `{item_code, sheet_on_hand, db_on_hand}`.

Order inside one `DB::transaction`: lookups → categories → suppliers (from items and deliveries) → projects → items (upsert by sku; codes not in sheet → inactive) → movements (upsert by sheet_tab+sheet_row, `user_id` = sync user, `source='sheet'`, `balance_after` = running balance per item ordered by (transaction_date, sheet_tab order Beginning/Deliveries/Issued/Adjustments, sheet_row)) → delete sheet movements not in the snapshot → set `items.current_stock` = sum of signed quantities per item → compare against `stockOnHand` for items whose sheet row has no SAMPLE-only contribution. The comparison is skipped when the snapshot has no Stock On Hand tab.

- [ ] Step 1: Tests (seed roles, users and sync user, then run `sync()` on snapshots built from the fixture):
  - `test_first_sync_creates_catalog`: 483 items, 12 categories, 4 suppliers, 15 projects. `Item::where('sku','ASVI-151')->first()->category->boq_part === 'B. MOUNTING SYSTEM'`
  - `test_sync_is_idempotent`: second sync gives the same row counts, and `counts.items_created === 0`
  - `test_item_removed_from_sheet_is_deactivated_not_deleted`
  - `test_movements_compute_on_hand`: snapshot with opening 40, delivery 60, issue 60, adjustment −1 for ASVI-001 → `current_stock == 39`, `StockStatus::label(39, 20) === 'OK'`
  - `test_negative_on_hand_matches_sheet`: opening 2, issue 3 → `current_stock == -1`, label `Check: negative`
  - `test_reorder_label`: `StockStatus::label(3,3) === 'Reorder'`, `label(0,0) === 'Out of stock'`
  - `test_deleted_sheet_row_removes_movement`
  - `test_unknown_item_row_is_reported_not_fatal`
  - `test_mismatch_against_stock_on_hand_is_recorded`
- [ ] Step 2: `php artisan test tests/Feature/LedgerSyncTest.php` → FAIL.
- [ ] Step 3: Implement.
- [ ] Step 4: Same command → PASS.
- [ ] Step 5: `git commit -m "feat: sheet-to-database ledger sync service"`

### Task 4: Google Sheets source, command, schedule

**Files:**
- `composer require google/auth`
- Create: `config/google_sheets.php` (`spreadsheet_id`, `credentials_path`, `tabs` = the 7 data tabs, `sync_every_minutes` = 5)
- Create: `app/Services/Ledger/GoogleSheetsLedgerSource.php`: gets a token with `ServiceAccountCredentials` (scope `https://www.googleapis.com/auth/spreadsheets.readonly`), then `GET https://sheets.googleapis.com/v4/spreadsheets/{id}/values:batchGet` with `ranges[]` per tab (`'Tab Name'!A:M`), `valueRenderOption=FORMATTED_VALUE`, `majorDimension=ROWS`. Short rows are padded to the header length.
- Create: `app/Console/Commands/SyncSheetCommand.php`, signature `asvi:sync-sheet {--file= : use an export file instead of Google} {--dry-run}`. Prints the counts table, errors and mismatches. Exit 1 on failure.
- Modify: `routes/console.php`: `Schedule::command('asvi:sync-sheet')->everyFiveMinutes()->withoutOverlapping()`
- Modify: `.env.example`, `.gitignore` (`storage/app/private/google-service-account.json`)
- Test: `tests/Feature/SyncSheetCommandTest.php`

**Interfaces:**
- Consumes: `LedgerSource`, `LedgerParser`, `LedgerSyncService`.
- Produces: `GoogleSheetsLedgerSource implements LedgerSource`. App service provider binds `LedgerSource` → Google source. The `--file` option builds an `ExportFileLedgerSource` instead.

- [ ] Step 1: Tests:
  - `test_command_syncs_from_file`: `artisan asvi:sync-sheet --file=tests/Fixtures/asvi_ledger_export.txt` exits 0, and 483 items exist
  - `test_google_source_parses_batchget`: `Http::fake` a batchGet JSON for 2 tabs, then assert the returned arrays and that the request URL contains `values:batchGet` (credentials faked through a fake token fetcher injected in the constructor)
  - `test_failed_fetch_keeps_data_and_logs_run`: fake 403 → exit 1, existing items untouched, a `SheetSyncRun` with status `failed` and the message stored
  - `test_dry_run_writes_nothing`
- [ ] Step 2: Run → FAIL.  Step 3: Implement.  Step 4: Run → PASS.
- [ ] Step 5: `git commit -m "feat: google sheets source, sync command and schedule"`

### Task 5: Replace demo data, sheet-master lock, admin sync panel

**Files:**
- Create: `app/Console/Commands/PurgeDemoDataCommand.php` `asvi:purge-demo {--force}`. In one transaction it deletes, children first: material_request_items, material_requests, issue_draft_items, issue_drafts, delivery_receipt_items, delivery_receipts, physical_counts, physical_count_sessions, stock_correction_requests, stock_transactions, supplier_receipts, items (forceDelete), subcategories, categories, suppliers, projects, import_logs. Users and roles are kept. Without `--force` it prints the counts and asks for confirmation.
- Move: demo catalog seeders → `database/seeders/DemoDataSeeder.php` (calls Category/Supplier/Project/Item seeders). `DatabaseSeeder` runs only Role, User, SheetSyncUser.
- Modify: every existing test's `setUp` from `seed(DatabaseSeeder::class)` → `seed(DemoDataSeeder::class)` after `DatabaseSeeder` (keeps the existing tests valid)
- Create: `config/inventory.php` (`sheet_is_master` ← `env('INVENTORY_SHEET_IS_MASTER', true)`)
- Create: `app/Http/Middleware/EnsureSheetIsNotMaster.php` (alias `sheet.editable`). When the flag is on, it redirects back with the flash error "This is managed in the Google Sheet. Edit it there; it syncs within 5 minutes."
- Modify: `routes/web.php`: wrap these with `sheet.editable`: items store/update/toggle/restore/destroy; categories, subcategories and suppliers writes; receive-stock delivery/opening; issue-release store and draft approve; return-adjustment return/correction store and approve; physical-count approve; transaction reverse; admin projects store/update/destroy; admin import preview/commit.
- Modify the matching Blade views: wrap their create/edit/post buttons and forms in `@unless(config('inventory.sheet_is_master'))`, and show one notice banner per page.
- Modify: `AdminSettingsController` + `resources/views/admin/index.blade.php`: "Google Sheet Sync" card with the last 10 runs (time, trigger, status, counts, error count) and a **Sync now** button → `POST /admin/sheet-sync` (`admin.sheet-sync.run`, admin only, trigger `manual`)
- Test: `tests/Feature/SheetMasterLockTest.php`, `tests/Feature/PurgeDemoDataTest.php`

- [ ] Step 1: Tests:
  - `test_staff_cannot_post_delivery_when_sheet_is_master`: POST `receive-stock.delivery.store` → redirect with the error, and no new stock_transactions
  - `test_writes_allowed_when_flag_off`: `config(['inventory.sheet_is_master'=>false])` → existing behavior
  - `test_material_requests_still_work_when_sheet_is_master`
  - `test_admin_sync_now_creates_manual_run` (LedgerSource bound to the fixture file)
  - `test_purge_demo_keeps_users_and_roles_and_empties_catalog`
- [ ] Step 2: Run → FAIL.  Step 3: Implement.  Step 4: `php artisan test` (whole suite) → PASS.
- [ ] Step 5: `git commit -m "feat: sheet is master — lock app edits, purge demo data, admin sync panel"`

### Task 6: Inventory List = Stock On Hand; ledger fields in history

**Files:**
- Modify: `app/Http/Controllers/ItemController.php` index query: add conditional sums per item from `stock_transactions where source='sheet'`: `beginning` (is_opening_balance), `delivered` (receive and not opening), `issued` (issue), `adjustments` (adjustment). Default ordering by `sku`. Filters by BOQ Part, Category and Status.
- Modify: `resources/views/items/index.blade.php`: columns exactly `Item Code, Particular, Specs, Unit, BOQ Part, Category, Beginning, Delivered, Issued, Adjustments, On Hand, Reorder Level, Status`. Status badge from `StockStatus::label` (OK green, Reorder amber, Out of stock grey, Check: negative red).
- Modify: `resources/views/items/show.blade.php`: add Brand, Model, Supplier, and a ledger table (Date, Tab, Qty, Supplier/Project, Reference, Received By / Issued To / Approved By, Reason, Remarks).
- Modify: `TransactionHistoryController` index + CSV export + view: add `handled_by`, `reason` and `sheet_tab` columns.
- Test: `tests/Feature/ItemCatalogTest.php`

- [ ] Step 1: `test_inventory_list_matches_stock_on_hand_layout`: after a fixture sync with one non-SAMPLE movement set (opening 40, delivery 60, issue 60, adj −1 on ASVI-001), GET `items.index` → `assertSeeInOrder` the 13 headers, and see `ASVI-001`, `39`, `OK`. `test_history_shows_handled_by_and_reason`.
- [ ] Step 2: Run → FAIL.  Step 3: Implement.  Step 4: `php artisan test` → PASS.
- [ ] Step 5: `git commit -m "feat: inventory list mirrors the Stock On Hand tab"`

### Task 7: Cut-over on the XAMPP database and verification

No new code. The user runs these on Windows (the cloud workspace cannot reach their localhost MySQL):

- [ ] Step 1: Back up: `C:\xampp\mysql\bin\mysqldump -u root asvi_inventory > asvi_inventory_before_sheet_sync.sql`
- [ ] Step 2: Google setup: create a service account in Google Cloud and enable the Sheets API. Save the JSON key to `storage/app/private/google-service-account.json`. **Share the spreadsheet with the service account's email as Viewer.** Set `GOOGLE_SHEETS_SPREADSHEET_ID=1QiUwVjibYxkbCX9ZXp6W7i5FVLznFpmZLxTp1Itind0` in `.env`.
- [ ] Step 3: In the Google Sheet, clear the SAMPLE rows' input cells and the 4 sample Reorder Levels (ASVI-001, 019, 151, 380), as the sheet's own instructions say. Since the sheet is master, a sample reorder level left in the sheet would sync.
- [ ] Step 4: `composer install && php artisan migrate && php artisan db:seed --class=SheetSyncUserSeeder`
- [ ] Step 5: `php artisan asvi:purge-demo`, then confirm.
- [ ] Step 6: `php artisan asvi:sync-sheet --dry-run`, then `php artisan asvi:sync-sheet`. Expected: 483 items created, 12 categories, 4 suppliers, 15 projects, 0 errors, 0 mismatches.
- [ ] Step 7: Keep the scheduler running: create a Windows Task Scheduler entry every 1 minute → `C:\xampp\php\php.exe "C:\xampp\htdocs\ASVI Inventory\artisan" schedule:run`.
- [ ] Step 8: Verify: add a test delivery row in the sheet. Within 5 minutes (or after **Sync now**), the Inventory List On Hand equals the sheet's Stock On Hand for that item. Then remove the row and check the DB follows.
