<?php

namespace App\Http\Controllers;

use App\Services\Ledger\StockStatus;
use App\Http\Requests\Items\StoreItemRequest;
use App\Http\Requests\Items\UpdateItemRequest;
use App\Models\Category;
use App\Models\Item;
use App\Models\StockTransaction;
use App\Models\Subcategory;
use App\Models\Supplier;
use App\Models\SupplierReceipt;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ItemController extends Controller
{
    /** Status chips of the Stock On Hand tab: filter key => label. */
    private const LEDGER_STATUS_FILTERS = [
        'ok' => StockStatus::OK,
        'reorder' => StockStatus::REORDER,
        'out_of_stock' => StockStatus::OUT_OF_STOCK,
        'negative' => StockStatus::NEGATIVE,
    ];

    /**
     * Beginning / Delivered / Issued / Adjustments totals from the Google Sheet rows, like the Stock On Hand tab.
     */
    private function withLedgerTotals(Builder $query): void
    {
        $sheet = fn ($q) => $q->where('source', StockTransaction::SOURCE_SHEET);

        $query->withSum(['stockTransactions as ledger_beginning' => fn ($q) => $sheet($q)->where('is_opening_balance', true)], 'quantity')
            ->withSum(['stockTransactions as ledger_delivered' => fn ($q) => $sheet($q)->where('type', StockTransaction::TYPE_RECEIVE)->where('is_opening_balance', false)], 'quantity')
            ->withSum(['stockTransactions as ledger_issued' => fn ($q) => $sheet($q)->where('type', StockTransaction::TYPE_ISSUE)], 'quantity')
            ->withSum(['stockTransactions as ledger_adjustments' => fn ($q) => $sheet($q)->where('type', StockTransaction::TYPE_ADJUSTMENT)], 'quantity');
    }

    /**
     * Same rules as StockStatus::label(), in SQL.
     */
    private function applyLedgerStatus(Builder $query, string $key): Builder
    {
        return match ($key) {
            'negative' => $query->where('current_stock', '<', 0),
            'out_of_stock' => $query->where('current_stock', '=', 0),
            'reorder' => $query->where('current_stock', '>', 0)->where('min_stock_level', '>', 0)->whereColumn('current_stock', '<=', 'min_stock_level'),
            'ok' => $query->where('current_stock', '>', 0)->where(fn (Builder $q) => $q->where('min_stock_level', '<=', 0)->orWhereColumn('current_stock', '>', 'min_stock_level')),
            default => $query,
        };
    }

    private function applyCatalogBaseFilters(Builder $query, string $search, int $categoryId, bool $showInactive): void
    {
        if ($showInactive) {
            $query->withTrashed();
        } else {
            $query->where('is_active', true);
        }

        $query->when($search !== '', function (Builder $builder) use ($search): void {
            $builder->where(function (Builder $sub) use ($search): void {
                $sub->where('name', 'like', "%{$search}%")
                    ->orWhere('sku', 'like', "%{$search}%")
                    ->orWhere('brand', 'like', "%{$search}%")
                    ->orWhere('model', 'like', "%{$search}%")
                    ->orWhere('spec', 'like', "%{$search}%")
                    ->orWhere('old_name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        })->when($categoryId > 0, fn (Builder $builder) => $builder->where('category_id', $categoryId));
    }

    public function index(Request $request): View
    {
        Gate::authorize('viewAny', Item::class);

        $search = trim($request->string('q')->toString());
        $categoryId = $request->integer('category_id');
        $status = $request->string('status')->toString();
        $showInactive = $request->boolean('show_inactive');
        $perPage = in_array($request->integer('per_page'), [10, 25, 50, 100], true)
            ? $request->integer('per_page')
            : 25;

        $baseCountQuery = Item::query();
        $this->applyCatalogBaseFilters($baseCountQuery, $search, $categoryId, $showInactive);

        $allCount = (clone $baseCountQuery)->count();
        $belowMinCount = (clone $baseCountQuery)
            ->where('min_stock_level', '>', 0)
            ->whereRaw('(current_stock - reserved_stock) > 0')
            ->whereRaw('(current_stock - reserved_stock) <= min_stock_level')
            ->count();
        $outOfStockCount = (clone $baseCountQuery)
            ->whereRaw('(current_stock - reserved_stock) <= 0')
            ->count();
        // "In stock": the same items the warehouse dashboard's Count tile counts (on hand above zero).
        $inStockCount = (clone $baseCountQuery)->where('current_stock', '>', 0)->count();

        $ledgerMode = (bool) config('inventory.sheet_is_master');
        $boqPart = trim($request->string('boq_part')->toString());

        $itemsQuery = Item::query()->with(['category', 'subcategory']);
        $this->applyCatalogBaseFilters($itemsQuery, $search, $categoryId, $showInactive);

        if ($ledgerMode) {
            $itemsQuery->when($boqPart !== '', fn (Builder $q) => $q->whereHas('category', fn (Builder $c) => $c->where('boq_part', $boqPart)));
            $this->withLedgerTotals($itemsQuery);

            $ledgerCountQuery = (clone $baseCountQuery)
                ->when($boqPart !== '', fn (Builder $q) => $q->whereHas('category', fn (Builder $c) => $c->where('boq_part', $boqPart)));
            $allCount = (clone $ledgerCountQuery)->count();
            $ledgerCounts = [];
            foreach (array_keys(self::LEDGER_STATUS_FILTERS) as $key) {
                $ledgerCounts[$key] = $this->applyLedgerStatus(clone $ledgerCountQuery, $key)->count();
            }
            if (isset(self::LEDGER_STATUS_FILTERS[$status])) {
                $this->applyLedgerStatus($itemsQuery, $status);
            } elseif ($status === 'in_stock') {
                $itemsQuery->where('items.current_stock', '>', 0);
            }
        } else {
            match ($status) {
                'below_min' => $itemsQuery
                    ->where('min_stock_level', '>', 0)
                    ->whereRaw('(current_stock - reserved_stock) > 0')
                    ->whereRaw('(current_stock - reserved_stock) <= min_stock_level'),
                'out_of_stock' => $itemsQuery->whereRaw('(current_stock - reserved_stock) <= 0'),
                'in_stock' => $itemsQuery->where('items.current_stock', '>', 0),
                default => null,
            };
        }

        $items = $itemsQuery
            ->orderByRaw('deleted_at IS NOT NULL')
            ->orderByDesc('is_active')
            ->orderBy('sku')
            ->paginate($perPage)
            ->withQueryString();

        return view('items.index', [
            'items' => $items,
            'categories' => Category::query()->orderBy('name')->get(),
            'subcategories' => Subcategory::query()->orderBy('name')->get(),
            'suppliers' => Supplier::query()->where('is_active', true)->orderBy('name')->get(),
            'units' => Item::UNITS,
            'activeItemTotal' => Item::query()->where('is_active', true)->count(),
            'categoryTotal' => Category::query()->count(),
            'search' => $search,
            'categoryId' => $categoryId,
            'status' => $status,
            'showInactive' => $showInactive,
            'perPage' => $perPage,
            'counts' => [
                'all' => $allCount,
                'below_min' => $belowMinCount,
                'out_of_stock' => $outOfStockCount,
                'in_stock' => $inStockCount,
            ],
            'ledgerMode' => $ledgerMode,
            'ledgerCounts' => $ledgerCounts ?? [],
            'ledgerStatusFilters' => self::LEDGER_STATUS_FILTERS,
            'boqPart' => $boqPart,
            'boqParts' => Category::query()->whereNotNull('boq_part')->distinct()->orderBy('boq_part')->pluck('boq_part'),
        ]);
    }

    public function store(StoreItemRequest $request): RedirectResponse
    {
        $validated = $request->validated();
        $category = Category::query()->findOrFail($validated['category_id']);

        $item = DB::transaction(function () use ($validated, $category, $request): Item {
            $item = Item::query()->create([
                'name' => $validated['name'],
                'sku' => Item::generateNextSku($category),
                'category_id' => $category->id,
                'subcategory_id' => $validated['subcategory_id'] ?? null,
                'brand' => $validated['brand'] ?? null,
                'model' => $validated['model'] ?? null,
                'spec' => $validated['spec'] ?? null,
                'old_name' => $validated['old_name'] ?? null,
                'default_supplier_id' => $validated['default_supplier_id'] ?? null,
                'description' => $validated['description'] ?? null,
                'unit' => $validated['unit'],
                'min_stock_level' => $validated['min_stock_level'],
                'reorder_qty' => $validated['reorder_qty'] ?? null,
                'is_active' => true,
            ]);

            $openingReceipt = SupplierReceipt::query()->create([
                'supplier_id' => $validated['default_supplier_id'] ?? null,
                'project_id' => null,
                'user_id' => $request->user()->id,
                'dr_number' => null,
                'received_date' => now()->toDateString(),
                'is_opening_balance' => true,
                'is_direct_purchase' => false,
                'remarks' => "Opening balance on creation of [{$item->sku}].",
            ]);

            $item->recordTransaction([
                'type' => StockTransaction::TYPE_RECEIVE,
                'quantity' => $validated['initial_stock'],
                'user_id' => $request->user()->id,
                'supplier_id' => $validated['default_supplier_id'] ?? null,
                'supplier_receipt_id' => $openingReceipt->id,
                'transaction_date' => now()->toDateString(),
                'reference' => 'OPENING-BALANCE',
                'notes' => 'Opening balance recorded upon item creation.',
                'is_opening_balance' => true,
            ]);

            return $item;
        });

        return redirect()->route('items.index')
            ->with('success', "Item [{$item->sku}] {$item->name} created with opening balance.");
    }

    public function show(Item $item): View
    {
        Gate::authorize('view', $item);

        $item->load(['category', 'subcategory', 'defaultSupplier']);
        $transactions = $item->stockTransactions()
            ->with(['user', 'supplier', 'project'])
            ->latest('transaction_date')
            ->latest('id')
            ->paginate(10);

        return view('items.show', [
            'item' => $item,
            'transactions' => $transactions,
        ]);
    }

    public function update(UpdateItemRequest $request, Item $item): RedirectResponse
    {
        $validated = $request->validated();

        // SKU is intentionally read-only after creation.
        $item->update([
            'name' => $validated['name'],
            'category_id' => $validated['category_id'],
            'subcategory_id' => $validated['subcategory_id'] ?? null,
            'brand' => $validated['brand'] ?? null,
            'model' => $validated['model'] ?? null,
            'spec' => $validated['spec'] ?? null,
            'old_name' => $validated['old_name'] ?? null,
            'default_supplier_id' => $validated['default_supplier_id'] ?? null,
            'description' => $validated['description'] ?? null,
            'unit' => $validated['unit'],
            'min_stock_level' => $validated['min_stock_level'],
            'reorder_qty' => $validated['reorder_qty'] ?? null,
            'is_active' => $request->boolean('is_active'),
        ]);

        return redirect()->route('items.index')
            ->with('success', "Item [{$item->sku}] {$item->name} updated.");
    }

    public function toggleActive(Item $item): RedirectResponse
    {
        Gate::authorize('update', $item);

        $item->update(['is_active' => ! $item->is_active]);
        $state = $item->is_active ? 'reactivated' : 'deactivated';

        return redirect()->back()
            ->with('success', "Item [{$item->sku}] {$item->name} has been {$state}.");
    }

    public function restore(int $itemId): RedirectResponse
    {
        $item = Item::withTrashed()->findOrFail($itemId);
        Gate::authorize('update', $item);

        $item->restore();
        $item->update(['is_active' => true]);

        return redirect()->route('items.index', ['show_inactive' => 1])
            ->with('success', "Item [{$item->sku}] {$item->name} has been restored.");
    }

    public function destroy(Item $item): RedirectResponse
    {
        Gate::authorize('delete', $item);

        if ($item->hasNonOpeningTransactions()) {
            return redirect()->route('items.index')
                ->with('error', "Cannot delete [{$item->sku}] {$item->name} because it has stock transaction history beyond the opening balance. Deactivate it instead.");
        }

        $label = "[{$item->sku}] {$item->name}";

        DB::transaction(function () use ($item): void {
            $item->update(['is_active' => false]);
            $item->delete();
        });

        return redirect()->route('items.index')
            ->with('success', "Item {$label} has been removed from active catalog.");
    }
}
