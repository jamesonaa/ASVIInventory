<?php

namespace Tests\Feature;

use App\Services\Purchasing\ClaudePoDocumentReader;
use App\Services\Purchasing\GeminiPoDocumentReader;
use App\Services\Purchasing\PoDocumentReader;
use App\Services\Purchasing\PoScanException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GeminiPoReaderTest extends TestCase
{
    public function test_sends_document_schema_and_catalog_and_parses_json(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => '{"po_number":"PO-9","lines":[]}']]]]],
        ])]);

        $data = (new GeminiPoDocumentReader('test-key', 'gemini-3.6-flash'))->read('PDFBYTES', 'application/pdf', 'ASVI-001 | Panel | pc');

        $this->assertSame('PO-9', $data['po_number']);
        Http::assertSent(function (Request $r) {
            return str_contains($r->url(), '/models/gemini-3.6-flash:generateContent')
                && $r->hasHeader('x-goog-api-key', 'test-key')
                && $r['contents'][0]['parts'][0]['inlineData'] === ['mimeType' => 'application/pdf', 'data' => base64_encode('PDFBYTES')]
                && $r['generationConfig']['responseJsonSchema'] === ClaudePoDocumentReader::schema()
                && str_contains($r['systemInstruction']['parts'][1]['text'], 'ASVI-001 | Panel | pc');
        });
    }

    public function test_explains_quota_bad_key_and_blocked_replies(): void
    {
        $reader = new GeminiPoDocumentReader('k');
        foreach ([
            [Http::response(['error' => ['status' => 'RESOURCE_EXHAUSTED', 'message' => 'quota']], 429), 'free scanning limit'],
            [Http::response(['error' => ['status' => 'INVALID_ARGUMENT', 'message' => 'API key not valid']], 400), 'not accepted'],
            [Http::response(['promptFeedback' => ['blockReason' => 'OTHER']]), 'type the details in'],
            [Http::response(['candidates' => [['finishReason' => 'STOP', 'content' => ['parts' => [['text' => 'not json']]]]]]), 'no details came back'],
        ] as [$response, $expected]) {
            Http::swap(new \Illuminate\Http\Client\Factory);
            Http::fake(['*' => $response]);
            try {
                $reader->read('x', 'image/jpeg', '');
                $this->fail('expected an exception');
            } catch (PoScanException $e) {
                $this->assertStringContainsString($expected, $e->getMessage());
            }
        }
    }

    public function test_provider_follows_the_keys_in_settings(): void
    {
        config(['services.po_scan.provider' => 'gemini', 'services.po_scan.gemini_api_key' => 'g']);
        $this->assertInstanceOf(GeminiPoDocumentReader::class, app(PoDocumentReader::class));
        $this->assertTrue(app(PoDocumentReader::class)->isConfigured());

        config(['services.po_scan.provider' => 'anthropic', 'services.po_scan.api_key' => null]);
        $this->assertInstanceOf(ClaudePoDocumentReader::class, app(PoDocumentReader::class));
        $this->assertFalse(app(PoDocumentReader::class)->isConfigured());
    }
}
