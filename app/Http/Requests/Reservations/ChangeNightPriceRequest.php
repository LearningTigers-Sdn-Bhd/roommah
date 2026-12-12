<?php

declare(strict_types=1);

namespace App\Http\Requests\Reservations;

use Illuminate\Foundation\Http\FormRequest;

final class ChangeNightPriceRequest extends FormRequest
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
            'night_ids' => ['required', 'array', 'min:1', 'max:366'],
            'night_ids.*' => ['required', 'integer', 'min:1'],
            'price' => ['required', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'reason' => ['required', 'string', 'max:500'],
            'expected_difference' => ['nullable', 'string', 'regex:/^-?\d{1,10}(\.\d{1,2})?$/'],
        ];
    }
}
