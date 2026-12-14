<?php

declare(strict_types=1);

namespace App\Http\Requests\Reservations;

use Illuminate\Foundation\Http\FormRequest;

final class AddUnitRequest extends FormRequest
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
            'room_type_id' => ['required', 'integer', 'min:1'],
            'rate_plan_id' => ['required', 'integer', 'min:1'],
            'arrival_date' => ['required', 'date_format:Y-m-d'],
            'departure_date' => ['required', 'date_format:Y-m-d', 'after:arrival_date'],
            'adults' => ['required', 'integer', 'min:1', 'max:99'],
            'child_ages' => ['nullable', 'array', 'max:20'],
            'child_ages.*' => ['required', 'integer', 'between:0,17'],
            'discount_id' => ['nullable', 'integer', 'min:1'],
            'override_total' => ['nullable', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'override_reason' => ['nullable', 'string', 'max:500'],
            'restriction_override_reason' => ['nullable', 'string', 'max:500'],
            'credit_override_reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
