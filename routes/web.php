<?php

use App\Http\Controllers\AdminSettingsController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\BomController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DeliverController;
use App\Http\Controllers\ItemController;
use App\Http\Controllers\JobOrderController;
use App\Http\Controllers\MaterialRequestController;
use App\Http\Controllers\PhysicalCountController;
use App\Http\Controllers\PortalController;
use App\Http\Controllers\ProjectMaterialsController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\QrCodeController;
use App\Http\Controllers\RfqController;
use App\Http\Controllers\SupplierContactController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\TransactionHistoryController;
use App\Http\Controllers\WarehouseController;
use Illuminate\Support\Facades\Route;

// One-time phone setup for the https:// scanner address (read-only, no sign-in needed).
Route::view('/phone-setup', 'phone.setup')->name('phone.setup');

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->name('login.attempt');
});

Route::middleware(['auth', 'active', 'sheet.editable'])->group(function (): void {
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

    Route::get('/', [PortalController::class, 'index'])->name('portal.index');
    Route::get('/dashboard', [DashboardController::class, 'index'])->middleware('sheet.autosync')->name('dashboard');
    Route::get('/dashboard/inventory', [DashboardController::class, 'inventory'])->middleware(['access:items', 'sheet.autosync'])->name('dashboard.inventory');

    Route::get('/account/password', [PasswordController::class, 'edit'])->name('account.password.edit');
    Route::put('/account/password', [PasswordController::class, 'update'])->name('account.password.update');

    // Item Catalog (Admin & Staff can CRUD; Crew Lead can view only)
    Route::get('/items', [ItemController::class, 'index'])
        ->middleware('access:items')
        ->middleware('sheet.autosync')
        ->name('items.index');

    // Warehouse Staff: own dashboard (Incoming / Count / Outgoing) and Receive from a Purchase Order
    Route::middleware('access:warehouse')->group(function (): void {
        Route::get('/warehouse', [WarehouseController::class, 'dashboard'])->middleware('sheet.autosync')->name('warehouse.dashboard');
        Route::get('/warehouse/receive', [WarehouseController::class, 'receiveIndex'])->name('warehouse.receive.index');
        Route::get('/warehouse/receive/{purchaseOrder}', [WarehouseController::class, 'receiveShow'])->name('warehouse.receive.show');
        Route::post('/warehouse/receive/{purchaseOrder}', [WarehouseController::class, 'receiveStore'])->name('warehouse.receive.store');
        Route::get('/warehouse/deliver', [DeliverController::class, 'clients'])->name('warehouse.deliver.index');
        Route::post('/warehouse/clients', [DeliverController::class, 'storeClient'])->name('warehouse.clients.store');
        Route::get('/warehouse/deliver/items', [DeliverController::class, 'items'])->name('warehouse.deliver.items');
        Route::post('/warehouse/deliver', [DeliverController::class, 'store'])->name('warehouse.deliver.store');
        Route::get('/warehouse/schedules', [DeliverController::class, 'schedules'])->name('warehouse.schedules.index');
        Route::put('/warehouse/deliveries/{delivery}/schedule', [DeliverController::class, 'schedule'])->name('warehouse.deliveries.schedule');
        Route::post('/warehouse/deliveries/{delivery}/dispatch', [DeliverController::class, 'dispatch'])->name('warehouse.deliveries.dispatch');
        Route::post('/warehouse/deliveries/{delivery}/cancel', [DeliverController::class, 'cancel'])->name('warehouse.deliveries.cancel');

        // Deliver what is set aside for a booked job order
        Route::get('/job-orders/{jobOrder}/deliver', [JobOrderController::class, 'deliverForm'])->name('job-orders.deliver.form');
        Route::post('/job-orders/{jobOrder}/deliver', [JobOrderController::class, 'deliver'])->name('job-orders.deliver');
    });

    Route::get('/calendar', [CalendarController::class, 'index'])
        ->middleware('access:calendar')
        ->name('calendar.index');

    // Job orders: the project owner makes them and hands them over, the secretary books them.
    // Which ones an account may open is decided by JobOrder::visibleTo().
    Route::middleware('access:job_orders.create')->group(function (): void {
        Route::get('/job-orders/create', [JobOrderController::class, 'create'])->name('job-orders.create');
        Route::post('/job-orders', [JobOrderController::class, 'store'])->name('job-orders.store');
        Route::get('/job-orders/{jobOrder}/edit', [JobOrderController::class, 'edit'])->name('job-orders.edit');
        Route::put('/job-orders/{jobOrder}', [JobOrderController::class, 'update'])->name('job-orders.update');
        Route::post('/job-orders/{jobOrder}/hand-over', [JobOrderController::class, 'handOver'])->name('job-orders.hand-over');
        Route::get('/job-orders/{jobOrder}/revise', [JobOrderController::class, 'reviseForm'])->name('job-orders.revise.form');
        Route::post('/job-orders/{jobOrder}/revise', [JobOrderController::class, 'revise'])->name('job-orders.revise');
    });
    Route::middleware('access:job_orders.create,job_orders.book')->group(function (): void {
        Route::get('/job-orders/{jobOrder}/conforme', [JobOrderController::class, 'conforme'])->name('job-orders.conforme');
        Route::post('/job-orders/{jobOrder}/cancel', [JobOrderController::class, 'cancel'])->name('job-orders.cancel');
    });
    Route::middleware('access:job_orders.book')->group(function (): void {
        Route::post('/job-orders/{jobOrder}/book', [JobOrderController::class, 'book'])->name('job-orders.book');
        Route::post('/job-orders/{jobOrder}/return', [JobOrderController::class, 'sendBack'])->name('job-orders.return');
        Route::post('/job-orders/{jobOrder}/check-stock', [JobOrderController::class, 'checkStock'])->name('job-orders.check-stock');

        Route::put('/clients/{client}', [ClientController::class, 'update'])->name('clients.update');
    });
    // Requests for quotation. Prices show only to accounts with supplier_prices.
    Route::middleware('access:rfqs')->group(function (): void {
        Route::get('/rfqs', [RfqController::class, 'index'])->name('rfqs.index');
        Route::post('/job-orders/{jobOrder}/rfqs', [RfqController::class, 'store'])->name('rfqs.store');
        Route::get('/job-orders/{jobOrder}/auto-rfqs', [RfqController::class, 'auto'])->name('rfqs.auto');
        Route::post('/job-orders/{jobOrder}/auto-rfqs', [RfqController::class, 'autoStore'])->name('rfqs.auto.store');
        Route::get('/job-orders/{jobOrder}/compare', [RfqController::class, 'compare'])->middleware('access:supplier_prices')->name('rfqs.compare');
        Route::get('/rfqs/{rfq}', [RfqController::class, 'show'])->name('rfqs.show');
        Route::put('/rfqs/{rfq}', [RfqController::class, 'update'])->name('rfqs.update');
        Route::get('/rfqs/{rfq}/pdf', [RfqController::class, 'pdf'])->name('rfqs.pdf');
        Route::post('/rfqs/{rfq}/send', [RfqController::class, 'send'])->middleware('throttle:20,1')->name('rfqs.send');
        Route::post('/rfqs/{rfq}/mark-sent', [RfqController::class, 'markSent'])->name('rfqs.mark-sent');
        Route::post('/rfqs/{rfq}/reply', [RfqController::class, 'reply'])->middleware('access:supplier_prices')->name('rfqs.reply');
        Route::post('/rfqs/{rfq}/cancel', [RfqController::class, 'cancel'])->name('rfqs.cancel');

        Route::get('/supplier-contacts', [SupplierContactController::class, 'index'])->name('supplier-contacts.index');
        Route::put('/supplier-contacts/{supplier}', [SupplierContactController::class, 'update'])->name('supplier-contacts.update');
    });
    Route::middleware('access:clients')->group(function (): void {
        Route::get('/clients', [ClientController::class, 'index'])->name('clients.index');
        Route::get('/clients/{client}', [ClientController::class, 'show'])->name('clients.show');
    });
    Route::middleware('access:job_orders.view,job_orders.create,warehouse')->group(function (): void {
        Route::get('/job-orders', [JobOrderController::class, 'index'])->name('job-orders.index');
        Route::get('/job-orders/{jobOrder}', [JobOrderController::class, 'show'])->name('job-orders.show');
    });

    // Purchase Orders: Admin, Secretary and Warehouse Staff add them; only Admin cancels (below)
    Route::middleware('access:purchase_orders')->group(function (): void {
        Route::get('/purchase-orders', [PurchaseOrderController::class, 'index'])->name('purchase-orders.index');
        Route::get('/purchase-orders/create', [PurchaseOrderController::class, 'create'])->name('purchase-orders.create');
        Route::post('/purchase-orders/scan', [PurchaseOrderController::class, 'scan'])->middleware('throttle:20,1')->name('purchase-orders.scan');
        Route::post('/purchase-orders', [PurchaseOrderController::class, 'store'])->name('purchase-orders.store');
        Route::get('/purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'show'])->name('purchase-orders.show');
        Route::put('/purchase-orders/{purchaseOrder}/prices', [PurchaseOrderController::class, 'prices'])->middleware('access:supplier_prices')->name('purchase-orders.prices');
        Route::get('/purchase-orders/{purchaseOrder}/print', [PurchaseOrderController::class, 'print'])->name('purchase-orders.print');
    });

    // Material Requests (Admin, Staff [read-only], Crew Lead [scoped]).
    // Hidden unless config('inventory.modules.material_requests') is on.
    Route::middleware('module:material_requests')->group(function (): void {
        Route::get('/material-requests', [MaterialRequestController::class, 'index'])
            ->middleware('role:admin,staff,crew_lead')
            ->name('material-requests.index');

        Route::post('/material-requests', [MaterialRequestController::class, 'store'])
            ->middleware('role:admin,crew_lead')
            ->name('material-requests.store');

        Route::get('/material-requests/{materialRequest}', [MaterialRequestController::class, 'show'])
            ->middleware('role:admin,staff,crew_lead')
            ->name('material-requests.show');

        Route::post('/material-requests/{materialRequest}/cancel', [MaterialRequestController::class, 'cancel'])
            ->middleware('role:admin,crew_lead')
            ->name('material-requests.cancel');

        Route::middleware('role:admin')->group(function (): void {
            Route::post('/material-requests/{materialRequest}/approve', [MaterialRequestController::class, 'approve'])
                ->name('material-requests.approve');
            Route::post('/material-requests/{materialRequest}/reject', [MaterialRequestController::class, 'reject'])
                ->name('material-requests.reject');
        });
    });

    Route::middleware('access:items.edit')->group(function (): void {
        Route::post('/items', [ItemController::class, 'store'])->name('items.store');
        Route::put('/items/{item}', [ItemController::class, 'update'])->name('items.update');
        Route::patch('/items/{item}/toggle-active', [ItemController::class, 'toggleActive'])->name('items.toggle-active');
        Route::patch('/items/{itemId}/restore', [ItemController::class, 'restore'])->name('items.restore');
        Route::delete('/items/{item}', [ItemController::class, 'destroy'])->name('items.destroy');

        Route::resource('categories', CategoryController::class)->except(['show', 'create', 'edit']);
        Route::post('/subcategories', [CategoryController::class, 'storeSubcategory'])->name('subcategories.store');
        Route::delete('/subcategories/{subcategory}', [CategoryController::class, 'destroySubcategory'])->name('subcategories.destroy');
        Route::resource('suppliers', SupplierController::class)->except(['show', 'create', 'edit']);

    });
    Route::middleware('access:stock_records')->group(function (): void {
        // Physical Count (hidden unless config('inventory.modules.physical_count') is on)
        Route::middleware('module:physical_count')->group(function (): void {
            Route::get('/physical-count', [PhysicalCountController::class, 'index'])->name('physical-count.index');
            Route::post('/physical-count', [PhysicalCountController::class, 'store'])->name('physical-count.store');
            Route::get('/physical-count/sessions/{session}', [PhysicalCountController::class, 'show'])->name('physical-count.show');
        });

        // Transaction History
        Route::get('/transaction-history', [TransactionHistoryController::class, 'index'])->name('transaction-history.index');
        Route::get('/transaction-history/export', [TransactionHistoryController::class, 'exportCsv'])->name('transaction-history.export');
    });

    // Admin-only Physical Count Approvals, Transaction Reversals & Admin Settings
    Route::middleware('role:admin')->group(function (): void {
        Route::middleware('module:physical_count')->group(function (): void {
            Route::post('/physical-count/counts/{physicalCount}/approve', [PhysicalCountController::class, 'approve'])->name('physical-count.counts.approve');
            Route::post('/physical-count/counts/{physicalCount}/reject', [PhysicalCountController::class, 'reject'])->name('physical-count.counts.reject');
        });
        Route::post('/transaction-history/{stockTransaction}/reverse', [TransactionHistoryController::class, 'reverse'])->name('transaction-history.reverse');

        // Cancelling a Purchase Order stays with Admin
        Route::post('/purchase-orders/{purchaseOrder}/cancel', [PurchaseOrderController::class, 'cancel'])->name('purchase-orders.cancel');

        Route::get('/admin', [AdminSettingsController::class, 'index'])->name('admin.index');
        Route::post('/admin/sheet-sync', [AdminSettingsController::class, 'runSheetSync'])->name('admin.sheet-sync.run');
        Route::post('/admin/users', [AdminSettingsController::class, 'storeUser'])->name('admin.users.store');
        Route::put('/admin/users/{user}', [AdminSettingsController::class, 'updateUser'])->name('admin.users.update');
        Route::post('/admin/projects', [AdminSettingsController::class, 'storeProject'])->name('admin.projects.store');
        Route::put('/admin/projects/{project}', [AdminSettingsController::class, 'updateProject'])->name('admin.projects.update');
        Route::delete('/admin/projects/{project}', [AdminSettingsController::class, 'destroyProject'])->name('admin.projects.destroy');
        Route::get('/admin/import/template/{type}', [AdminSettingsController::class, 'downloadImportTemplate'])->name('admin.import.template');
        Route::post('/admin/import/preview', [AdminSettingsController::class, 'previewImport'])->name('admin.import.preview');
        Route::post('/admin/import/commit', [AdminSettingsController::class, 'commitImport'])->name('admin.import.commit');
    });

    // Item QR codes: view / download / print labels, and the scanner with its lookup
    Route::middleware('access:items')->group(function (): void {
        Route::get('/items/qr/labels', [QrCodeController::class, 'labels'])->name('items.qr.labels');
        Route::get('/items/{item}/qr.svg', [QrCodeController::class, 'image'])->name('items.qr.image');
        Route::get('/items/{item}/qr/download', [QrCodeController::class, 'download'])->name('items.qr.download');
        Route::get('/items/{item}/qr-label.svg', [QrCodeController::class, 'labelImage'])->name('items.qr.label-image');
        Route::get('/items/{item}/qr/label', [QrCodeController::class, 'label'])->name('items.qr.label');
        Route::get('/qr/scan', [QrCodeController::class, 'scanner'])->name('qr.scan');
        Route::get('/qr/lookup', [QrCodeController::class, 'lookup'])->middleware('throttle:120,1')->name('qr.lookup');
    });

    // BOM Check: upload a BOQ, compare it with stock, download the coloured result (read-only on stock)
    Route::middleware('access:bom_check')->group(function (): void {
        Route::get('/bom-check', [BomController::class, 'index'])->name('bom.index');
        Route::post('/bom-check', [BomController::class, 'store'])->middleware('throttle:20,1')->name('bom.store');
        Route::get('/bom-check/{bom}', [BomController::class, 'show'])->name('bom.show');
        Route::patch('/bom-check/{bom}/lines/{line}', [BomController::class, 'updateLine'])->name('bom.lines.update');
        Route::get('/bom-check/{bom}/export/{format}', [BomController::class, 'export'])->whereIn('format', ['xlsx', 'csv'])->name('bom.export');
        Route::get('/bom-check/{bom}/print', [BomController::class, 'print'])->name('bom.print');
        Route::get('/bom-check/{bom}/original', [BomController::class, 'original'])->name('bom.original');
    });

    // Project Materials (read-only): what was issued to each project, from the ledger's Issued tab
    Route::middleware('access:project_materials')->group(function (): void {
        Route::get('/project-materials', [ProjectMaterialsController::class, 'index'])->middleware('sheet.autosync')->name('project-materials.index');
        Route::get('/project-materials/{project}', [ProjectMaterialsController::class, 'show'])->middleware('sheet.autosync')->name('project-materials.show');
        Route::get('/project-materials/{project}/print', [ProjectMaterialsController::class, 'print'])->name('project-materials.print');
        Route::get('/project-materials/{project}/export', [ProjectMaterialsController::class, 'export'])->name('project-materials.export');
    });

    Route::get('/items/{item}', [ItemController::class, 'show'])
        ->middleware('access:items')
        ->name('items.show');

    // Upcoming module placeholders (protected by role middleware + Gate)
    Route::get('/coming-soon/admin-settings', [PortalController::class, 'comingSoon'])
        ->defaults('module', 'admin-settings')
        ->middleware('role:admin')
        ->name('portal.coming-soon.admin-settings');

    Route::get('/coming-soon/{module}', [PortalController::class, 'comingSoon'])
        ->name('portal.coming-soon');
});

// Inventory Chat: direct messages between any two active accounts. Added on its own; nothing above changes.
// Each throttle has its own name, so the reads the chat polls with never use up the sends.
Route::middleware(['auth', 'active'])->group(function (): void {
    Route::get('/chat/conversations', [\App\Http\Controllers\ChatController::class, 'conversations'])
        ->middleware('throttle:120,1,chat-read')
        ->name('chat.conversations');
    Route::get('/chat/{user}/messages', [\App\Http\Controllers\ChatController::class, 'messages'])
        ->middleware('throttle:120,1,chat-read')
        ->name('chat.messages');
    Route::post('/chat/{user}/messages', [\App\Http\Controllers\ChatController::class, 'send'])
        ->middleware('throttle:30,1,chat-send')
        ->name('chat.send');
});
