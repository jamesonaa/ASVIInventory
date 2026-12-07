<?php

namespace App\Http\Requests\IssueRelease;

use App\Models\Item;
use App\Models\Role;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class StoreIssueRequest extends FormRequest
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
        $isFromRequest = $this->filled('material_request_id');
        $isAdmin = $this->user()?->isAdmin() ?? false;
        $releasedDateRules = $isAdmin
            ? ['required', 'date', 'before_or_equal:today']
            : ['required', 'date', 'after_or_equal:today', 'before_or_equal:today'];

        return [
            'material_request_id' => ['nullable', 'integer', 'exists:material_requests,id'],
            'project_id' => [$isFromRequest ? 'nullable' : 'required', 'integer', 'exists:projects,id'],
            'released_date' => $releasedDateRules,
            'released_to_user_id' => ['nullable', 'integer', 'exists:users,id'],
            'released_to_name' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.item_id' => ['required', 'integer', 'exists:items,id'],
            'lines.*.material_request_item_id' => ['nullable', 'integer', 'exists:material_request_items,id'],
            'lines.*.quantity' => [
                'required',
                'numeric',
                $isFromRequest ? 'min:0' : 'gt:0',
                'max:9999999.99',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if ((float) $value <= 0) {
                        return;
                    }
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
            'released_date.after_or_equal' => 'Only an Admin can backdate a release before today.',
            'released_date.before_or_equal' => 'Release date must be today or a past date (future dates are not allowed).',
        ];
    }
}
