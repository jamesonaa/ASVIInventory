<?php

namespace App\Http\Controllers;

use App\Http\Requests\Categories\StoreCategoryRequest;
use App\Http\Requests\Categories\StoreSubcategoryRequest;
use App\Http\Requests\Categories\UpdateCategoryRequest;
use App\Models\Category;
use App\Models\Subcategory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class CategoryController extends Controller
{
    public function index(Request $request): View
    {
        Gate::authorize('manage-catalog');

        $search = trim($request->string('q')->toString());

        $categories = Category::query()
            ->with(['subcategories' => fn ($query) => $query->withCount('items')->orderBy('name')])
            ->withCount('items')
            ->when($search !== '', function ($query) use ($search): void {
                $query->where(function ($sub) use ($search): void {
                    $sub->where('name', 'like', "%{$search}%")
                        ->orWhere('code', 'like', "%{$search}%")
                        ->orWhere('description', 'like', "%{$search}%");
                });
            })
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        return view('categories.index', [
            'categories' => $categories,
            'allCategories' => Category::query()->orderBy('name')->get(),
            'subcategories' => Subcategory::query()->with('category')->withCount('items')->orderBy('category_id')->orderBy('name')->get(),
            'search' => $search,
        ]);
    }

    public function store(StoreCategoryRequest $request): RedirectResponse
    {
        $category = Category::query()->create($request->validated());

        return redirect()->route('categories.index')
            ->with('success', "Category [{$category->name}] created.");
    }

    public function update(UpdateCategoryRequest $request, Category $category): RedirectResponse
    {
        $category->update($request->validated());

        return redirect()->route('categories.index')
            ->with('success', "Category [{$category->name}] updated.");
    }

    public function destroy(Category $category): RedirectResponse
    {
        Gate::authorize('manage-catalog');

        if ($category->items()->exists()) {
            return redirect()->route('categories.index')
                ->with('error', "Cannot delete category [{$category->name}] because it still has assigned items.");
        }

        $name = $category->name;
        $category->delete();

        return redirect()->route('categories.index')
            ->with('success', "Category [{$name}] deleted.");
    }

    public function storeSubcategory(StoreSubcategoryRequest $request): RedirectResponse
    {
        $subcategory = Subcategory::query()->create($request->validated());

        return redirect()->route('categories.index')
            ->with('success', "Subcategory [{$subcategory->name}] added.");
    }

    public function destroySubcategory(Subcategory $subcategory): RedirectResponse
    {
        Gate::authorize('manage-catalog');

        if ($subcategory->items()->exists()) {
            return redirect()->route('categories.index')
                ->with('error', "Cannot delete subcategory [{$subcategory->name}] because it still has assigned items.");
        }

        $name = $subcategory->name;
        $subcategory->delete();

        return redirect()->route('categories.index')
            ->with('success', "Subcategory [{$name}] deleted.");
    }
}
