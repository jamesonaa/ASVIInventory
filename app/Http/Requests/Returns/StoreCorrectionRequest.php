<?php

namespace App\Http\Requests\Returns;

use App\Models\Item;
use App\Models\Role;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class StoreCorrectionRequest extends FormRequest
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
        $item = $this->filled('item_id') ? Item::query()->find($this->input('item_id')) : null;

        return [
            'item_id' => ['required', 'integer', 'exists:items,id'],
            'direction' => ['required', 'string', 'in:add,remove'],
            'quantity' => [
                'required',
                'numeric',
                'gt:0',
                'max:9999999.99',
                function (string $attribute, mixed $value, Closure $fail) use ($item): void {
                    if ($item && ! Item::allowsDecimals($item->unit) && fmod((float) $value, 1.0) !== 0.0) {
                        $fail("Decimals are only allowed for units m and kg ({$item->sku} is {$item->unit}).");
                    }
                    if ($item && $this->input('direction') === 'remove' && (float) $value > (float) $item->current_stock) {
                        $fail('Removal quantity cannot exceed current on-hand stock ('.Item::formatQuantity($item->current_stock, $item->unit)." {$item->unit}).");
                    }
                },
            ],
            'reason' => ['required', 'string', 'max:100'],
            'notes' => ['required', 'string', 'min:3', 'max:1000'],
        ];
    }
}
