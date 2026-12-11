@if(session('success'))
    <div class="alert alert-success alert-dismissible fade show shadow-sm mb-3" role="alert">
        <i class="bi bi-check-circle-fill me-2"></i>{{ session('success') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
@endif

@if(session('error'))
    <div class="alert alert-danger alert-dismissible fade show shadow-sm mb-3" role="alert">
        <i class="bi bi-exclamation-triangle-fill me-2"></i>{{ session('error') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
@endif

@if(session('info'))
    <div class="alert alert-info alert-dismissible fade show shadow-sm mb-3" role="alert">
        <i class="bi bi-info-circle-fill me-2"></i>{{ session('info') }}
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
@endif

@if($errors->any())
    <div class="alert alert-danger alert-dismissible fade show shadow-sm mb-3" role="alert">
        <div class="fw-semibold mb-1"><i class="bi bi-exclamation-circle-fill me-2"></i>Please review the errors below:</div>
        <ul class="mb-0 ps-3 small">
            @foreach($errors->all() as $error)
                <li>{{ $error }}</li>
            @endforeach
        </ul>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
@endif

@if(config('inventory.sheet_is_master') && request()->routeIs(config('inventory.sheet_locked_pages', [])))
    @php
        $sheetLastSync = \App\Models\SheetSyncRun::latestSuccessful()?->finished_at;
        $sheetLockedPatterns = collect(config('inventory.sheet_locked_routes', []))
            ->map(fn ($name) => \Illuminate\Support\Facades\Route::getRoutes()->getByName($name)?->uri())
            ->filter()
            ->map(fn ($uri) => '/'.preg_replace('/\\\\\{[^}]+\\\\\}/', '[^/]+', preg_quote($uri, '/')).'$')
            ->values();
    @endphp
    <div class="alert alert-info shadow-sm mb-3 d-flex align-items-start gap-2" role="status">
        <i class="bi bi-cloud-check-fill fs-5"></i>
        <div class="small">
            <div class="fw-semibold">Managed in the Google Sheet</div>
            Stock and catalog changes are made in the
            <a href="https://docs.google.com/spreadsheets/d/{{ config('google_sheets.spreadsheet_id') }}/edit" target="_blank" rel="noopener">ASVI Inventory Ledger</a>.
            This page updates from the sheet right away when stock is received or dispatched here, and every couple of minutes while it is open.
            Last update: {{ $sheetLastSync ? $sheetLastSync->diffForHumans() : 'not synced yet' }}.
        </div>
    </div>
    <div hidden id="sheetLockConfig" data-sheet-locked-patterns='@json($sheetLockedPatterns)'></div>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            var cfg = document.getElementById('sheetLockConfig');
            if (!cfg) { return; }
            var patterns = JSON.parse(cfg.dataset.sheetLockedPatterns || '[]').map(function (p) { return new RegExp(p); });
            document.querySelectorAll('form').forEach(function (form) {
                if ((form.getAttribute('method') || 'get').toLowerCase() !== 'post') { return; }
                var path;
                try { path = decodeURI(new URL(form.action, window.location.href).pathname); } catch (e) { return; }
                if (!patterns.some(function (re) { return re.test(path); })) { return; }
                form.querySelectorAll('input:not([type=hidden]), select, textarea, button').forEach(function (el) {
                    if (el.matches('[data-bs-dismiss]')) { return; }
                    el.disabled = true;
                    el.title = 'Managed in the Google Sheet';
                });
                if (!form.querySelector('.sheet-lock-note')) {
                    var note = document.createElement('div');
                    note.className = 'sheet-lock-note small text-muted mb-2';
                    note.innerHTML = '<i class="bi bi-lock-fill me-1"></i>Read-only here. Edit the Google Sheet instead.';
                    form.prepend(note);
                }
            });
        });
    </script>
@endif
