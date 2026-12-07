<?php

namespace App\Http\Requests\PhysicalCount;

use Illuminate\Foundation\Http\FormRequest;

class RejectPhysicalCountRequest extends FormRequest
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
            'review_notes' => ['required', 'string', 'min:3', 'max:255'],
        ];
    }
}
