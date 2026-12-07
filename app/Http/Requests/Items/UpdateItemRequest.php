<?php

namespace App\Http\Requests\Items;

use App\Models\Item;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        $item = $this->route('item');

        return $item !== null && ($this->user()?->can('update', $item) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $unit = $this->input('unit');
        $categoryId = $this->input('category_id');

        $decimalRule = function (string $attribute, mixed $value, Closure $fail) use ($unit): void {
            if ($value === null || $value === '') {
                return;
            }
            if (! Item::allowsDecimals($unit) && fmod((float) $value, 1.0) !== 0.0) {
                $fail('Decimals are only allowed when the unit is m or kg.');
            }
        };

        return [
            'name' => ['required', 'string', 'max:150'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'subcategory_id' => [
                'nullable',
                'integer',
                Rule::exists('subcategories', 'id')->where('category_id', $categoryId),
            ],
            'brand' => ['nullable', 'string', 'max:100'],
            'model' => ['nullable', 'string', 'max:100'],
            'spec' => ['nullable', 'string', 'max:255'],
            'old_name' => ['nullable', 'string', 'max:150'],
            'default_supplier_id' => ['nullable', 'integer', 'exists:suppliers,id'],
            'description' => ['nullable', 'string', 'max:2000'],
            'unit' => ['required', 'string', Rule::in(Item::UNITS)],
            'min_stock_level' => ['required', 'numeric', 'min:0', 'max:9999999.99', $decimalRule],
            'reorder_qty' => ['nullable', 'numeric', 'min:0', 'max:9999999.99', $decimalRule],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
