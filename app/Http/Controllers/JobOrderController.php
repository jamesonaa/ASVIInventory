<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Item;
use App\Models\JobOrder;
use App\Models\JobOrderLine;
use App\Models\Project;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Bom\BomComparison;
use App\Services\Bom\BomMatcher;
use App\Services\Delivering\DeliveryService;
use App\Services\JobOrders\JobOrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class JobOrderController extends Controller
{
    private const UNITS = ['pc', 'set', 'unit', 'pair', 'pack', 'box', 'roll', 'm', 'kg', 'lot'];

    public function __construct(private readonly JobOrderService $service) {}

    public function index(Request $request): View
    {
        $status = (string) $request->query('status', '');
        $search = trim((string) $request->query('q', ''));

        $jobOrders = JobOrder::query()
            ->visibleTo($request->user())
            ->with('owner')
            ->withSum('lines as needed_sum', 'quantity_needed')
            ->withSum('lines as reserved_sum', 'quantity_reserved')
            ->withSum('lines as delivered_sum', 'quantity_delivered')
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                ->where('client_name', 'like', "%{$search}%")->orWhere('job_order_no', 'like', "%{$search}%")->orWhere('project_no', 'like', "%{$search}%")))
            // Waiting for the secretary first, newest first after that.
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [JobOrder::STATUS_HANDED_OVER])
            ->latest('id')
            ->paginate(25)
            ->withQueryString();

        return view('job-orders.index', ['jobOrders' => $jobOrders, 'status' => $status, 'search' => $search]);
    }

    public function create(): View
    {
        return $this->form(new JobOrder([
            'job_order_no' => JobOrder::nextJobOrderNo(),
            'project_no' => JobOrder::nextProjectNo(),
        ]), 'create');
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->saveForm($request, null);
    }

    public function edit(Request $request, JobOrder $jobOrder): View|RedirectResponse
    {
        $this->owned($request, $jobOrder);

        return $jobOrder->isEditable()
            ? $this->form($jobOrder, 'edit')
            : redirect()->route('job-orders.show', $jobOrder)->with('error', 'This job order was already handed over. Use Revise BOQ to change it.');
    }

    public function update(Request $request, JobOrder $jobOrder): RedirectResponse
    {
        $this->owned($request, $jobOrder);

        return $this->saveForm($request, $jobOrder);
    }

    public function show(Request $request, JobOrder $jobOrder, BomMatcher $matcher): View
    {
        $this->visible($request, $jobOrder);
        /** @var User $user */
        $user = $request->user();
        $jobOrder->load(['owner', 'booker', 'client', 'project', 'lines.item', 'revisions.user', 'deliveries.items']);

        $isSecretary = $user->canUse('job_orders.book');
        $isOwner = $this->isOwner($request, $jobOrder);
        $canBuy = $user->canUse('rfqs');
        $canLink = ($isSecretary || $isOwner) && $jobOrder->status !== JobOrder::STATUS_CANCELLED;

        return view('job-orders.show', [
            'jo' => $jobOrder,
            'materials' => $jobOrder->materials(),
            'isSecretary' => $isSecretary,
            'isOwner' => $isOwner,
            'isWarehouse' => $user->canUse('warehouse'),
            'canBuy' => $canBuy,
            'canSeeConforme' => $isSecretary || $isOwner,
            'canLink' => $canLink,
            // Best guesses for lines typed by hand, so matching one is a single click.
            'guesses' => $canLink
                ? $jobOrder->lines->whereNull('item_id')->mapWithKeys(fn (JobOrderLine $l) => [$l->id => $matcher->candidates($l->description, $l->section, null, 1)->firstWhere('score', '>=', BomMatcher::MIN_SCORE)['item'] ?? null])
                : collect(),
            'items' => $canLink && $jobOrder->lines->contains(fn (JobOrderLine $l) => $l->item_id === null) ? $this->itemOptions() : collect(),
            'sameClients' => $isSecretary && $jobOrder->status === JobOrder::STATUS_HANDED_OVER ? $this->clientsLike($jobOrder->client_name) : collect(),
            'projects' => $isSecretary && $jobOrder->status === JobOrder::STATUS_HANDED_OVER ? Project::query()->orderBy('name')->get(['id', 'name', 'code']) : collect(),
            'rfqs' => $canBuy ? $jobOrder->rfqs()->with(['supplier', 'lines'])->orderBy('id')->get() : collect(),
            'suppliers' => $canBuy && $jobOrder->isActive() ? Supplier::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']) : collect(),
            'purchaseOrders' => $user->canUse('purchase_orders') && ! $user->usesWarehouseMenu() ? $jobOrder->purchaseOrders()->with('supplier')->latest('id')->get() : collect(),
        ]);
    }

    public function handOver(Request $request, JobOrder $jobOrder): RedirectResponse
    {
        $this->owned($request, $jobOrder);
        $jobOrder = $this->service->handOver($jobOrder);

        return redirect()->route('job-orders.show', $jobOrder)
            ->with('success', "{$jobOrder->job_order_no} was handed to the secretary. Items in stock are set aside; the rest is marked to buy.");
    }

    public function book(Request $request, JobOrder $jobOrder): RedirectResponse
    {
        $this->visible($request, $jobOrder);
        $data = $request->validate([
            'client_choice' => ['required', 'string', 'regex:/^(new|\d+)$/'],
            'name' => ['required_if:client_choice,new', 'nullable', 'string', 'max:150'],
            'contact_person' => ['nullable', 'string', 'max:120'],
            'contact_mobile' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
            'site_address' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:255'],
            'project_id' => ['nullable', 'integer', Rule::exists('projects', 'id')],
        ], ['client_choice.required' => 'Choose whether this is the same client or a new one.']);

        $clientId = $data['client_choice'] === 'new' ? null : (int) $data['client_choice'];
        if ($clientId !== null && ! Client::query()->whereKey($clientId)->exists()) {
            throw ValidationException::withMessages(['client_choice' => 'That client no longer exists. Reload the page.']);
        }

        $jobOrder = $this->service->book(
            $jobOrder,
            $request->user(),
            array_map($this->clean(...), collect($data)->only(['name', 'contact_person', 'contact_mobile', 'email', 'address', 'site_address', 'notes'])->all()),
            $clientId,
            isset($data['project_id']) ? (int) $data['project_id'] : null,
        );

        return redirect()->route('job-orders.show', $jobOrder)
            ->with('success', "{$jobOrder->job_order_no} is booked for {$jobOrder->client->name}. You can now send the RFQs below.");
    }

    public function sendBack(Request $request, JobOrder $jobOrder): RedirectResponse
    {
        $this->visible($request, $jobOrder);
        $reason = $this->reason($request, 'return');
        $this->service->sendBack($jobOrder, $request->user(), $reason);

        return redirect()->route('job-orders.show', $jobOrder)
            ->with('success', "{$jobOrder->job_order_no} was returned to {$jobOrder->owner->name}. Its items are available again.");
    }

    public function cancel(Request $request, JobOrder $jobOrder): RedirectResponse
    {
        $this->ownedOrBooked($request, $jobOrder);
        $reason = $this->reason($request, 'cancel');
        $this->service->cancel($jobOrder, $request->user(), $reason);

        return redirect()->route('job-orders.show', $jobOrder)
            ->with('success', "{$jobOrder->job_order_no} is cancelled. Its items are available again.");
    }

    public function reviseForm(Request $request, JobOrder $jobOrder): View|RedirectResponse
    {
        $this->owned($request, $jobOrder);

        return $jobOrder->isActive()
            ? $this->form($jobOrder, 'revise')
            : redirect()->route('job-orders.show', $jobOrder)->with('error', 'There is no locked BOQ to revise.');
    }

    public function revise(Request $request, JobOrder $jobOrder): RedirectResponse
    {
        $this->owned($request, $jobOrder);
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']] + $this->lineRules(), ['reason.required' => 'Write why the BOQ changed.']);
        $jobOrder = $this->service->revise($jobOrder, $request->user(), trim($data['reason']), $this->lines($data['lines']));

        return redirect()->route('job-orders.show', $jobOrder)
            ->with('success', "Revision {$jobOrder->revision} saved. The set-aside items and the unsent RFQs were updated.");
    }

    public function linkLine(Request $request, JobOrder $jobOrder, JobOrderLine $line, BomComparison $units): RedirectResponse
    {
        $this->ownedOrBooked($request, $jobOrder);
        abort_unless($line->job_order_id === $jobOrder->id, 404);
        $data = $request->validate(['item' => ['required', 'string', 'max:300'], 'quantity' => ['nullable', 'numeric', 'gt:0', 'max:9999999']]);

        $item = Item::query()->where('is_active', true)->where('sku', trim(explode('|', $data['item'])[0]))->first();
        if ($item === null) {
            throw ValidationException::withMessages(['item' => 'Pick an item from the list.']);
        }
        // 100 meters is not 100 rolls: ask for the amount in the item's own unit.
        $quantity = isset($data['quantity']) ? (float) $data['quantity'] : null;
        if ($units->unitsDiffer($line->unit, $item->unit) && $quantity === null) {
            throw ValidationException::withMessages(['quantity' => "{$line->description}: the BOQ says {$line->quantityLabel()} {$line->unit}, but {$item->name} is counted per {$item->unit}. Enter how many {$item->unit} that is."]);
        }
        $this->service->linkItem($jobOrder, $line, $item, $units->unitsDiffer($line->unit, $item->unit) ? $quantity : null);

        return redirect()->route('job-orders.show', $jobOrder)->with('success', "Matched to {$item->sku} {$item->name}.");
    }

    public function checkStock(Request $request, JobOrder $jobOrder): RedirectResponse
    {
        $this->visible($request, $jobOrder);
        $added = $this->service->checkStockAgain($jobOrder);

        return redirect()->route('job-orders.show', $jobOrder)
            ->with('success', $added > 0 ? 'More stock was found and set aside.' : 'Checked. No other stock is available right now.');
    }

    /** The client's signed CONFORME; it shows the selling price, so not everyone may open it. */
    public function conforme(Request $request, JobOrder $jobOrder): StreamedResponse
    {
        $this->ownedOrBooked($request, $jobOrder);
        abort_unless($jobOrder->conforme_path !== null && Storage::disk('local')->exists($jobOrder->conforme_path), 404);

        return Storage::disk('local')->response($jobOrder->conforme_path, $jobOrder->conforme_name, ['X-Content-Type-Options' => 'nosniff']);
    }

    public function deliverForm(Request $request, JobOrder $jobOrder): View
    {
        $this->visible($request, $jobOrder);
        $jobOrder->load('client');

        return view('job-orders.deliver', [
            'jo' => $jobOrder,
            'materials' => $jobOrder->materials()->filter(fn (object $m) => $m->reserved > 0),
            'batchKey' => (string) Str::uuid(),
        ]);
    }

    public function deliver(Request $request, JobOrder $jobOrder, DeliveryService $deliveries): RedirectResponse
    {
        $this->visible($request, $jobOrder);
        $data = $request->validate([
            'batch_key' => ['required', 'string', 'max:64'],
            'qty' => ['array'],
            'qty.*' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
        ]);
        $delivery = $deliveries->planForJobOrder($request->user(), $jobOrder, $data['qty'] ?? [], $data['batch_key']);

        return redirect()->route('warehouse.schedules.index', ['batch' => $data['batch_key']])
            ->with('success', "{$delivery->delivery_no} for {$jobOrder->job_order_no} is ready. Now add the dispatch schedule.");
    }

    private function visible(Request $request, JobOrder $jobOrder): void
    {
        abort_unless(JobOrder::query()->visibleTo($request->user())->whereKey($jobOrder->id)->exists(), 404);
    }

    private function isOwner(Request $request, JobOrder $jobOrder): bool
    {
        $user = $request->user();

        return $user->isAdmin() || ($jobOrder->owner_id === $user->id && $user->canUse('job_orders.create'));
    }

    /** Some accounts see every job order; only its owner may change it. */
    private function owned(Request $request, JobOrder $jobOrder): void
    {
        $this->visible($request, $jobOrder);
        abort_unless($this->isOwner($request, $jobOrder), 403);
    }

    private function ownedOrBooked(Request $request, JobOrder $jobOrder): void
    {
        $this->visible($request, $jobOrder);
        abort_unless($this->isOwner($request, $jobOrder) || $request->user()->canUse('job_orders.book'), 403);
    }

    private function form(JobOrder $jobOrder, string $mode): View
    {
        return view('job-orders.form', [
            'jo' => $jobOrder,
            'mode' => $mode,
            'items' => $this->itemOptions(),
            'units' => self::UNITS,
            'sections' => ['Main Components', 'Mounting System', 'Protection Devices', 'Wires & Conduits', 'Consumables'],
            'lines' => $jobOrder->exists
                ? $jobOrder->lines()->with('item')->get()->map(fn (JobOrderLine $l) => [
                    'section' => $l->section,
                    'item' => $l->item ? "{$l->item->sku} | {$l->item->name}" : $l->description,
                    'qty' => $l->quantityLabel(),
                    'unit' => $l->unit,
                ])->all()
                : [],
        ]);
    }

    private function saveForm(Request $request, ?JobOrder $jobOrder): RedirectResponse
    {
        $request->merge(array_map(fn ($v) => strtoupper(trim((string) $v)), $request->only(['job_order_no', 'project_no'])));
        // Numbers left as the form offered them: if someone else saved first, this job order gets the next free one.
        $auto = $jobOrder !== null ? [] : array_values(array_filter(['job_order_no', 'project_no'],
            fn (string $field) => $request->input($field) !== '' && $request->input($field) === $request->input("offered.{$field}")));
        $free = fn (string $field, ...$rules) => in_array($field, $auto, true) ? [] : $rules;
        $data = $request->validate([
            'job_order_no' => ['required', 'string', 'max:60', 'regex:/^[A-Z0-9\-\/ #.]+$/', ...$free('job_order_no', Rule::unique('job_orders')->ignore($jobOrder))],
            'project_no' => ['required', 'string', 'max:30', 'regex:/^[A-Z0-9\-\/ #.]+$/', ...$free('project_no', Rule::unique('job_orders')->ignore($jobOrder), Rule::unique('projects', 'code'))],
            'client_name' => ['required', 'string', 'max:150'],
            'contact_person' => ['nullable', 'string', 'max:120'],
            'contact_mobile' => ['nullable', 'string', 'max:40'],
            'client_email' => ['nullable', 'email', 'max:150'],
            'client_address' => ['nullable', 'string', 'max:255'],
            'site_address' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:255'],
            'target_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'conforme' => ['nullable', 'file', 'max:15360', 'mimetypes:application/pdf,image/jpeg,image/png,image/webp'],
        ] + $this->lineRules(), [
            'job_order_no.unique' => 'This Job Order No. is already used.',
            'project_no.unique' => 'This project number is already used.',
            'conforme.mimetypes' => 'The CONFORME must be a PDF or a photo (JPG, PNG, WEBP).',
            'conforme.max' => 'The CONFORME file is too big (15 MB max).',
        ]);

        $lines = $this->lines($data['lines']);
        $details = array_map($this->clean(...), collect($data)->except(['lines', 'conforme'])->all());
        if ($request->hasFile('conforme')) {
            $file = $request->file('conforme');
            $details['conforme_path'] = $file->store('job-orders', 'local');
            $details['conforme_name'] = Str::limit($file->getClientOriginalName(), 250, '');
        }

        $jobOrder = $this->service->save($jobOrder, $request->user(), $details, $lines, $auto);
        if ($auto !== [] && $jobOrder->only($auto) != array_intersect_key($details, array_flip($auto))) {
            $request->session()->flash('info', "Someone else just used the number on your form, so this is now {$jobOrder->job_order_no}, project {$jobOrder->project_no}.");
        }

        if ($request->input('then') === 'handover') {
            try {
                return $this->handOver($request, $jobOrder);
            } catch (ValidationException $e) {
                return redirect()->route('job-orders.show', $jobOrder)->withErrors($e->errors())->with('info', 'The job order is saved as a draft.');
            }
        }

        return redirect()->route('job-orders.show', $jobOrder)->with('success', "{$jobOrder->job_order_no} is saved. The secretary sees it once you hand it over.");
    }

    private function lineRules(): array
    {
        return [
            'lines' => ['required', 'array', 'max:300'],
            'lines.*.section' => ['nullable', 'string', 'max:80'],
            'lines.*.item' => ['nullable', 'string', 'max:255'],
            'lines.*.qty' => ['nullable', 'numeric', 'gt:0', 'max:9999999'],
            'lines.*.unit' => ['nullable', 'string', 'max:20'],
        ];
    }

    /** @return list<array{section: ?string, item_id: ?int, description: string, unit: string, quantity: float}> */
    private function lines(array $rows): array
    {
        $bySku = Item::query()->where('is_active', true)->get(['id', 'sku', 'name', 'unit'])->keyBy(fn (Item $i) => strtoupper($i->sku));
        $lines = [];
        $errors = [];
        $n = 0;
        foreach ($rows as $i => $row) {
            $text = trim((string) ($row['item'] ?? ''));
            if ($text === '' && blank($row['qty'] ?? null)) {
                continue;
            }
            $n++;
            $item = $bySku->get(strtoupper(trim(explode('|', $text)[0])));
            $unit = $item->unit ?? trim((string) ($row['unit'] ?? ''));
            if ($text === '') {
                $errors["lines.{$i}.item"] = "Line {$n}: enter the item.";
            } elseif (blank($row['qty'] ?? null) || round((float) $row['qty'], 4) <= 0) {
                $errors["lines.{$i}.qty"] = "Line {$n}: enter the quantity.";
            } elseif ($unit === '') {
                $errors["lines.{$i}.unit"] = "Line {$n}: enter the unit.";
            } else {
                $lines[] = [
                    'section' => $this->clean($row['section'] ?? null),
                    'item_id' => $item?->id,
                    'description' => $item->name ?? $text,
                    'unit' => $unit,
                    'quantity' => round((float) $row['qty'], 4),
                ];
            }
        }
        if ($errors === [] && $lines === []) {
            $errors['lines'] = 'Add at least one BOQ item.';
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $lines;
    }

    private function itemOptions()
    {
        return Item::query()->where('is_active', true)->orderBy('sku')->get(['id', 'sku', 'name', 'unit']);
    }

    private function clientsLike(string $name)
    {
        $plain = fn (string $n) => preg_replace('/[^a-z0-9]+/', '', mb_strtolower($n));
        $needle = $plain($name);

        return Client::query()->orderBy('name')->get()->filter(function (Client $c) use ($plain, $needle): bool {
            $other = $plain($c->name);

            return $other !== '' && $needle !== '' && (str_contains($other, $needle) || str_contains($needle, $other));
        })->values();
    }

    private function reason(Request $request, string $bag): string
    {
        return trim($request->validateWithBag($bag, ['reason' => ['required', 'string', 'max:500']], ['reason.required' => 'Write the reason.'])['reason']);
    }

    private function clean(mixed $value): mixed
    {
        $value = is_string($value) ? trim($value) : $value;

        return $value === '' ? null : $value;
    }
}
