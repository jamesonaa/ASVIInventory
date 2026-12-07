<?php

namespace App\Http\Requests\Categories;

use App\Models\Role;
use Illuminate\Foundation\Http\FormRequest;

class StoreCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->hasRole([Role::SLUG_ADMIN, Role::SLUG_STAFF]) ?? false;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('code')) {
            $this->merge([
                'code' => strtoupper(trim((string) $this->input('code'))),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', 'unique:categories,name'],
            'code' => ['required', 'string', 'alpha', 'size:3', 'unique:categories,code'],
            'description' => ['nullable', 'string', 'max:255'],
        ];
    }
}
