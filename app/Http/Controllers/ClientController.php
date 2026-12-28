<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\JobOrder;
use App\Models\Role;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ClientController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));

        return view('clients.index', [
            'search' => $search,
            'clients' => Client::query()->with('owner')->withCount('jobOrders')
                ->when($search !== '', fn ($q) => $q->where(fn ($w) => $w
                    ->where('name', 'like', "%{$search}%")->orWhere('address', 'like', "%{$search}%")->orWhere('site_address', 'like', "%{$search}%")))
                ->orderBy('name')->paginate(25)->withQueryString(),
        ]);
    }

    public function show(Request $request, Client $client): View
    {
        return view('clients.show', [
            'client' => $client->load(['owner', 'deliveries' => fn ($q) => $q->latest('id')->limit(20)]),
            'jobOrders' => JobOrder::query()->visibleTo($request->user())->where('client_id', $client->id)->latest('id')->get(),
            'canEdit' => $request->user()->hasRole([Role::SLUG_ADMIN, Role::SLUG_SECRETARY]),
        ]);
    }

    public function update(Request $request, Client $client): RedirectResponse
    {
        $client->update($request->validate([
            'name' => ['required', 'string', 'max:150', Rule::unique('clients', 'name')->ignore($client)],
            'contact_person' => ['nullable', 'string', 'max:120'],
            'contact_mobile' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
            'site_address' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:255'],
        ], ['name.unique' => 'Another client already has this name.']));

        return redirect()->route('clients.show', $client)->with('success', 'Client details saved.');
    }
}
