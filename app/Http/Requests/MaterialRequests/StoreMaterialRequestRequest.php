<?php

namespace App\Http\Requests\MaterialRequests;

use App\Models\Item;
use App\Models\MaterialRequest;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class StoreMaterialRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', MaterialRequest::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $isAdmin = $this->user()?->isAdmin() ?? false;
        $neededDateRules = $isAdmin
            ? ['required', 'date']
            : ['required', 'date', 'after_or_equal:today'];

        return [
            'project_id' => ['required', 'integer', 'exists:projects,id'],
            'needed_date' => $neededDateRules,
            'crew_lead_id' => ['nullable', 'integer', 'exists:users,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.item_id' => ['required', 'integer', 'distinct', 'exists:items,id'],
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
            'needed_date.after_or_equal' => 'Needed-by date must be today or a future date.',
            'lines.*.item_id.distinct' => 'Each item can only appear once in a material request.',
        ];
    }
}
