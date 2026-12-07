<?php

namespace App\Http\Requests\PhysicalCount;

use App\Models\Item;
use App\Models\Role;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class StorePhysicalCountSessionRequest extends FormRequest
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
            'count_date' => ['required', 'date', 'before_or_equal:today'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'counts' => ['required', 'array'],
            'counts.*' => [
                'nullable',
                'numeric',
                'min:0',
                'max:9999999.99',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if ($value === null || $value === '') {
                        return;
                    }
                    if (preg_match('/counts\.(\d+)/', $attribute, $matches)) {
                        $item = Item::query()->find((int) $matches[1]);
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
            'count_date.before_or_equal' => 'Count date must be today or a past date.',
        ];
    }
}
