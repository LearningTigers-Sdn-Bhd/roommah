<?php

declare(strict_types=1);

namespace App\Http\Requests\Transportation;

use Illuminate\Foundation\Http\FormRequest;

final class TransportTripRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'ticked' => ['sometimes', 'boolean'],
            'note' => ['sometimes', 'nullable', 'string', 'max:200'],
        ];
    }
}
