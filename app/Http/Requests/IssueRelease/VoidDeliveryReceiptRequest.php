<?php

namespace App\Http\Requests\IssueRelease;

use Illuminate\Foundation\Http\FormRequest;

class VoidDeliveryReceiptRequest extends FormRequest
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
            'void_reason' => ['required', 'string', 'min:3', 'max:255'],
        ];
    }
}
