<?php

return [
    /*
     | When true, the Google Sheet ledger is the master copy of the inventory. The routes below
     | are refused and their forms are greyed out, because anything entered in the app would be
     | overwritten or contradicted by the next sync. Set INVENTORY_SHEET_IS_MASTER=false to
     | return to entering stock in the app.
     */
    'sheet_is_master' => (bool) env('INVENTORY_SHEET_IS_MASTER', true),

    'sheet_locked_message' => 'This is managed in the Google Sheet (ASVI Inventory Ledger). Make the change there; the app updates at 1 AM and 1 PM, or right away when an admin presses Sync now.',

    'sheet_locked_routes' => [
        'items.store', 'items.update', 'items.toggle-active', 'items.restore', 'items.destroy',
        'categories.store', 'categories.update', 'categories.destroy',
        'subcategories.store', 'subcategories.destroy',
        'suppliers.store', 'suppliers.update', 'suppliers.destroy',
        'receive-stock.delivery.store', 'receive-stock.opening.store',
        'issue-release.store', 'issue-release.pending.approve', 'issue-release.void',
        'return-adjustment.return.store', 'return-adjustment.correction.store', 'return-adjustment.correction.approve',
        'physical-count.counts.approve',
        'transaction-history.reverse',
        'admin.projects.store', 'admin.projects.update', 'admin.projects.destroy',
        'admin.import.preview', 'admin.import.commit',
    ],

    /* Pages that show the "Managed in the Google Sheet" banner. */
    'sheet_locked_pages' => [
        'items.*', 'categories.*', 'suppliers.*', 'receive-stock.*', 'issue-release.*',
        'return-adjustment.*', 'physical-count.*', 'transaction-history.*',
    ],
];
