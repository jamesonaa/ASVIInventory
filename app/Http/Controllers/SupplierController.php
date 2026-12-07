<?php

namespace App\Http\Controllers;

use App\Http\Requests\Suppliers\StoreSupplierRequest;
use App\Http\Requests\Suppliers\UpdateSupplierRequest;
use App\Models\Supplier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class SupplierController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('manage-catalog');

        $search = trim($request->string('q')->toString());

        $suppliers = Supplier::query()
            ->withCount('stockTransactions')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($sub) use ($search): void {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('contact_person', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            })
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        return view('suppliers.index', [
            'suppliers' => $suppliers,
            'search' => $search,
        ]);
    }

    public function store(StoreSupplierRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['is_active'] = $request->boolean('is_active', true);

        $supplier = Supplier::query()->create($data);

        return redirect()->route('suppliers.index')
            ->with('success', "Supplier [{$supplier->name}] created.");
    }

    public function update(UpdateSupplierRequest $request, Supplier $supplier): RedirectResponse
    {
        $data = $request->validated();
        $data['is_active'] = $request->boolean('is_active');

        $supplier->update($data);

        return redirect()->route('suppliers.index')
            ->with('success', "Supplier [{$supplier->name}] updated.");
    }

    public function destroy(Supplier $supplier): RedirectResponse
    {
        Gate::authorize('manage-catalog');

        if ($supplier->stockTransactions()->exists()) {
            return redirect()->route('suppliers.index')
                ->with('error', "Cannot delete supplier [{$supplier->name}] because it has stock transaction history. Edit the supplier and mark it inactive instead.");
        }

        $name = $supplier->name;
        $supplier->delete();

        return redirect()->route('suppliers.index')
            ->with('success', "Supplier [{$name}] deleted.");
    }
}
