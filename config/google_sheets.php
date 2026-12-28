<?php

return [
    /*
     | The ASVI Inventory Ledger Google Sheet (the part of its URL between /d/ and /edit).
     */
    'spreadsheet_id' => env('GOOGLE_SHEETS_SPREADSHEET_ID', '1QiUwVjibYxkbCX9ZXp6W7i5FVLznFpmZLxTp1Itind0'),

    /*
     | Service-account JSON key. The sheet must be shared (Viewer) with that account's email.
     */
    'credentials_path' => env('GOOGLE_SERVICE_ACCOUNT_JSON', storage_path('app/private/google-service-account.json')),

    /*
     | The General Pricelist Google Sheet: what suppliers ask per product, read for "Auto-generate RFQs".
     | The connected Google account must be able to open it. Empty turns the pricelist off.
     */
    'pricelist_spreadsheet_id' => env('PRICELIST_SPREADSHEET_ID'),
    'pricelist_tab' => env('PRICELIST_TAB', 'General Pricelist'),

    /*
     | Google sign-in, for organizations that block service-account keys: a "Desktop app" OAuth client file,
     | then `php artisan asvi:google-login` once. Ignored while a service-account key exists.
     */
    'oauth_client_path' => env('GOOGLE_OAUTH_CLIENT_JSON', storage_path('app/private/google-oauth-client.json')),
    'oauth_token_path' => storage_path('app/private/google-oauth-token'),
    'gmail_token_path' => storage_path('app/private/google-gmail-token'),

    /*
     | Tabs read on every sync.
     */
    'tabs' => ['Items', 'Lists', 'Beginning Inventory', 'Deliveries', 'Issued', 'Adjustments', 'Stock On Hand'],

    'sync_every_minutes' => (int) env('GOOGLE_SHEETS_SYNC_MINUTES', 5),

    /*
     | No fixed schedule: receiving and dispatching sync at once, and opening the dashboard, Inventory List or
     | Project Materials syncs (after the page is sent) when the last sync is older than this many seconds.
     */
    'auto_sync_on_open' => (bool) env('GOOGLE_SHEETS_AUTO_SYNC', true),
    'auto_sync_after_seconds' => (int) env('GOOGLE_SHEETS_AUTO_SYNC_SECONDS', 120),

    'timeout_seconds' => 30,
];
