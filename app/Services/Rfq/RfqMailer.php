<?php

namespace App\Services\Rfq;

use RuntimeException;

interface RfqMailer
{
    /** Whether an account to send from is connected. */
    public function isReady(): bool;

    /**
     * Send one email with one PDF attached.
     *
     * @return string the provider's message id
     *
     * @throws RuntimeException when it was not sent
     */
    public function send(string $to, ?string $cc, string $subject, string $body, string $filename, string $pdf): string;
}
