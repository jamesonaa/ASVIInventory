<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Item;
use App\Models\Role;
use App\Services\Calendar\OperationsCalendar;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request, OperationsCalendar $calendar): View|RedirectResponse
    {
        $user = $request->user();

        // Warehouse staff have their own dashboard (Incoming / Count / Outgoing).
        if ($user->hasRole(Role::SLUG_WAREHOUSE)) {
            return redirect()->route('warehouse.dashboard');
        }

        // 1. Summary Card Aggregates (soft-deleted items excluded automatically by SoftDeletes)
        $itemCounts = Item::query()
            ->selectRaw('COUNT(*) as total')
            ->selectRaw('SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) as active_count')
            ->selectRaw('SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END) as inactive_count')
            ->selectRaw('SUM(CASE WHEN is_active = 1 AND min_stock_level > 0 AND (current_stock - reserved_stock) > 0 AND (current_stock - reserved_stock) <= min_stock_level THEN 1 ELSE 0 END) as low_stock_count')
            ->selectRaw('SUM(CASE WHEN is_active = 1 AND (current_stock - reserved_stock) <= 0 THEN 1 ELSE 0 END) as out_of_stock_count')
            ->first();

        $summary = [
            'total_items' => (int) ($itemCounts->total ?? 0),
            'active_items' => (int) ($itemCounts->active_count ?? 0),
            'inactive_items' => (int) ($itemCounts->inactive_count ?? 0),
            'total_categories' => Category::query()->count(),
            'low_stock' => (int) ($itemCounts->low_stock_count ?? 0),
            'out_of_stock' => (int) ($itemCounts->out_of_stock_count ?? 0),
        ];

        // 2. Chart Data (Aggregated only)
        $categoryStats = Category::query()
            ->leftJoin('items', function ($join): void {
                $join->on('categories.id', '=', 'items.category_id')
                    ->whereNull('items.deleted_at')
                    ->where('items.is_active', '=', 1);
            })
            ->select('categories.id', 'categories.name')
            ->selectRaw('COUNT(items.id) as item_count')
            ->selectRaw('COALESCE(SUM(items.current_stock), 0) as total_stock')
            ->groupBy('categories.id', 'categories.name')
            ->orderBy('categories.name')
            ->get();

        $pieChart = [
            'labels' => $categoryStats->pluck('name')->values()->all(),
            'data' => $categoryStats->pluck('item_count')->map(fn ($v) => (int) $v)->values()->all(),
        ];

        $topItems = Item::query()
            ->where('is_active', true)
            ->orderByDesc('current_stock')
            ->limit(8)
            ->get(['name', 'sku', 'current_stock']);

        $barChart = [
            'by_category' => [
                'labels' => $categoryStats->pluck('name')->values()->all(),
                'data' => $categoryStats->pluck('total_stock')->map(fn ($v) => round((float) $v, 2))->values()->all(),
            ],
            'by_item' => [
                'labels' => $topItems->map(fn ($i) => $i->sku)->values()->all(),
                'data' => $topItems->pluck('current_stock')->map(fn ($v) => round((float) $v, 2))->values()->all(),
            ],
        ];

        $histRow = Item::query()
            ->where('is_active', true)
            ->selectRaw('
                SUM(CASE WHEN current_stock <= 0 THEN 1 ELSE 0 END) as bucket_0,
                SUM(CASE WHEN current_stock > 0 AND current_stock <= 10 THEN 1 ELSE 0 END) as bucket_1_10,
                SUM(CASE WHEN current_stock > 10 AND current_stock <= 50 THEN 1 ELSE 0 END) as bucket_11_50,
                SUM(CASE WHEN current_stock > 50 AND current_stock <= 100 THEN 1 ELSE 0 END) as bucket_51_100,
                SUM(CASE WHEN current_stock > 100 THEN 1 ELSE 0 END) as bucket_100_plus
            ')
            ->first();

        $histogramChart = [
            'labels' => ['0', '1–10', '11–50', '51–100', '100+'],
            'data' => [
                (int) ($histRow->bucket_0 ?? 0),
                (int) ($histRow->bucket_1_10 ?? 0),
                (int) ($histRow->bucket_11_50 ?? 0),
                (int) ($histRow->bucket_51_100 ?? 0),
                (int) ($histRow->bucket_100_plus ?? 0),
            ],
        ];

        // 3. Month-View Calendar (supplier deliveries, projects by status, and logged activity)
        ['currentMonth' => $currentMonth, 'eventsByDay' => $eventsByDay] = $calendar->forMonth($request->string('month')->toString());

        // Quick Actions with role access metadata
        $quickActions = [
            [
                'label' => 'Add Item',
                'icon' => 'bi-plus-circle',
                'url' => route('items.index', ['open' => 'create']),
                'allowed' => $user->hasRole([Role::SLUG_ADMIN, Role::SLUG_STAFF]),
            ],
            [
                'label' => 'Receive from PO',
                'icon' => 'bi-box-arrow-in-down',
                'url' => route('warehouse.receive.index'),
                'allowed' => $user->hasRole([Role::SLUG_ADMIN, Role::SLUG_WAREHOUSE]),
            ],
            [
                'label' => 'New Request',
                'icon' => 'bi-clipboard-plus',
                'url' => route('material-requests.index'),
                'allowed' => config('inventory.modules.material_requests')
                    && $user->hasRole([Role::SLUG_ADMIN, Role::SLUG_CREW_LEAD]),
            ],
            [
                'label' => 'Deliver',
                'icon' => 'bi-truck',
                'url' => route('warehouse.deliver.index'),
                'allowed' => $user->hasRole([Role::SLUG_ADMIN, Role::SLUG_WAREHOUSE]),
            ],
        ];

        return view('dashboard.index', [
            'summary' => $summary,
            'pieChart' => $pieChart,
            'barChart' => $barChart,
            'histogramChart' => $histogramChart,
            'currentMonth' => $currentMonth,
            'prevMonth' => $currentMonth->copy()->subMonth()->format('Y-m'),
            'nextMonth' => $currentMonth->copy()->addMonth()->format('Y-m'),
            'eventsByDay' => $eventsByDay,
            'quickActions' => $quickActions,
        ]);
    }
}
