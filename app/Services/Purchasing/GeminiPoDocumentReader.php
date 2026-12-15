<?php

namespace App\Services\Purchasing;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Sleep;

/**
 * Reads a PO photo or PDF with Google Gemini (free tier from aistudio.google.com) and returns the
 * same fields as the Claude reader: same instructions, same JSON schema.
 */
class GeminiPoDocumentReader implements PoDocumentReader
{
    private const ENDPOINT = 'https://generativelanguage.googleapis.com/v1beta/models/%s:generateContent';

    /** Used once when the chosen model stays busy. */
    public const FALLBACK_MODEL = 'gemini-flash-latest';

    /** Seconds to wait before each try on one model. */
    private const RETRY_WAITS = [0, 2, 5];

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

        // The free tier sometimes answers "busy" (503) or "too many per minute" (429) for a few seconds:
        // wait and ask again, then try the general Flash model once before giving up.
        $models = array_values(array_unique([$this->model, self::FALLBACK_MODEL]));
        $res = null;
        foreach ($models as $model) {
            foreach (self::RETRY_WAITS as $attempt => $wait) {
                if ($wait > 0) {
                    Sleep::for($wait)->seconds();
                }
                try {
                    $res = Http::withHeaders(['x-goog-api-key' => trim((string) $this->apiKey)])
                        ->timeout($this->timeoutSeconds)
                        ->acceptJson()
                        ->post(sprintf(self::ENDPOINT, rawurlencode($model)), $body);
                } catch (ConnectionException) {
                    throw new PoScanException('Could not reach the reading service. Check the internet connection and try again.');
                }
                if (! $this->isBusy($res)) {
                    break 2;
                }
                Log::info('PO scan (Gemini) busy, retrying', ['model' => $model, 'status' => $res->status(), 'attempt' => $attempt + 1]);
            }
        }

        if ($res->failed()) {
            $status = $res->status();
            $reason = (string) $res->json('error.status', '');
            $msg = (string) $res->json('error.message', '');
            Log::warning('PO scan (Gemini) failed', ['status' => $status, 'reason' => $reason, 'message' => mb_substr($msg, 0, 300)]);
            if (in_array($status, [500, 502, 503, 504], true) || $reason === 'UNAVAILABLE') {
                throw new PoScanException('The reading service is busy right now. Wait a minute and try again; what you typed is kept.');
            }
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

    /** Temporary overload or a per-minute limit: worth asking again. A daily quota is not. */
    private function isBusy(Response $res): bool
    {
        $status = $res->status();
        if (in_array($status, [500, 502, 503, 504], true)) {
            return true;
        }
        if ($status !== 429) {
            return false;
        }
        $msg = mb_strtolower((string) $res->json('error.message', ''));

        return ! str_contains($msg, 'per day') && ! str_contains($msg, 'perday');
    }
}
