<?php

namespace App\Http\Controllers;

use App\Models\JobOrder;
use App\Models\Rfq;
use App\Models\RfqEmail;
use App\Models\RfqLine;
use App\Models\Supplier;
use App\Services\JobOrders\JobOrderService;
use App\Services\Pricelist\Pricelist;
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

/** What an item costs is only sent to accounts with supplier_prices; the others work without it. */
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

    /** Cheapest supplier per item from the pricelist, to check and change before the RFQs are made. */
    public function auto(Request $request, JobOrder $jobOrder, Pricelist $pricelist): View|RedirectResponse
    {
        if (! $jobOrder->isActive()) {
            return redirect()->route('job-orders.show', $jobOrder)->with('error', "{$jobOrder->job_order_no} is {$jobOrder->statusLabel()}.");
        }
        $problem = $pricelist->refresh($request->boolean('refresh'));
        $asked = $jobOrder->rfqs()->open()->where('status', '!=', Rfq::STATUS_DRAFT)->with(['supplier', 'lines'])->get()
            ->flatMap(fn (Rfq $r) => $r->lines->map(fn (RfqLine $l) => ['key' => $l->line_key, 'supplier' => $r->supplier->name]))
            ->groupBy('key')->map(fn ($rows) => $rows->pluck('supplier')->unique()->implode(', '));

        return view('rfqs.auto', [
            'jo' => $jobOrder,
            'seesPrices' => $request->user()->seesSupplierPrices(),
            'rows' => $jobOrder->materials()->filter(fn (object $m) => $m->to_order > 0)->values()->map(function (object $m) use ($pricelist, $asked): object {
                $offers = $pricelist->offersFor($m);

                return (object) ['material' => $m, 'offers' => $offers, 'pick' => $offers->firstWhere('fits', true), 'maybe' => $pricelist->maybeCheaper($offers), 'asked' => $asked->get($m->key)];
            }),
            'suppliers' => Supplier::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'readAt' => $pricelist->readAt(),
            'problem' => $problem,
        ]);
    }

    /** Make one draft RFQ per chosen supplier. */
    public function autoStore(Request $request, JobOrder $jobOrder, Pricelist $pricelist, RfqDrafter $drafter, JobOrderService $jobOrders): RedirectResponse
    {
        $data = $request->validate([
            'lines' => ['required', 'array'],
            'lines.*.key' => ['required', 'string', 'max:60'],
            'lines.*.include' => ['nullable', 'boolean'],
            'lines.*.from' => ['nullable', 'string', 'max:40'],
            'lines.*.price' => ['nullable', 'numeric', 'gt:0', 'max:999999999'],
        ], ['lines.*.price.*' => 'Enter a price above zero, or leave it empty.']);

        if ($pricelist->readAt() === null) {
            $pricelist->refresh();
        }
        $seesPrices = $request->user()->seesSupplierPrices();
        $suppliers = Supplier::query()->where('is_active', true)->get()->keyBy('id');
        $choices = [];
        $errors = [];
        foreach ($data['lines'] as $i => $line) {
            if (empty($line['include'])) {
                continue;
            }
            // "list:<key>" is a pricelist row, "supplier:<id>" a supplier chosen by hand.
            [$kind, $id] = array_pad(explode(':', $line['from'] ?? '', 2), 2, '');
            $offer = $kind === 'list' ? $pricelist->find($id) : null;
            $supplier = $suppliers->get($offer['supplier_id'] ?? ($kind === 'supplier' ? (int) $id : 0));
            if ($supplier === null) {
                $errors["lines.{$i}.from"] = $kind === 'list' ? 'This price is no longer in the pricelist. Choose again.' : 'Choose a supplier, or untick this item.';

                continue;
            }
            // Without price access the listed price is recorded, whatever was posted.
            $price = $seesPrices ? (isset($line['price']) ? round((float) $line['price'], 2) : null) : ($offer['price'] ?? null);
            $details = ['list_price' => $price, 'list_price_note' => $price === null ? null : ($offer !== null && $price === $offer['price']
                ? mb_substr(implode(', ', array_filter(['Pricelist', $offer['list_date'], $offer['vat']])), 0, 120) : RfqLine::TYPED_IN)];
            // The BOQ only says "DC MCB 20A": tell the supplier which of their products is meant.
            if ($offer !== null && ! str_starts_with($line['key'], 'item-')) {
                $details['spec'] = $offer['product'];
            }
            $choices[$line['key']] = ['supplier' => $supplier, 'details' => $details];
        }
        if ($errors !== [] || $choices === []) {
            throw ValidationException::withMessages($errors ?: ['lines' => 'Tick at least one item.']);
        }

        $rfqs = DB::transaction(function () use ($jobOrder, $choices, $drafter, $jobOrders) {
            $jobOrder = $jobOrders->lock($jobOrder);
            if (! $jobOrder->isActive()) {
                throw ValidationException::withMessages(['lines' => "{$jobOrder->job_order_no} is {$jobOrder->statusLabel()}."]);
            }
            $stillNeeded = $jobOrder->materials()->filter(fn (object $m) => $m->to_order > 0)->keys()->flip()->all();
            $choices = array_intersect_key($choices, $stillNeeded);
            if ($choices === []) {
                throw ValidationException::withMessages(['lines' => 'These items no longer have to be ordered.']);
            }

            return $drafter->assign($jobOrder, $choices);
        }, attempts: 3);

        $covered = RfqLine::query()->whereHas('rfq', fn ($q) => $q->open()->where('job_order_id', $jobOrder->id))->pluck('line_key');
        $left = $jobOrder->materials()->filter(fn (object $m) => $m->to_order > 0)->except($covered)->pluck('description');

        return redirect()->to(route('job-orders.show', $jobOrder).'#rfqs')
            ->with($left->isEmpty() ? [] : ['info' => 'Still without an RFQ: '.$left->implode(', ').'.'])
            ->with('success', ($rfqs->count() === 1 ? 'This RFQ is' : 'These RFQs are').' ready to check: '.$rfqs->map(fn (Rfq $r) => "{$r->rfq_no} for {$r->supplier->name}")->implode(', ').'.');
    }

    public function show(Request $request, Rfq $rfq, RfqSender $sender, RfqMailer $mailer): View
    {
        $rfq->load(['supplier', 'jobOrder', 'lines.item', 'emails.sender']);

        return view('rfqs.show', [
            'rfq' => $rfq,
            'seesPrices' => $request->user()->seesSupplierPrices(),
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
            'lines.*.list_price' => ['nullable', 'numeric', 'gt:0', 'max:999999999'],
        ]);
        if (! $rfq->isDraft()) {
            return back()->with('error', 'This RFQ was already sent, so it can no longer be changed.');
        }

        $seesPrices = $request->user()->seesSupplierPrices();
        DB::transaction(function () use ($rfq, $data, $seesPrices): void {
            $rfq->update(['reply_by' => $data['reply_by'] ?? null, 'notes' => $data['notes'] ?? null]);
            foreach ($rfq->lines as $line) {
                $row = $data['lines'][$line->id] ?? [];
                if (! empty($row['remove'])) {
                    $line->delete();

                    continue;
                }
                $line->fill(['spec' => $row['spec'] ?? null] + ($seesPrices ? ['list_price' => $row['list_price'] ?? null] : []));
                if ($line->isDirty('list_price')) {
                    $line->list_price_note = $line->list_price === null ? null : RfqLine::TYPED_IN;
                }
                $line->save();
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
