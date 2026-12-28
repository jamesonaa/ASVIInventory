<?php

namespace App\Console\Commands;

use App\Services\Sheets\GoogleOAuth;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Process;

class GoogleLoginCommand extends Command
{
    protected $signature = 'asvi:google-login {--gmail : Connect the Gmail account that sends RFQs, instead of Google Sheets} {--timeout=300 : Seconds to wait for the approval in the browser}';

    protected $description = 'Connect the app to Google Sheets (or Gmail, with --gmail) by signing in once (no service-account key needed)';

    public function handle(GoogleOAuth $google): int
    {
        if ($this->option('gmail')) {
            $google = app('google.gmail');
        }

        // Google sends the browser back to this one-time listener, reachable only from this computer.
        $server = @stream_socket_server('tcp://127.0.0.1:0', $errno, $error);
        if ($server === false) {
            $this->error("Could not listen for Google's answer: {$error}");

            return self::FAILURE;
        }

        try {
            $redirectUri = 'http://'.stream_socket_get_name($server, false);
            $state = Str::random(40);
            $verifier = Str::random(64);
            $url = $google->authorizationUrl($redirectUri, $state, $verifier);

            $this->line('Approve access in the browser. If it did not open, go to:');
            $this->line($url);
            if (PHP_OS_FAMILY === 'Windows') {
                (new Process(['rundll32', 'url.dll,FileProtocolHandler', $url]))->run();
            }

            $google->connect($this->waitForCode($server, $state, (int) $this->option('timeout')), $redirectUri, $verifier);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } finally {
            fclose($server);
        }

        $this->info($this->option('gmail') ? 'Gmail is connected. RFQs can now be sent from the app.' : 'Google is connected. Next: php artisan asvi:sync-sheet');

        return self::SUCCESS;
    }

    /**
     * @param  resource  $server
     */
    private function waitForCode($server, string $state, int $timeout): string
    {
        $deadline = time() + $timeout;

        while (($left = $deadline - time()) > 0) {
            $connection = @stream_socket_accept($server, $left);
            if ($connection === false) {
                break;
            }

            // Browsers also open idle connections and ask for a favicon; skip anything that is not the answer.
            stream_set_timeout($connection, 2);
            $request = (string) fgets($connection, 8192);
            $query = [];
            if (preg_match('#^GET /\?(\S+) HTTP#', $request, $m)) {
                parse_str($m[1], $query);
            }
            $valid = is_string($query['state'] ?? null) && hash_equals($state, $query['state']);
            $text = $valid ? 'You can close this tab and return to ASVI Inventory.' : 'Not found.';
            fwrite($connection, 'HTTP/1.1 '.($valid ? '200 OK' : '404 Not Found')."\r\nContent-Type: text/plain\r\nConnection: close\r\nContent-Length: ".strlen($text)."\r\n\r\n".$text);
            fclose($connection);

            if (! $valid) {
                continue;
            }
            if (! is_string($query['code'] ?? null)) {
                throw new RuntimeException('Google access was not approved.');
            }

            return $query['code'];
        }

        throw new RuntimeException('No approval was received in time. Run the command again.');
    }
}
