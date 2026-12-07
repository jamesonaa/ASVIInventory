<?php

namespace App\Http\Requests\ReceiveStock;

use App\Models\Item;
use App\Models\Role;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class StoreOpeningBalanceRequest extends FormRequest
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
            'received_date' => ['required', 'date', 'before_or_equal:today'],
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
            'received_date.before_or_equal' => 'Opening balance date must be today or a past date.',
        ];
    }
}
