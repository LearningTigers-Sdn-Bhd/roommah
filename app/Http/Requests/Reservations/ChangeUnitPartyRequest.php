<?php

declare(strict_types=1);

namespace App\Http\Requests\Reservations;

use Illuminate\Foundation\Http\FormRequest;

final class ChangeUnitPartyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'adults' => ['required', 'integer', 'min:1', 'max:99'],
            'child_ages' => ['nullable', 'array', 'max:20'],
            'child_ages.*' => ['required', 'integer', 'between:0,17'],
            'expected_after' => ['nullable', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
        ];
    }
}
