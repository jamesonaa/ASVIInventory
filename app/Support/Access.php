<?php

namespace App\Support;

use App\Models\Role;

/**
 * What an account may open. A role has its usual areas; an Admin can tick other ones per account
 * (users.access). Admins always have everything, so Admin itself is a role and not a box.
 */
class Access
{
    /**
     * "roles" have the area by default; "needs" is ticked along with it, because the area does not work without it.
     *
     * @var array<string, array{group: string, label: string, hint: string, roles: list<string>, needs?: string}>
     */
    public const AREAS = [
        'job_orders.create' => [
            'group' => 'Projects', 'label' => 'Make job orders', 'hint' => 'Enter the approved BOQ and hand it over. Sees own job orders.',
            'roles' => [Role::SLUG_PROJECT_OWNER],
        ],
        'job_orders.view' => [
            'group' => 'Projects', 'label' => 'See all job orders', 'hint' => 'Materials and status, no prices.',
            'roles' => [Role::SLUG_SECRETARY, Role::SLUG_TECHNICAL],
        ],
        'job_orders.boq' => [
            'group' => 'Projects', 'label' => 'See the BOQ', 'hint' => 'The approved BOQ and its revisions. Without this box, only the BOM.',
            'roles' => [Role::SLUG_TECHNICAL], 'needs' => 'job_orders.view',
        ],
        'job_orders.book' => [
            'group' => 'Projects', 'label' => 'Book job orders', 'hint' => 'Accept, return or cancel, open the signed CONFORME, edit clients.',
            'roles' => [Role::SLUG_SECRETARY], 'needs' => 'job_orders.view',
        ],
        'clients' => [
            'group' => 'Projects', 'label' => 'Clients', 'hint' => 'Contact details, sites and their job orders.',
            'roles' => [Role::SLUG_PROJECT_OWNER, Role::SLUG_SECRETARY, Role::SLUG_TECHNICAL],
        ],
        'calendar' => [
            'group' => 'Projects', 'label' => 'Calendar', 'hint' => 'Projects and deliveries by day. POs, RFQs, job orders and BOM checks show only if the account has them too.',
            'roles' => [Role::SLUG_WAREHOUSE, Role::SLUG_PROJECT_OWNER, Role::SLUG_SECRETARY, Role::SLUG_TECHNICAL],
        ],
        'rfqs' => [
            'group' => 'Buying', 'label' => 'RFQs', 'hint' => 'Make and email RFQs, supplier contacts. No prices.',
            'roles' => [Role::SLUG_SECRETARY], 'needs' => 'job_orders.view',
        ],
        'purchase_orders' => [
            'group' => 'Buying', 'label' => 'Purchase orders', 'hint' => 'See and add POs. No prices.',
            'roles' => [Role::SLUG_WAREHOUSE, Role::SLUG_SECRETARY],
        ],
        'supplier_prices' => [
            'group' => 'Buying', 'label' => 'Supplier prices', 'hint' => 'What each item costs: on RFQs and POs. Records quotations and compares suppliers.',
            'roles' => [],
        ],
        'warehouse' => [
            'group' => 'Warehouse', 'label' => 'Receive and deliver', 'hint' => 'Changes stock and writes to the Google Sheet. Sees booked job orders.',
            'roles' => [Role::SLUG_WAREHOUSE],
        ],
        'items' => [
            'group' => 'Inventory', 'label' => 'Inventory list', 'hint' => 'Items, stock, QR codes and the stock overview.',
            'roles' => [Role::SLUG_STAFF, Role::SLUG_CREW_LEAD, Role::SLUG_WAREHOUSE],
        ],
        'items.edit' => [
            'group' => 'Inventory', 'label' => 'Edit items', 'hint' => 'Items, categories and suppliers, when not managed by the Google Sheet.',
            'roles' => [Role::SLUG_STAFF], 'needs' => 'items',
        ],
        'project_materials' => [
            'group' => 'Inventory', 'label' => 'Project materials', 'hint' => 'What was issued to each project.',
            'roles' => [Role::SLUG_STAFF, Role::SLUG_CREW_LEAD, Role::SLUG_WAREHOUSE],
        ],
        'bom_check' => [
            'group' => 'Inventory', 'label' => 'BOM check', 'hint' => 'Upload a BOQ file and compare it with stock.',
            'roles' => [],
        ],
        'stock_records' => [
            'group' => 'Inventory', 'label' => 'Transaction history', 'hint' => 'Every stock movement.',
            'roles' => [Role::SLUG_STAFF],
        ],
    ];

    /** @return list<string> */
    public static function defaultsFor(?string $role): array
    {
        return array_keys($role === Role::SLUG_ADMIN ? self::AREAS : array_filter(self::AREAS, fn (array $area) => in_array($role, $area['roles'], true)));
    }

    /**
     * What to store for an account: null when it is simply what the role has.
     *
     * @param  list<string>  $ticked
     * @return list<string>|null
     */
    public static function toStore(string $role, array $ticked): ?array
    {
        foreach ($ticked as $area) {
            $ticked[] = self::AREAS[$area]['needs'] ?? $area;
        }
        $access = array_values(array_intersect(array_keys(self::AREAS), $ticked));

        return $role === Role::SLUG_ADMIN || $access === self::defaultsFor($role) ? null : $access;
    }
}
