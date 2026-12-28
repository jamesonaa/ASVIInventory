<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class PortalController extends Controller
{
    /**
     * Shared metadata for the portal modules and upcoming pages.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function modules(): array
    {
        $modules = [
            [
                'key' => 'job-orders',
                'title' => 'Job Orders',
                'description' => 'Approved projects from handover to delivery: BOQ, stock set aside, and what is still to buy.',
                'icon' => 'bi-briefcase',
                'access' => ['job_orders.view', 'job_orders.create', 'warehouse'],
                'phase' => 'Active',
                'route_name' => 'job-orders.index',
            ],
            [
                'key' => 'clients',
                'title' => 'Clients',
                'description' => 'Client profiles: contacts, site, job orders and deliveries.',
                'icon' => 'bi-people',
                'access' => 'clients',
                'phase' => 'Active',
                'route_name' => 'clients.index',
            ],
            [
                'key' => 'rfqs',
                'title' => 'RFQs',
                'description' => 'Requests for quotation: check, email to suppliers, record replies and compare prices.',
                'icon' => 'bi-envelope-paper',
                'access' => 'rfqs',
                'phase' => 'Active',
                'route_name' => 'rfqs.index',
            ],
            [
                'key' => 'supplier-contacts',
                'title' => 'Supplier Contacts',
                'description' => 'Contact person, mobile, email and address of each supplier.',
                'icon' => 'bi-person-rolodex',
                'access' => 'rfqs',
                'phase' => 'Active',
                'route_name' => 'supplier-contacts.index',
            ],
            [
                'key' => 'item-catalog',
                'title' => 'Inventory List',
                'description' => 'Browse solar hardware, SKUs, categories, and current warehouse stock.',
                'icon' => 'bi-box-seam',
                'access' => 'items',
                'phase' => 'Active',
                'route_name' => 'items.index',
            ],
            [
                'key' => 'project-materials',
                'title' => 'Project Materials',
                'description' => 'See every item issued to each project, with totals per item; print or export to CSV.',
                'icon' => 'bi-buildings',
                'access' => 'project_materials',
                'phase' => 'Active',
                'route_name' => 'project-materials.index',
            ],
            [
                'key' => 'bom-check',
                'title' => 'BOM Check',
                'description' => 'Upload a BOQ / BOM and see what is in stock (green), partly (amber), out (red) or not in the catalog (grey); download the result.',
                'icon' => 'bi-list-check',
                'access' => 'bom_check',
                'phase' => 'Active',
                'route_name' => 'bom.index',
            ],
            [
                'key' => 'material-request',
                'title' => 'Material Request',
                'description' => 'Submit and track site material requests for solar installations.',
                'icon' => 'bi-clipboard-check',
                'roles' => ['Admin', 'Staff', 'Crew Lead'],
                'phase' => 'Active',
                'route_name' => 'material-requests.index',
            ],
            [
                'key' => 'physical-count',
                'title' => 'Physical Count',
                'description' => 'Reconcile physical warehouse counts against system balances.',
                'icon' => 'bi-clipboard2-data',
                'access' => 'stock_records',
                'phase' => 'Active',
                'route_name' => 'physical-count.index',
            ],
            [
                'key' => 'transaction-history',
                'title' => 'Transaction History',
                'description' => 'Audit stock movements with user, supplier, and reference logs.',
                'icon' => 'bi-clock-history',
                'access' => 'stock_records',
                'phase' => 'Active',
                'route_name' => 'transaction-history.index',
            ],
            [
                'key' => 'purchase-orders',
                'title' => 'Purchase Orders',
                'description' => 'Copy Purchase Orders into the system so the warehouse can receive them (Warehouse Staff can add them too).',
                'icon' => 'bi-receipt',
                'access' => 'purchase_orders',
                'phase' => 'Active',
                'route_name' => 'purchase-orders.index',
            ],
            [
                'key' => 'warehouse',
                'title' => 'Warehouse',
                'description' => 'Warehouse dashboard: incoming, current and outgoing stock; receive against Purchase Orders.',
                'icon' => 'bi-truck',
                'access' => 'warehouse',
                'phase' => 'Active',
                'route_name' => 'warehouse.dashboard',
            ],
            [
                'key' => 'calendar',
                'title' => 'Calendar',
                'description' => 'What happened on each day: POs issued and received, client deliveries, BOM checks, supplier deliveries and projects.',
                'icon' => 'bi-calendar3',
                'access' => 'calendar',
                'phase' => 'Active',
                'route_name' => 'calendar.index',
            ],
            [
                'key' => 'admin-settings',
                'title' => 'Admin Settings',
                'description' => 'Manage user accounts, role assignments, and system settings.',
                'icon' => 'bi-gear',
                'roles' => ['Admin'],
                'phase' => 'Active',
                'route_name' => 'admin.index',
            ],
        ];

        // Modules switched off in config/inventory.php ("modules") are left out of Home and the menus.
        $switches = ['material-request' => 'material_requests', 'physical-count' => 'physical_count'];

        return array_values(array_filter(
            $modules,
            fn (array $module): bool => ! isset($switches[$module['key']])
                || (bool) config('inventory.modules.'.$switches[$module['key']], false),
        ));
    }

    /**
     * Return all portal modules annotated with whether the given user can access each one.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function modulesForUser(?User $user): array
    {
        return array_map(function (array $module) use ($user): array {
            $allowed = $user !== null && self::opensModule($user, $module);

            return [
                ...$module,
                'allowed' => $allowed,
                'url' => $module['route_name']
                    ? route($module['route_name'])
                    : route('portal.coming-soon', $module['key']),
            ];
        }, self::modules());
    }

    /** @param  array<string, mixed>  $module  "access" names areas (App\Support\Access); the others go by role */
    public static function opensModule(User $user, array $module): bool
    {
        return isset($module['access']) ? $user->canUse($module['access']) : $user->hasRole($module['roles'] ?? []);
    }

    /**
     * Display the Staff Portal landing page.
     */
    public function index(): View|RedirectResponse
    {
        // Warehouse Staff only see their own dashboard.
        if (auth()->user()?->usesWarehouseMenu()) {
            return redirect()->route('warehouse.dashboard');
        }

        return view('portal.index', [
            'modules' => self::modulesForUser(auth()->user()),
        ]);
    }

    /**
     * Display an honest "Coming Soon" page for modules not yet built.
     */
    public function comingSoon(string $module): View
    {
        $specialPages = [
            'dashboard' => [
                'key' => 'dashboard',
                'title' => 'Inventory Dashboard',
                'description' => 'Summary metrics, low-stock alerts, and recent stock movements will appear here once built.',
                'icon' => 'bi-speedometer2',
                'roles' => ['Admin', 'Staff', 'Crew Lead'],
                'phase' => 'Phase 5',
            ],
        ];

        $modulesByKey = collect(self::modules())->keyBy('key')->all();
        $selected = $modulesByKey[$module] ?? $specialPages[$module] ?? null;

        abort_if($selected === null, 404);

        if (! Gate::allows('access-module', [$selected])) {
            $roleName = auth()->user()?->role?->name ?? 'Unassigned';

            abort(403, "Your role ({$roleName}) does not have access to this module. Contact an Admin if you need access.");
        }

        return view('portal.coming-soon', [
            'module' => $selected,
        ]);
    }
}
