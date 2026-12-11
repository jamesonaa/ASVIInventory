<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Delivery;
use App\Models\Item;
use App\Models\SheetSyncRun;
use App\Models\User;
use App\Services\Delivering\DeliveryService;
use App\Services\Ledger\LedgerSource;
use App\Services\Ledger\LedgerSyncService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use RuntimeException;

/**
 * Warehouse Deliver flow: pick clients -> enter items per client -> dispatch schedule.
 */
class DeliverController extends Controller
{
    /** Step 1: "Item List for delivery" - the client list. */
    public function clients(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));

        $clients = Client::query()
            ->withCount(['deliveries as open_deliveries_count' => fn ($q) => $q->outgoing()])
            ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w->where('name', 'like', '%'.$search.'%')->orWhere('address', 'like', '%'.$search.'%')))
            ->orderBy('name')
            ->get();

        return view('warehouse.deliver-clients', [
            'clients' => $clients,
            'search' => $search,
            'selected' => array_map('intval', (array) $request->query('clients', old('clients', []))),
        ]);
    }

    public function storeClient(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('client', [
            'name' => ['required', 'string', 'max:150', Rule::unique('clients', 'name')],
            'contact_person' => ['nullable', 'string', 'max:120'],
            'contact_mobile' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string', 'max:255'],
        ], [
            'name.unique' => 'This client is already on the list.',
        ]);

        /** @var User $user */
        $user = $request->user();
        $client = Client::query()->create(array_map(fn ($v) => is_string($v) ? trim($v) : $v, $data) + ['created_by' => $user->id]);

        // Keep what was already ticked, and tick the new client.
        $selected = array_values(array_unique(array_merge(array_map('intval', (array) $request->input('keep', [])), [$client->id])));

        return redirect()->route('warehouse.deliver.index', ['clients' => $selected])
            ->with('success', "Added client {$client->name}.");
    }

    /** Step 2: "Client details" and the items in stock, with a quantity for each client. */
    public function items(Request $request): View|RedirectResponse
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) $request->query('clients', [])))));
        $clients = Client::query()->whereIn('id', $ids)->orderBy('name')->get();
        if ($clients->isEmpty()) {
            return redirect()->route('warehouse.deliver.index')->with('error', 'Tick at least one client, then tap Next.');
        }

        $items = Item::query()
            ->where('is_active', true)
            ->whereRaw('(current_stock - reserved_stock) > 0')
            ->orderBy('sku')
            ->get(['id', 'sku', 'name', 'unit', 'current_stock', 'reserved_stock', 'min_stock_level']);

        return view('warehouse.deliver-items', [
            'clients' => $clients,
            'items' => $items,
            'batchKey' => (string) Str::uuid(),
        ]);
    }

    /** OK: make one delivery per client and set the items aside. */
    public function store(Request $request, DeliveryService $service): RedirectResponse
    {
        $data = $request->validate([
            'batch_key' => ['required', 'string', 'max:64'],
            'clients' => ['required', 'array', 'min:1'],
            'clients.*' => ['integer'],
            'qty' => ['array'],
            'qty.*' => ['array'],
            'qty.*.*' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
        ]);

        // Only quantities for the clients picked on this screen count.
        $picked = array_map('intval', $data['clients']);
        $quantities = array_intersect_key($data['qty'] ?? [], array_flip($picked));

        /** @var User $user */
        $user = $request->user();
        $deliveries = $service->plan($user, $quantities, $data['batch_key']);

        $n = $deliveries->count();

        return redirect()->route('warehouse.schedules.index', ['batch' => $data['batch_key']])
            ->with('success', "Saved {$n} deliver".($n === 1 ? 'y' : 'ies').'. The items are set aside. Now add the dispatch schedule.');
    }

    /** Step 3: "Dispatch schedule" - deliveries waiting for a date on top, the schedule list below. */
    public function schedules(Request $request): View
    {
        $batch = (string) $request->query('batch', '');

        $pending = Delivery::query()
            ->where('status', Delivery::STATUS_PENDING)
            ->with(['client', 'items.item'])
            ->orderByRaw('CASE WHEN batch_key = ? THEN 0 ELSE 1 END', [$batch])
            ->orderBy('id')
            ->get();

        $scheduled = Delivery::query()
            ->where('status', Delivery::STATUS_SCHEDULED)
            ->with(['client', 'items.item'])
            ->orderBy('dispatch_date')
            ->orderByRaw('COALESCE(dispatch_time, ?)', ['99:99'])
            ->orderBy('id')
            ->get();

        $dispatched = Delivery::query()
            ->where('status', Delivery::STATUS_DISPATCHED)
            ->with(['client', 'dispatcher'])
            ->withCount('items')
            ->latest('dispatched_at')
            ->limit(5)
            ->get();

        return view('warehouse.schedules', [
            'pending' => $pending,
            'scheduled' => $scheduled->groupBy(fn (Delivery $d) => $d->dispatch_date->toDateString()),
            'scheduledCount' => $scheduled->count(),
            'dispatched' => $dispatched,
            'batch' => $batch,
        ]);
    }

    public function schedule(Request $request, Delivery $delivery, DeliveryService $service): RedirectResponse
    {
        $data = $request->validateWithBag('schedule'.$delivery->id, [
            'dispatch_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'dispatch_time' => ['nullable', 'date_format:H:i'],
            'vehicle' => ['nullable', 'string', 'max:60'],
            'driver' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'dispatch_date.after_or_equal' => 'The dispatch date cannot be in the past.',
        ]);

        $service->schedule($delivery, $data + ['dispatch_time' => null, 'vehicle' => null, 'driver' => null, 'notes' => null]);

        return redirect()->route('warehouse.schedules.index', ['batch' => $request->input('batch')])
            ->with('success', "{$delivery->delivery_no} for {$delivery->client->name} is on the schedule for {$delivery->whenLabel()}.");
    }

    public function dispatch(Request $request, Delivery $delivery, DeliveryService $service, LedgerSyncService $sync, LedgerSource $source): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $wasDispatched = $delivery->status === Delivery::STATUS_DISPATCHED;

        try {
            $delivery = $service->dispatch($delivery, $user);
        } catch (RuntimeException $e) {
            return back()->with('error', 'Nothing was changed: the Google Sheet could not be updated. '.$e->getMessage());
        }

        if ($wasDispatched) {
            return back()->with('success', "{$delivery->delivery_no} was already dispatched.");
        }

        $message = "Dispatched {$delivery->delivery_no} to {$delivery->client->name}. Written to the Google Sheet (Issued) and taken out of stock.";
        $run = $sync->run($source, SheetSyncRun::TRIGGER_MANUAL);
        if ($run->status === SheetSyncRun::STATUS_FAILED) {
            $message .= ' The sheet check will run again within a couple of minutes.';
        }

        return redirect()->route('warehouse.schedules.index')->with('success', $message)->with('stock_changed', true);
    }

    public function cancel(Request $request, Delivery $delivery, DeliveryService $service): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $service->cancel($delivery, $user);

        return redirect()->route('warehouse.schedules.index')
            ->with('success', "Cancelled {$delivery->delivery_no}. Its items are available again.");
    }
}
