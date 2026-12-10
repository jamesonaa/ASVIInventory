<?php

namespace App\Services\Purchasing;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Reads a PO photo or PDF with Google Gemini (free tier from aistudio.google.com) and returns the
 * same fields as the Claude reader: same instructions, same JSON schema.
 */
class GeminiPoDocumentReader implements PoDocumentReader
{
    private const ENDPOINT = 'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent';

    public function __construct(
        #[\SensitiveParameter] private readonly ?string $apiKey,
        private readonly string $model = 'gemini-3.6-flash',
        private readonly int $timeoutSeconds = 120,
    ) {}

    public function isConfigured(): bool
    {
        return is_string($this->apiKey) && trim($this->apiKey) !== '';
    }

    public function read(string $bytes, string $mimeType, string $catalog): array
    {
        if (! $this->isConfigured()) {
            throw new PoScanException('Scanning is not set up yet. Ask the admin to add the Gemini API key (GEMINI_API_KEY) to the app settings.');
        }

        $body = [
            'systemInstruction' => ['parts' => [
                ['text' => ClaudePoDocumentReader::instructions()],
                ['text' => "ASVI Item List (CODE | name | unit):\n".$catalog],
            ]],
            'contents' => [[
                'role' => 'user',
                'parts' => [
                    ['inlineData' => ['mimeType' => $mimeType, 'data' => base64_encode($bytes)]],
                    ['text' => 'Read this purchase order and fill in the fields. Reply with JSON only.'],
                ],
            ]],
            'generationConfig' => [
                'temperature' => 0,
                'responseMimeType' => 'application/json',
                'responseJsonSchema' => ClaudePoDocumentReader::schema(),
            ],
        ];

        try {
            $res = Http::withHeaders(['x-goog-api-key' => trim((string) $this->apiKey)])
                ->timeout($this->timeoutSeconds)
                ->acceptJson()
                ->post(sprintf(self::ENDPOINT, rawurlencode($this->model)), $body);
        } catch (ConnectionException) {
            throw new PoScanException('Could not reach the reading service. Check the internet connection and try again.');
        }

        if ($res->failed()) {
            $status = $res->status();
            $reason = (string) $res->json('error.status', '');
            $msg = (string) $res->json('error.message', '');
            Log::warning('PO scan (Gemini) failed', ['status' => $status, 'reason' => $reason, 'message' => mb_substr($msg, 0, 300)]);
            if ($status === 429 || $reason === 'RESOURCE_EXHAUSTED') {
                throw new PoScanException('The free scanning limit was reached. Wait a minute (or until tomorrow if the daily limit is used up) and try again.');
            }
            if (in_array($status, [401, 403], true) || str_contains($msg, 'API key')) {
                throw new PoScanException('The Gemini API key in the app settings was not accepted. Ask the admin to check GEMINI_API_KEY.');
            }
            if ($status === 404) {
                throw new PoScanException('The reading model is not available. Ask the admin to check PO_SCAN_MODEL in the app settings.');
            }
            if ($status === 400) {
                throw new PoScanException('This file could not be read. Try a clearer photo, or a shorter PDF.');
            }
            throw new PoScanException('The reading service had a problem. Try again in a minute.');
        }

        if ($res->json('promptFeedback.blockReason')) {
            throw new PoScanException('This document could not be read automatically. Please type the details in.');
        }
        $finish = (string) $res->json('candidates.0.finishReason', '');
        if ($finish === 'MAX_TOKENS') {
            throw new PoScanException('The PO is too long to read in one go. Please type the details in, or scan fewer pages.');
        }
        if (in_array($finish, ['SAFETY', 'RECITATION', 'PROHIBITED_CONTENT', 'BLOCKLIST', 'SPII'], true)) {
            throw new PoScanException('This document could not be read automatically. Please type the details in.');
        }

        $text = collect((array) $res->json('candidates.0.content.parts', []))
            ->filter(fn ($p) => is_array($p) && isset($p['text']) && empty($p['thought']))
            ->pluck('text')->implode('');
        $text = trim(preg_replace('/^```(?:json)?|```$/m', '', $text));
        $data = json_decode($text, true);
        if (! is_array($data)) {
            throw new PoScanException('The document was read but no details came back. Try a clearer photo.');
        }

        return $data;
    }
}
