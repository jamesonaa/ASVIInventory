<?php

namespace App\Http\Requests\Returns;

use App\Models\Item;
use App\Models\Role;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class StoreSiteReturnRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole([Role::SLUG_ADMIN, Role::SLUG_STAFF]) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'project_id' => ['required', 'integer', 'exists:projects,id'],
            'returned_date' => ['required', 'date', 'before_or_equal:today'],
            'condition' => ['required', 'string', 'in:unused,defective'],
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
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'returned_date.before_or_equal' => 'Date returned must be today or a past date.',
        ];
    }
}
