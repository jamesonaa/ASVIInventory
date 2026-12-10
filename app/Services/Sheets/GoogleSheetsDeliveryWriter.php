<?php

namespace App\Services\Sheets;

use Closure;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Writes delivery rows into the "Deliveries" tab with the service account (read/write scope).
 *
 * Columns: A Date, B Item (pick from list), C Item Code (formula), D Unit (formula),
 * E Qty Received, F Supplier, G DR / Invoice No., H Received By, I Remarks.
 * C and D are left alone (null) so the sheet's ARRAYFORMULAs keep working.
 */
class GoogleSheetsDeliveryWriter implements DeliveryWriter
{
    private const SCOPE = 'https://www.googleapis.com/auth/spreadsheets';

    public const TAB = 'Deliveries';

    private ?Closure $tokenFetcher;

    public function __construct(
        private readonly string $spreadsheetId,
        private readonly string $credentialsPath,
        private readonly int $timeoutSeconds = 30,
        ?Closure $tokenFetcher = null,
    ) {
        $this->tokenFetcher = $tokenFetcher;
    }

    public function append(array $rows): string
    {
        if ($rows === []) {
            throw new RuntimeException('Nothing to write.');
        }
        if ($this->spreadsheetId === '') {
            throw new RuntimeException('GOOGLE_SHEETS_SPREADSHEET_ID is not set in .env.');
        }

        // One writer at a time, so two people saving together never share a sheet row.
        return Cache::lock('asvi-sheet-'.strtolower(static::TAB).'-write', 60)->block(20, function () use ($rows): string {
            $token = $this->accessToken();
            $base = 'https://sheets.googleapis.com/v4/spreadsheets/'.rawurlencode($this->spreadsheetId);
            $tab = "'".str_replace("'", "''", static::TAB)."'";

            // Find the first empty row after the last row that has a Date or an Item.
            $read = Http::withToken($token)->timeout($this->timeoutSeconds)->acceptJson()
                ->get($base.'/values/'.rawurlencode($tab.'!A2:B'));
            $this->failIfError($read);
            $first = count($read->json('values', [])) + 2;
            $last = $first + count($rows) - 1;
            $range = $tab.'!A'.$first.':I'.$last;

            $values = array_map(fn (array $r) => [
                $r['date'],
                $this->text($r['item_label']),
                null,
                null,
                $r['quantity'],
                $this->text($r['supplier'] ?? ''),
                $this->text($r['reference']),
                $this->text($r['received_by']),
                $this->text($r['remarks'] ?? ''),
            ], $rows);

            $write = Http::withToken($token)->timeout($this->timeoutSeconds)->acceptJson()
                ->post($base.'/values:batchUpdate', [
                    'valueInputOption' => 'USER_ENTERED',
                    'data' => [['range' => $range, 'majorDimension' => 'ROWS', 'values' => $values]],
                ]);
            $this->failIfError($write);

            return static::TAB.'!A'.$first.':I'.$last;
        });
    }

    /** Keep typed text as plain text: never let it start a formula. */
    private function text(string $value): string
    {
        $value = trim(str_replace(["\r", "\n"], ' ', $value));

        return preg_match('/^[=+\-@]/', $value) ? "'".$value : $value;
    }

    private function failIfError(Response $response): void
    {
        if ($response->failed()) {
            $message = $response->json('error.message') ?? $response->body();
            $hint = $response->status() === 403
                ? ' Share the Google Sheet as Editor with the service account email in the JSON key.'
                : '';

            throw new RuntimeException("Google Sheets API error {$response->status()}: {$message}.{$hint}");
        }
    }

    private function accessToken(): string
    {
        if ($this->tokenFetcher !== null) {
            return ($this->tokenFetcher)();
        }

        if (! is_file($this->credentialsPath)) {
            throw new RuntimeException("Google service account key not found at {$this->credentialsPath}.");
        }
        $key = json_decode((string) file_get_contents($this->credentialsPath), true);
        if (! is_array($key) || ($key['type'] ?? null) !== 'service_account' || empty($key['client_email']) || empty($key['private_key'])) {
            throw new RuntimeException('The Google key file is not a service account JSON key.');
        }

        return Cache::remember('google-sheets-write-token:'.$key['client_email'], 3000, function () use ($key): string {
            $tokenUri = $key['token_uri'] ?? 'https://oauth2.googleapis.com/token';
            $now = time();
            $encode = fn (array $part) => rtrim(strtr(base64_encode((string) json_encode($part)), '+/', '-_'), '=');
            $input = $encode(['alg' => 'RS256', 'typ' => 'JWT']).'.'.$encode([
                'iss' => $key['client_email'],
                'scope' => self::SCOPE,
                'aud' => $tokenUri,
                'iat' => $now,
                'exp' => $now + 3600,
            ]);
            $signature = '';
            if (! openssl_sign($input, $signature, $key['private_key'], OPENSSL_ALGO_SHA256)) {
                throw new RuntimeException('Could not sign the Google token request (is the PHP openssl extension enabled?).');
            }
            $jwt = $input.'.'.rtrim(strtr(base64_encode($signature), '+/', '-_'), '=');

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
}
