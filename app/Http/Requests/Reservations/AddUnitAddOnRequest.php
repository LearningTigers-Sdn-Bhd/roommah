<?php

declare(strict_types=1);

namespace App\Http\Requests\Reservations;

use Illuminate\Foundation\Http\FormRequest;

final class AddUnitAddOnRequest extends FormRequest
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
            'charge_item_id' => ['required', 'integer', 'min:1'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:999'],
            'unit_amount' => ['nullable', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'service_date' => ['nullable', 'date_format:Y-m-d'],
        ];
    }
}
