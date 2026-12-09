<?php

namespace Tests\Feature;

use App\Models\Item;
use App\Models\SheetSyncRun;
use App\Services\Ledger\GoogleSheetsLedgerSource;
use App\Services\Ledger\LedgerSource;
use Database\Seeders\RoleSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SyncSheetCommandTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleSeeder::class, UserSeeder::class]);
    }

    public function test_command_syncs_from_file(): void
    {
        $this->artisan('asvi:sync-sheet', ['--file' => base_path('tests/Fixtures/asvi_ledger_export.txt')])
            ->expectsOutputToContain('Sync finished.')
            ->assertExitCode(0);

        $this->assertSame(483, Item::query()->count());
        $this->assertSame(SheetSyncRun::TRIGGER_CLI, SheetSyncRun::query()->firstOrFail()->trigger);
    }

    public function test_dry_run_writes_nothing(): void
    {
        $this->artisan('asvi:sync-sheet', ['--file' => base_path('tests/Fixtures/asvi_ledger_export.txt'), '--dry-run' => true])
            ->expectsOutputToContain('Dry run')
            ->assertExitCode(0);

        $this->assertSame(0, Item::query()->count());
    }

    public function test_google_source_parses_batchget(): void
    {
        Http::fake([
            'sheets.googleapis.com/*' => Http::response(['valueRanges' => [
                ['range' => "'Items'!A1:K2", 'values' => [['Item Code', 'Particular'], ['ASVI-001', 'Panel']]],
                ['range' => "'Lists'!A1:C1", 'values' => [['Projects', 'Adjustment Reasons', 'Units'], [], ['STALLION', '', 12]]],
            ]]),
        ]);

        $tabs = (new GoogleSheetsLedgerSource('sheet123', '/nope', ['Items', 'Lists'], 5, fn () => 'tok'))->fetch();

        $this->assertSame([['Item Code', 'Particular'], ['ASVI-001', 'Panel']], $tabs['Items']);
        $this->assertSame([], $tabs['Lists'][1]);
        $this->assertSame(['STALLION', '', '12'], $tabs['Lists'][2]);
        Http::assertSent(function (Request $r) {
            return str_contains($r->url(), '/spreadsheets/sheet123/values:batchGet?')
                && str_contains($r->url(), 'ranges='.rawurlencode("'Items'!A:Z"))
                && str_contains($r->url(), 'valueRenderOption=FORMATTED_VALUE')
                && $r->hasHeader('Authorization', 'Bearer tok');
        });
    }

    public function test_google_source_signs_in_with_service_account_key(): void
    {
        $private = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($private, $pem);
        $public = openssl_pkey_get_details($private)['key'];
        $keyPath = tempnam(sys_get_temp_dir(), 'sa');
        file_put_contents($keyPath, json_encode([
            'type' => 'service_account',
            'client_email' => 'sheet-sync@test.iam.gserviceaccount.com',
            'private_key' => $pem,
            'token_uri' => 'https://oauth2.googleapis.com/token',
        ]));

        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'real-token', 'expires_in' => 3599]),
            'sheets.googleapis.com/*' => Http::response(['valueRanges' => [['values' => [['Item Code']]]]]),
        ]);

        (new GoogleSheetsLedgerSource('sheet123', $keyPath, ['Items']))->fetch();

        Http::assertSent(function (Request $r) use ($public) {
            if (! str_contains($r->url(), 'oauth2.googleapis.com/token')) {
                return false;
            }
            [$h, $c, $sig] = explode('.', $r['assertion']);
            $claims = json_decode(base64_decode(strtr($c, '-_', '+/')), true);
            $valid = openssl_verify("$h.$c", base64_decode(strtr($sig, '-_', '+/')), $public, OPENSSL_ALGO_SHA256) === 1;

            return $valid
                && $r['grant_type'] === 'urn:ietf:params:oauth:grant-type:jwt-bearer'
                && $claims['iss'] === 'sheet-sync@test.iam.gserviceaccount.com'
                && $claims['scope'] === 'https://www.googleapis.com/auth/spreadsheets.readonly';
        });
        Http::assertSent(fn (Request $r) => $r->hasHeader('Authorization', 'Bearer real-token'));
        unlink($keyPath);
    }

    public function test_failed_fetch_keeps_data_and_logs_run(): void
    {
        $this->artisan('asvi:sync-sheet', ['--file' => base_path('tests/Fixtures/asvi_ledger_export.txt')])->assertExitCode(0);
        Http::fake(['sheets.googleapis.com/*' => Http::response(['error' => ['message' => 'The caller does not have permission']], 403)]);
        $this->app->bind(LedgerSource::class, fn () => new GoogleSheetsLedgerSource('sheet123', '/nope', ['Items'], 5, fn () => 'tok'));

        $this->artisan('asvi:sync-sheet', ['--scheduled' => true])
            ->expectsOutputToContain('Share the Google Sheet')
            ->assertExitCode(1);

        $this->assertSame(483, Item::query()->count());
        $run = SheetSyncRun::query()->latest('id')->firstOrFail();
        $this->assertSame(SheetSyncRun::STATUS_FAILED, $run->status);
        $this->assertSame(SheetSyncRun::TRIGGER_SCHEDULE, $run->trigger);
        $this->assertStringContainsString('403', $run->message);
    }

    public function test_missing_key_file_is_a_clear_failure(): void
    {
        $this->app->bind(LedgerSource::class, fn () => new GoogleSheetsLedgerSource('sheet123', '/no/such/key.json', ['Items']));

        $this->artisan('asvi:sync-sheet')
            ->expectsOutputToContain('service account key not found')
            ->assertExitCode(1);
    }

    public function test_sync_is_scheduled_every_five_minutes(): void
    {
        $this->artisan('schedule:list')
            ->expectsOutputToContain('*/5 * * * *  php artisan asvi:sync-sheet --scheduled')
            ->assertExitCode(0);
    }
}
