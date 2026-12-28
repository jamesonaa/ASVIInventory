<?php

namespace Tests\Feature;

use App\Services\Rfq\GmailRfqMailer;
use App\Services\Sheets\GoogleOAuth;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class GmailRfqMailerTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/asvi-gmail-'.uniqid();
        mkdir($this->dir);
        file_put_contents($this->dir.'/client.json', json_encode(['installed' => ['client_id' => 'id', 'client_secret' => 'secret']]));
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir.'/*'));
        rmdir($this->dir);
        parent::tearDown();
    }

    private function mailer(bool $connected = true): GmailRfqMailer
    {
        if ($connected) {
            file_put_contents($this->dir.'/token', Crypt::encryptString('refresh'));
        }

        return new GmailRfqMailer(new GoogleOAuth($this->dir.'/client.json', $this->dir.'/token', 5, GoogleOAuth::GMAIL_SCOPE), 'office@asvi.test', 'Apollo Solar');
    }

    public function test_it_is_ready_only_after_signing_in(): void
    {
        $this->assertFalse($this->mailer(false)->isReady());
        $this->assertTrue($this->mailer()->isReady());
    }

    public function test_the_email_has_the_message_and_the_pdf(): void
    {
        Http::fake(['oauth2.googleapis.com/*' => Http::response(['access_token' => 'tok']), 'gmail.googleapis.com/*' => Http::response(['id' => 'abc'])]);

        $this->assertSame('abc', $this->mailer()->send('sales@supplier.test', 'boss@asvi.test', 'Request for Quotation', "Dear Ana,\n\nPiña ₱", 'RFQ-1.pdf', '%PDF-1.7 test'));

        Http::assertSent(function (Request $r): bool {
            if (! str_contains($r->url(), 'gmail')) {
                return false;
            }
            $mime = base64_decode(strtr($r['raw'], '-_', '+/'));

            return $r->hasHeader('Authorization', 'Bearer tok') && str_contains($mime, 'To: sales@supplier.test') && str_contains($mime, 'Cc: boss@asvi.test')
                && str_contains($mime, 'office@asvi.test') && str_contains($mime, 'RFQ-1.pdf') && str_contains($mime, base64_encode('%PDF-1.7 test'));
        });
    }

    public function test_refusals_and_timeouts_are_reported(): void
    {
        Http::fake(['oauth2.googleapis.com/*' => Http::response(['access_token' => 'tok']), 'gmail.googleapis.com/*' => Http::sequence()
            ->push(['error' => ['message' => 'Quota exceeded']], 429)->whenEmpty(fn () => throw new ConnectionException('timeout'))]);
        foreach (['Quota exceeded', 'Check the Sent folder'] as $expected) {
            try {
                $this->mailer()->send('a@b.test', null, 's', 'b', 'f.pdf', 'x');
                $this->fail('An exception was expected.');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString($expected, $e->getMessage());
            }
        }
    }
}
