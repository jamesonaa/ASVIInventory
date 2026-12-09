<?php

namespace App\Services\Ledger;

use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Reads the ledger tabs from the Google Sheets API v4 with a service account (read-only scope).
 */
class GoogleSheetsLedgerSource implements LedgerSource
{
    private const SCOPE = 'https://www.googleapis.com/auth/spreadsheets.readonly';

    /** @var Closure(): string|null */
    private ?Closure $tokenFetcher;

    /**
     * @param  list<string>  $tabs
     * @param  (Closure(): string)|null  $tokenFetcher  override for tests
     */
    public function __construct(
        private readonly string $spreadsheetId,
        private readonly string $credentialsPath,
        private readonly array $tabs,
        private readonly int $timeoutSeconds = 30,
        ?Closure $tokenFetcher = null,
    ) {
        $this->tokenFetcher = $tokenFetcher;
    }

    public function fetch(): array
    {
        if ($this->spreadsheetId === '') {
            throw new RuntimeException('GOOGLE_SHEETS_SPREADSHEET_ID is not set in .env.');
        }

        $query = implode('&', array_merge(
            array_map(fn ($tab) => 'ranges='.rawurlencode("'".str_replace("'", "''", $tab)."'!A:Z"), $this->tabs),
            ['valueRenderOption=FORMATTED_VALUE', 'majorDimension=ROWS'],
        ));
        $url = 'https://sheets.googleapis.com/v4/spreadsheets/'.rawurlencode($this->spreadsheetId).'/values:batchGet?'.$query;

        $response = Http::withToken($this->accessToken())
            ->timeout($this->timeoutSeconds)
            ->acceptJson()
            ->get($url);

        if ($response->failed()) {
            $message = $response->json('error.message') ?? $response->body();
            $hint = $response->status() === 403
                ? ' Share the Google Sheet (Viewer) with the service account email in the JSON key.'
                : '';

            throw new RuntimeException("Google Sheets API error {$response->status()}: {$message}.{$hint}");
        }

        $tabs = [];
        foreach ($response->json('valueRanges', []) as $i => $range) {
            $tab = $this->tabs[$i] ?? null;
            if ($tab === null) {
                continue;
            }
            $tabs[$tab] = array_map(
                fn ($row) => array_map(fn ($cell) => is_scalar($cell) ? (string) $cell : '', (array) $row),
                $range['values'] ?? [],
            );
        }

        return $tabs;
    }

    private function accessToken(): string
    {
        if ($this->tokenFetcher !== null) {
            return ($this->tokenFetcher)();
        }

        $key = $this->credentials();

        return Cache::remember('google-sheets-token:'.$key['client_email'], 3000, function () use ($key): string {
            $tokenUri = $key['token_uri'] ?? 'https://oauth2.googleapis.com/token';
            $now = time();
            $jwt = $this->jwt(['alg' => 'RS256', 'typ' => 'JWT'], [
                'iss' => $key['client_email'],
                'scope' => self::SCOPE,
                'aud' => $tokenUri,
                'iat' => $now,
                'exp' => $now + 3600,
            ], $key['private_key']);

            $response = Http::asForm()->timeout($this->timeoutSeconds)->post($tokenUri, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
            ]);

            if ($response->failed() || ! is_string($response->json('access_token'))) {
                $reason = $response->json('error_description') ?? $response->json('error') ?? $response->body();

                throw new RuntimeException("Google sign-in for the service account failed: {$reason}");
            }

            return $response->json('access_token');
        });
    }

    /**
     * @return array{client_email:string, private_key:string, token_uri?:string}
     */
    private function credentials(): array
    {
        if (! is_file($this->credentialsPath)) {
            throw new RuntimeException("Google service account key not found at {$this->credentialsPath}.");
        }

        $key = json_decode((string) file_get_contents($this->credentialsPath), true);
        if (! is_array($key) || ($key['type'] ?? null) !== 'service_account' || empty($key['client_email']) || empty($key['private_key'])) {
            throw new RuntimeException('The Google key file is not a service account JSON key.');
        }

        return $key;
    }

    private function jwt(array $header, array $claims, string $privateKey): string
    {
        $encode = fn (array $part) => rtrim(strtr(base64_encode((string) json_encode($part)), '+/', '-_'), '=');
        $input = $encode($header).'.'.$encode($claims);

        $signature = '';
        if (! openssl_sign($input, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('Could not sign the Google token request (is the PHP openssl extension enabled?).');
        }

        return $input.'.'.rtrim(strtr(base64_encode($signature), '+/', '-_'), '=');
    }
}
