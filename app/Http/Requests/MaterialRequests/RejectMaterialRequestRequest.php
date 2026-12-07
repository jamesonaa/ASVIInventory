<?php

namespace App\Http\Requests\MaterialRequests;

use Illuminate\Foundation\Http\FormRequest;

class RejectMaterialRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isAdmin() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'rejection_reason' => ['required', 'string', 'min:3', 'max:255'],
        ];
    }
}
