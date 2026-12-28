<?php

namespace Tests\Feature;

use App\Services\Ledger\LedgerSource;
use App\Services\Sheets\GoogleOAuth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class GoogleOAuthTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/asvi-oauth-'.uniqid();
        mkdir($this->dir);
        file_put_contents($this->dir.'/client.json', json_encode(['installed' => ['client_id' => 'cid', 'client_secret' => 'sec']]));
        config([
            'google_sheets.credentials_path' => $this->dir.'/no-key.json',
            'google_sheets.oauth_client_path' => $this->dir.'/client.json',
            'google_sheets.oauth_token_path' => $this->dir.'/token',
        ]);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir.'/*'));
        rmdir($this->dir);
        parent::tearDown();
    }

    private function fakeGoogle(string $scope = GoogleOAuth::SCOPE): void
    {
        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['access_token' => 'at', 'refresh_token' => 'secret-refresh', 'scope' => $scope]),
            'sheets.googleapis.com/*' => Http::response(['valueRanges' => []]),
        ]);
    }

    public function test_sign_in_is_stored_encrypted_and_used_to_read_the_sheet(): void
    {
        $this->fakeGoogle();
        app(GoogleOAuth::class)->connect('code', 'http://127.0.0.1:1', 'verifier');

        $this->assertStringNotContainsString('secret-refresh', file_get_contents($this->dir.'/token'));

        app(LedgerSource::class)->fetch();

        Http::assertSent(fn ($r) => ($r['grant_type'] ?? '') === 'refresh_token' && $r['refresh_token'] === 'secret-refresh');
        Http::assertSent(fn ($r) => str_contains($r->url(), 'sheets.googleapis.com') && $r->hasHeader('Authorization', 'Bearer at'));
    }

    public function test_sign_in_without_sheets_permission_is_rejected(): void
    {
        $this->fakeGoogle('openid');

        try {
            app(GoogleOAuth::class)->connect('code', 'http://127.0.0.1:1', 'verifier');
            $this->fail('Expected the sign-in to be rejected.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('not allowed', $e->getMessage());
        }
        $this->assertFileDoesNotExist($this->dir.'/token');
    }

    public function test_revoked_access_asks_to_sign_in_again(): void
    {
        $this->fakeGoogle();
        app(GoogleOAuth::class)->connect('code', 'http://127.0.0.1:1', 'verifier');
        Cache::flush();
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake(['*' => Http::response(['error' => 'invalid_grant'], 400)]);

        $this->expectExceptionMessage('asvi:google-login');
        app(GoogleOAuth::class)->accessToken();
    }

    public function test_service_account_is_still_used_when_google_is_not_connected(): void
    {
        $this->expectExceptionMessage('service account key not found');
        app(LedgerSource::class)->fetch();
    }
}
