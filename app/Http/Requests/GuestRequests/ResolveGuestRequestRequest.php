<?php

declare(strict_types=1);

namespace App\Http\Requests\GuestRequests;

use App\Support\Input;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class ResolveGuestRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('resolution_note')) {
            $this->merge(['resolution_note' => Input::optionalText($this->input('resolution_note'))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'resolution_note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
