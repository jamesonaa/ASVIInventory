<?php

namespace App\Http\Requests\ReceiveStock;

use App\Models\Item;
use App\Models\Role;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole([Role::SLUG_ADMIN, Role::SLUG_STAFF]) ?? false;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('dr_number')) {
            $this->merge([
                'dr_number' => trim((string) $this->input('dr_number')),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $supplierId = $this->input('supplier_id');

        return [
            'supplier_id' => ['required', 'integer', 'exists:suppliers,id'],
            'dr_number' => [
                'required',
                'string',
                'max:100',
                Rule::unique('supplier_receipts', 'dr_number')->where('supplier_id', $supplierId),
            ],
            'received_date' => ['required', 'date', 'before_or_equal:today'],
            'is_direct_purchase' => ['sometimes', 'boolean'],
            'project_id' => ['required_if:is_direct_purchase,1', 'nullable', 'integer', 'exists:projects,id'],
            'released_to_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'released_to_name' => ['nullable', 'string', 'max:120'],
            'remarks' => ['nullable', 'string', 'max:1000'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.item_id' => ['required', 'integer', 'exists:items,id'],
            'lines.*.quantity' => [
                'required',
                'numeric',
                'gt:0',
                'max:9999999.99',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (preg_match('/lines\.(\d+)\.quantity/', $attribute, $matches)) {
                        $itemId = $this->input("lines.{$matches[1]}.item_id");
                        $item = $itemId ? Item::query()->find($itemId) : null;
                        if ($item && ! Item::allowsDecimals($item->unit) && fmod((float) $value, 1.0) !== 0.0) {
                            $fail("Decimals are only allowed for units m and kg ({$item->sku} is {$item->unit}).");
                        }
                    }
                },
            ],
            'lines.*.unit_cost' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'dr_number.unique' => 'This DR / Invoice number has already been posted for the selected supplier.',
            'received_date.before_or_equal' => 'Date received must be today or a past date.',
            'project_id.required_if' => 'Select a project when "Bought for a specific project" is checked.',
        ];
    }
}
