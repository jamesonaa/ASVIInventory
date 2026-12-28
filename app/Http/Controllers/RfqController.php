<?php

namespace App\Http\Controllers;

use App\Models\JobOrder;
use App\Models\Rfq;
use App\Models\RfqEmail;
use App\Models\Supplier;
use App\Services\JobOrders\JobOrderService;
use App\Services\Rfq\RfqDrafter;
use App\Services\Rfq\RfqMailer;
use App\Services\Rfq\RfqSender;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Secretary and Admin only: these pages show supplier prices. */
class RfqController extends Controller
{
    public function index(Request $request): View
    {
        $status = (string) $request->query('status', '');

        return view('rfqs.index', [
            'status' => $status,
            'rfqs' => Rfq::query()->with(['supplier', 'jobOrder'])->withCount('lines')
                ->when($status !== '', fn ($q) => $q->where('status', $status))
                ->latest('id')->paginate(25)->withQueryString(),
        ]);
    }

    /** Ask one supplier for the ticked items of a job order. */
    public function store(Request $request, JobOrder $jobOrder, RfqDrafter $drafter, JobOrderService $jobOrders): RedirectResponse
    {
        $data = $request->validate([
            'supplier_id' => ['required', 'integer', Rule::exists('suppliers', 'id')->where('is_active', true)],
            'keys' => ['required', 'array'],
            'keys.*' => ['string', 'max:60'],
        ], ['keys.required' => 'Tick at least one item.', 'supplier_id.required' => 'Choose the supplier.']);

        $rfq = DB::transaction(function () use ($jobOrder, $data, $drafter, $jobOrders): Rfq {
            $jobOrder = $jobOrders->lock($jobOrder);
            if (! $jobOrder->isActive()) {
                throw ValidationException::withMessages(['keys' => "{$jobOrder->job_order_no} is {$jobOrder->statusLabel()}."]);
            }

            return $drafter->addTo($jobOrder, Supplier::query()->findOrFail($data['supplier_id']), $data['keys']);
        }, attempts: 3);

        return redirect()->route('rfqs.show', $rfq)->with('success', "{$rfq->rfq_no} for {$rfq->supplier->name} is ready to check.");
    }

    public function show(Request $request, Rfq $rfq, RfqSender $sender, RfqMailer $mailer): View
    {
        $rfq->load(['supplier', 'jobOrder', 'lines.item', 'emails.sender']);

        return view('rfqs.show', [
            'rfq' => $rfq,
            'draft' => $sender->draftEmail($rfq, $request->user()),
            'mailReady' => $mailer->isReady(),
            'testRecipient' => config('company.rfq_test_recipient'),
            'sendKey' => (string) Str::uuid(),
        ]);
    }

    /** Reply-by date, note to the supplier and item details, while it is not sent yet. */
    public function update(Request $request, Rfq $rfq): RedirectResponse
    {
        $data = $request->validate([
            'reply_by' => ['nullable', 'date', 'after_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'lines' => ['array'],
            'lines.*.spec' => ['nullable', 'string', 'max:500'],
            'lines.*.remove' => ['nullable', 'boolean'],
        ]);
        if (! $rfq->isDraft()) {
            return back()->with('error', 'This RFQ was already sent, so it can no longer be changed.');
        }

        DB::transaction(function () use ($rfq, $data): void {
            $rfq->update(['reply_by' => $data['reply_by'] ?? null, 'notes' => $data['notes'] ?? null]);
            foreach ($rfq->lines as $line) {
                $row = $data['lines'][$line->id] ?? [];
                ! empty($row['remove']) ? $line->delete() : $line->update(['spec' => $row['spec'] ?? null]);
            }
        });
        if (! $rfq->lines()->exists()) {
            $jobOrder = $rfq->jobOrder;
            $rfq->delete();

            return redirect()->route('job-orders.show', $jobOrder)->with('success', "{$rfq->rfq_no} had no items left and was removed.");
        }

        return redirect()->route('rfqs.show', $rfq)->with('success', 'Saved.');
    }

    public function pdf(Rfq $rfq, RfqSender $sender): Response
    {
        $pdf = $sender->pdf($rfq);

        return response($pdf, 200, [
            'Content-Length' => (string) strlen($pdf),
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$sender->filename($rfq).'"',
        ]);
    }

    public function send(Request $request, Rfq $rfq, RfqSender $sender): RedirectResponse
    {
        $data = $request->validate([
            'send_key' => ['required', 'string', 'max:64'],
            'to' => ['required', 'email:rfc', 'max:150'],
            'cc' => ['nullable', 'email:rfc', 'max:150'],
            'subject' => ['required', 'string', 'max:200', 'not_regex:/[\r\n]/'],
            'body' => ['required', 'string', 'max:10000'],
        ], ['to.required' => "Enter the supplier's email address."]);

        $email = $sender->send($rfq, $request->user(), [
            'to' => trim($data['to']), 'cc' => $data['cc'] ?? null, 'subject' => $data['subject'], 'body' => $data['body'],
        ], $data['send_key']);

        // Remember the address for next time.
        if ($email->status === RfqEmail::STATUS_SENT && blank($rfq->supplier->email)) {
            $rfq->supplier->update(['email' => trim($data['to'])]);
        }

        return redirect()->route('rfqs.show', $rfq)->with(...match ($email->status) {
            RfqEmail::STATUS_SENT => ['success', "{$rfq->rfq_no} was emailed to {$email->to_address}."],
            RfqEmail::STATUS_FAILED => ['error', 'Not sent. '.$email->error],
            default => ['info', 'This email is already being sent.'],
        });
    }

    public function markSent(Rfq $rfq, RfqSender $sender): RedirectResponse
    {
        $sender->markSent($rfq);

        return redirect()->route('rfqs.show', $rfq)->with('success', "{$rfq->rfq_no} is marked as sent.");
    }

    /** What the supplier answered. */
    public function reply(Request $request, Rfq $rfq): RedirectResponse
    {
        $data = $request->validate([
            'quote_no' => ['nullable', 'string', 'max:60'],
            'quote_date' => ['nullable', 'date', 'before_or_equal:today'],
            'vat_mode' => ['required', Rule::in(array_keys(Rfq::VAT_MODES))],
            'reply_notes' => ['nullable', 'string', 'max:1000'],
            'prices' => ['array'],
            'prices.*.unit_price' => ['nullable', 'numeric', 'gt:0', 'max:999999999'],
            'prices.*.warranty' => ['nullable', 'string', 'max:120'],
        ], ['vat_mode.required' => "Choose whether the supplier's prices include VAT."]);

        if (! in_array($rfq->status, [Rfq::STATUS_SENT, Rfq::STATUS_REPLIED], true)) {
            return back()->with('error', 'Send this RFQ first, or mark it as sent.');
        }
        if (collect($data['prices'] ?? [])->whereNotNull('unit_price')->isEmpty()) {
            throw ValidationException::withMessages(['prices' => 'Enter the price of at least one item.']);
        }

        DB::transaction(function () use ($rfq, $data): void {
            foreach ($rfq->lines as $line) {
                $row = $data['prices'][$line->id] ?? [];
                $line->update(['unit_price' => $row['unit_price'] ?? null, 'warranty' => $row['warranty'] ?? null]);
            }
            $rfq->update([
                'status' => Rfq::STATUS_REPLIED, 'replied_at' => $rfq->replied_at ?? now(), 'vat_mode' => $data['vat_mode'],
                'quote_no' => $data['quote_no'] ?? null, 'quote_date' => $data['quote_date'] ?? null, 'reply_notes' => $data['reply_notes'] ?? null,
            ]);
        });

        return redirect()->route('rfqs.show', $rfq)->with('success', 'The quotation is saved.');
    }

    public function cancel(Rfq $rfq): RedirectResponse
    {
        $rfq->update(['status' => Rfq::STATUS_CANCELLED]);

        return redirect()->route('job-orders.show', $rfq->job_order_id)->with('success', "{$rfq->rfq_no} is cancelled.");
    }

    /** Suppliers side by side, per item. */
    public function compare(JobOrder $jobOrder): View
    {
        $rfqs = $jobOrder->rfqs()->where('status', Rfq::STATUS_REPLIED)->with(['supplier', 'lines.rfq'])->orderBy('id')->get();

        return view('rfqs.compare', ['jo' => $jobOrder, 'rfqs' => $rfqs, 'materials' => $jobOrder->materials()]);
    }
}
