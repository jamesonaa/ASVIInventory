<?php

namespace App\Providers;

use App\Http\Controllers\PortalController;
use App\Models\Item;
use App\Models\MaterialRequest;
use App\Models\Role;
use App\Models\User;
use App\Policies\ItemPolicy;
use App\Policies\MaterialRequestPolicy;
use App\Services\Activity\ActivityRecorder;
use App\Services\Bom\BomComparison;
use App\Services\Bom\BomMatcher;
use App\Services\Ledger\GoogleSheetsLedgerSource;
use App\Services\Ledger\LedgerSource;
use App\Services\Pricelist\Pricelist;
use App\Services\Purchasing\ClaudePoDocumentReader;
use App\Services\Purchasing\GeminiPoDocumentReader;
use App\Services\Purchasing\PoDocumentReader;
use App\Services\Rfq\GmailRfqMailer;
use App\Services\Rfq\RfqMailer;
use App\Services\Sheets\DeliveryWriter;
use App\Services\Sheets\GoogleOAuth;
use App\Services\Sheets\GoogleSheetsDeliveryWriter;
use App\Services\Sheets\GoogleSheetsIssueWriter;
use App\Services\Sheets\IssueWriter;
use Closure;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(GoogleOAuth::class, fn () => new GoogleOAuth(
            (string) config('google_sheets.oauth_client_path'),
            (string) config('google_sheets.oauth_token_path'),
            (int) config('google_sheets.timeout_seconds', 30),
        ));

        // A separate sign-in: RFQs may go out from another Google account than the one that reads the sheet.
        $this->app->bind('google.gmail', fn () => new GoogleOAuth(
            (string) config('google_sheets.oauth_client_path'),
            (string) config('google_sheets.gmail_token_path'),
            (int) config('google_sheets.timeout_seconds', 30),
            GoogleOAuth::GMAIL_SCOPE,
        ));
        $this->app->bind(RfqMailer::class, fn ($app) => new GmailRfqMailer(
            $app->make('google.gmail'), (string) config('company.rfq_from'), (string) config('company.name'),
        ));

        $this->app->bind(LedgerSource::class, fn () => new GoogleSheetsLedgerSource(
            (string) config('google_sheets.spreadsheet_id'),
            (string) config('google_sheets.credentials_path'),
            (array) config('google_sheets.tabs'),
            (int) config('google_sheets.timeout_seconds', 30),
            $this->googleTokenFetcher(),
        ));

        $this->app->scoped(Pricelist::class, fn () => new Pricelist(
            blank(config('google_sheets.pricelist_spreadsheet_id')) ? null : new GoogleSheetsLedgerSource(
                (string) config('google_sheets.pricelist_spreadsheet_id'),
                (string) config('google_sheets.credentials_path'),
                [(string) config('google_sheets.pricelist_tab')],
                (int) config('google_sheets.timeout_seconds', 30),
                $this->googleTokenFetcher(),
            ),
            (string) config('google_sheets.pricelist_tab'),
            $this->app->make(BomMatcher::class),
            $this->app->make(BomComparison::class),
        ));

        $this->app->bind(DeliveryWriter::class, fn () => new GoogleSheetsDeliveryWriter(
            (string) config('google_sheets.spreadsheet_id'),
            (string) config('google_sheets.credentials_path'),
            (int) config('google_sheets.timeout_seconds', 30),
            $this->googleTokenFetcher(),
        ));

        $this->app->bind(IssueWriter::class, fn () => new GoogleSheetsIssueWriter(
            (string) config('google_sheets.spreadsheet_id'),
            (string) config('google_sheets.credentials_path'),
            (int) config('google_sheets.timeout_seconds', 30),
            $this->googleTokenFetcher(),
        ));

        $this->app->bind(PoDocumentReader::class, fn () => config('services.po_scan.provider') === 'gemini'
            ? new GeminiPoDocumentReader(
                config('services.po_scan.gemini_api_key'),
                (string) (config('services.po_scan.model') ?: 'gemini-3.6-flash'),
                (int) config('services.po_scan.timeout_seconds', 120),
            )
            : new ClaudePoDocumentReader(
                config('services.po_scan.api_key'),
                (string) (config('services.po_scan.model') ?: 'claude-opus-5-5'),
                (int) config('services.po_scan.timeout_seconds', 120),
            ));
    }

    /** A service-account key wins when present; otherwise the Google sign-in is used, if there is one. */
    private function googleTokenFetcher(): ?Closure
    {
        $google = $this->app->make(GoogleOAuth::class);

        return ! is_file((string) config('google_sheets.credentials_path')) && $google->isConnected()
            ? fn (): string => $google->accessToken()
            : null;
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Paginator::useBootstrapFive();

        // Calendar activity (PO issued/received, deliveries, BOM checks), written as those records are saved.
        ActivityRecorder::register();

        Gate::policy(Item::class, ItemPolicy::class);
        Gate::policy(MaterialRequest::class, MaterialRequestPolicy::class);

        Gate::before(function (User $user): ?bool {
            if (! $user->is_active) {
                return false;
            }

            if ($user->isAdmin()) {
                return true;
            }

            return null;
        });

        Gate::define('access-admin', fn (User $user): bool => $user->isAdmin());

        Gate::define('view-catalog', fn (User $user): bool => $user->canUse('items'));

        Gate::define('manage-catalog', fn (User $user): bool => $user->canUse('items.edit'));

        Gate::define('manage-stock', fn (User $user): bool => $user->canUse('stock_records'));

        Gate::define('create-material-request', fn (User $user): bool => $user->hasRole([
            Role::SLUG_ADMIN,
            Role::SLUG_CREW_LEAD,
        ]));

        Gate::define('access-module', function (User $user, array $module): bool {
            return PortalController::opensModule($user, $module);
        });
    }
}
