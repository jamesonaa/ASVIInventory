<?php

namespace App\Services\Rfq;

use App\Models\JobOrder;
use App\Models\Rfq;
use App\Models\RfqEmail;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** Makes the RFQ PDF and its formal email, and sends it: one press of Send is one email. */
class RfqSender
{
    public function __construct(private readonly RfqMailer $mailer) {}

    public function pdf(Rfq $rfq): string
    {
        $rfq->loadMissing(['supplier', 'lines']);

        // Only the letters used are embedded: a 1 MB attachment becomes a small one, and it downloads reliably.
        return Pdf::setOption(['isFontSubsettingEnabled' => true])->loadView('rfqs.pdf', ['rfq' => $rfq])->setPaper('a4', 'landscape')->output();
    }

    public function filename(Rfq $rfq): string
    {
        return $rfq->rfq_no.'.pdf';
    }

    /** @return array{subject: string, body: string} */
    public function draftEmail(Rfq $rfq, User $user): array
    {
        $company = config('company');
        $contact = $rfq->supplier->contact_person ?: 'Sir/Madam';
        $replyBy = $rfq->reply_by ? ' on or before '.$rfq->reply_by->format('F j, Y') : '';

        return [
            'subject' => "Request for Quotation {$rfq->rfq_no} - {$company['name']}",
            'body' => implode("\n\n", [
                "Dear {$contact},",
                'Good day!',
                "{$company['name']} respectfully requests your quotation for the items listed in the attached Request for Quotation No. {$rfq->rfq_no}.",
                "Kindly fill in the unit price, VAT-exclusive price, VAT-inclusive price and warranty for each item, together with your stock availability, delivery lead time and payment terms, and send it back to us{$replyBy}.",
                'This is a request for quotation only and is not a purchase order. Should you have any questions, please reply to this email or contact us at '.$company['phones'].'.',
                'Thank you, and we look forward to your favorable response.',
                "Respectfully yours,\n\n{$user->name}\n{$company['name']}\n{$company['address']}\n{$company['phones']}",
            ]),
        ];
    }

    /** @param  array{to: string, cc: ?string, subject: string, body: string}  $message */
    public function send(Rfq $rfq, User $user, array $message, string $sendKey): RfqEmail
    {
        if (! $this->mailer->isReady()) {
            throw ValidationException::withMessages(['email' => 'Gmail is not connected yet, so nothing was sent.']);
        }

        // Record the send before it happens; a second press finds this record and does not send again.
        $email = DB::transaction(function () use ($rfq, $user, $message, $sendKey): RfqEmail {
            $rfq = $this->sendable($rfq);
            $existing = RfqEmail::query()->where('send_key', $sendKey)->first();
            if ($existing !== null) {
                return $existing;
            }
            $testing = config('company.rfq_test_recipient');

            return $rfq->emails()->create([
                'send_key' => $sendKey,
                'to_address' => $testing ?: $message['to'],
                'cc_address' => $testing ? null : $message['cc'],
                'subject' => $message['subject'],
                'body' => $message['body'],
                'status' => RfqEmail::STATUS_SENDING,
                'sent_by' => $user->id,
            ]);
        });
        if (! $email->wasRecentlyCreated) {
            return $email;
        }

        try {
            $id = $this->mailer->send($email->to_address, $email->cc_address, $email->subject, $email->body, $this->filename($rfq), $this->pdf($rfq));
        } catch (\Throwable $e) {
            report($e);
            $email->update([
                'status' => RfqEmail::STATUS_FAILED,
                'error' => mb_substr($e instanceof RuntimeException ? $e->getMessage() : 'The email could not be prepared.', 0, 500),
            ]);

            return $email;
        }

        $email->update(['status' => RfqEmail::STATUS_SENT, 'message_id' => $id, 'sent_at' => now()]);
        $this->markSent($rfq);

        return $email;
    }

    /** Also used when the PDF was handed over another way (printed, Viber). */
    public function markSent(Rfq $rfq): void
    {
        DB::transaction(function () use ($rfq): void {
            $rfq = $this->sendable($rfq);
            $rfq->sent_at ??= now();
            if ($rfq->isDraft()) {
                $rfq->status = Rfq::STATUS_SENT;
            }
            $rfq->save();
        });
    }

    private function sendable(Rfq $rfq): Rfq
    {
        // Same order as everywhere else: the job order first.
        $jobOrder = JobOrder::query()->whereKey($rfq->job_order_id)->lockForUpdate()->firstOrFail();
        $rfq = Rfq::query()->whereKey($rfq->id)->lockForUpdate()->first();
        $problem = match (true) {
            $rfq === null, $rfq->status === Rfq::STATUS_CANCELLED => 'This RFQ is no longer needed.',
            $jobOrder->status !== JobOrder::STATUS_BOOKED => "Accept and book {$jobOrder->job_order_no} before sending its RFQs.",
            ! $rfq->lines()->exists() => 'This RFQ has no items.',
            default => null,
        };
        if ($problem !== null) {
            throw ValidationException::withMessages(['email' => $problem]);
        }

        return $rfq;
    }
}
