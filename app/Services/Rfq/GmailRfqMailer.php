<?php

namespace App\Services\Rfq;

use App\Services\Sheets\GoogleOAuth;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/** Sends from the company's Gmail account, so every RFQ is also in its Sent folder. */
class GmailRfqMailer implements RfqMailer
{
    private const SEND_URL = 'https://gmail.googleapis.com/gmail/v1/users/me/messages/send';

    public function __construct(private readonly GoogleOAuth $gmail, private readonly string $from, private readonly string $fromName) {}

    public function isReady(): bool
    {
        return $this->gmail->isConnected();
    }

    public function send(string $to, ?string $cc, string $subject, string $body, string $filename, string $pdf): string
    {
        $email = (new Email)
            ->from(new Address($this->from, $this->fromName))
            ->to($to)
            ->subject($subject)
            ->text($body)
            ->attach($pdf, $filename, 'application/pdf');
        if ($cc !== null) {
            $email->cc($cc);
        }

        $token = $this->gmail->accessToken();
        try {
            $response = Http::withToken($token)->timeout(60)->connectTimeout(15)->post(self::SEND_URL, [
                'raw' => rtrim(strtr(base64_encode($email->toString()), '+/', '-_'), '='),
            ]);
        } catch (ConnectionException) {
            throw new RuntimeException('Gmail did not answer. Check the Sent folder of '.$this->from.' before sending again.');
        }

        if ($response->failed() || ! is_string($response->json('id'))) {
            throw new RuntimeException('Gmail refused the email: '.($response->json('error.message') ?? "HTTP {$response->status()}"));
        }

        return $response->json('id');
    }
}
