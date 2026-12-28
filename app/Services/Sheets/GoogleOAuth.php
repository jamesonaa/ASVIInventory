<?php

namespace App\Services\Sheets;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Google sign-in as a person, for organizations that block service-account keys.
 *
 * `php artisan asvi:google-login` stores an encrypted refresh token once; after that the sync and the
 * sheet writers get short-lived access tokens from here. Uses an OAuth client of type "Desktop app".
 */
class GoogleOAuth
{
    public const SCOPE = 'https://www.googleapis.com/auth/spreadsheets';

    public const GMAIL_SCOPE = 'https://www.googleapis.com/auth/gmail.send';

    private const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';

    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';

    public function __construct(
        private readonly string $clientPath,
        private readonly string $tokenPath,
        private readonly int $timeoutSeconds = 30,
        private readonly string $scope = self::SCOPE,
    ) {
    }

    public function isConnected(): bool
    {
        return is_file($this->tokenPath);
    }

    public function authorizationUrl(string $redirectUri, string $state, string $verifier): string
    {
        return self::AUTH_URL.'?'.http_build_query([
            'client_id' => $this->client()['client_id'],
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'scope' => $this->scope,
            'access_type' => 'offline',
            'prompt' => 'consent',
            'state' => $state,
            'code_challenge' => rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '='),
            'code_challenge_method' => 'S256',
        ]);
    }

    /** Trades the code Google sent back for a refresh token, and stores it encrypted with APP_KEY. */
    public function connect(string $code, string $redirectUri, string $verifier): void
    {
        $response = $this->requestToken([
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $redirectUri,
            'code_verifier' => $verifier,
        ]);

        $refresh = $response->json('refresh_token');
        if (! is_string($refresh) || $refresh === '') {
            throw new RuntimeException('Google did not return a refresh token. Run the sign-in again.');
        }
        if (! in_array($this->scope, explode(' ', (string) $response->json('scope')), true)) {
            throw new RuntimeException("Access to {$this->product()} was not allowed. Run the sign-in again and allow it.");
        }

        if (file_put_contents($this->tokenPath, Crypt::encryptString($refresh), LOCK_EX) === false) {
            throw new RuntimeException("Could not save the Google sign-in to {$this->tokenPath}.");
        }
        Cache::forget($this->cacheKey());
    }

    public function accessToken(): string
    {
        // Google access tokens last an hour; renew a little early.
        return Cache::remember($this->cacheKey(), 3000, function (): string {
            if (! $this->isConnected()) {
                throw new RuntimeException("{$this->product()} is not connected. Run: {$this->loginCommand()}");
            }

            try {
                $refresh = Crypt::decryptString((string) file_get_contents($this->tokenPath));
            } catch (DecryptException) {
                throw new RuntimeException("The saved Google sign-in cannot be read (did APP_KEY change?). Run: {$this->loginCommand()}");
            }

            return $this->requestToken(['grant_type' => 'refresh_token', 'refresh_token' => $refresh])->json('access_token');
        });
    }

    private function product(): string
    {
        return $this->scope === self::GMAIL_SCOPE ? 'Gmail' : 'Google Sheets';
    }

    private function loginCommand(): string
    {
        return 'php artisan asvi:google-login'.($this->scope === self::GMAIL_SCOPE ? ' --gmail' : '');
    }

    private function cacheKey(): string
    {
        return $this->scope === self::GMAIL_SCOPE ? 'google-gmail-access-token' : 'google-oauth-access-token';
    }

    private function requestToken(array $fields): Response
    {
        $client = $this->client();
        $response = Http::asForm()->timeout($this->timeoutSeconds)->post(self::TOKEN_URL, $fields + [
            'client_id' => $client['client_id'],
            'client_secret' => $client['client_secret'],
        ]);

        if ($response->failed() || ! is_string($response->json('access_token'))) {
            $reason = $response->json('error_description') ?? $response->json('error') ?? "HTTP {$response->status()}";
            $hint = $response->json('error') === 'invalid_grant' ? " Sign in again: {$this->loginCommand()}" : '';

            throw new RuntimeException("Google sign-in failed: {$reason}.{$hint}");
        }

        return $response;
    }

    /**
     * @return array{client_id:string, client_secret:string}
     */
    private function client(): array
    {
        if (! is_file($this->clientPath)) {
            throw new RuntimeException("Google OAuth client file not found at {$this->clientPath}.");
        }

        $client = json_decode((string) file_get_contents($this->clientPath), true)['installed'] ?? null;
        if (! is_array($client) || empty($client['client_id']) || empty($client['client_secret'])) {
            throw new RuntimeException('The Google OAuth client file is not for a "Desktop app" client.');
        }

        return $client;
    }
}
