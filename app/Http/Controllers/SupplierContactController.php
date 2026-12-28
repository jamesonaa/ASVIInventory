<?php

namespace App\Http\Controllers;

use App\Models\Supplier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Who to reach at each supplier. Kept in the app only: supplier names come from the Google Sheet,
 * and the sync never touches these contact details.
 */
class SupplierContactController extends Controller
{
    public function index(): View
    {
        return view('suppliers.contacts', ['suppliers' => Supplier::query()->where('is_active', true)->orderBy('name')->get()]);
    }

    public function update(Request $request, Supplier $supplier): RedirectResponse
    {
        $supplier->update($request->validateWithBag('supplier'.$supplier->id, [
            'contact_person' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:150'],
            'address' => ['nullable', 'string', 'max:255'],
        ]));

        return back()->with('success', "Contact details of {$supplier->name} saved.");
    }
}
