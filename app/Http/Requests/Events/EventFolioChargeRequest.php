<?php

declare(strict_types=1);

namespace App\Http\Requests\Events;

use App\Models\Property\Property;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class EventFolioChargeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var Property $property */
        $property = $this->route('property');

        return [
            'charge_item_id' => ['required', 'integer', Rule::exists('charge_items', 'id')->where('property_id', $property->id)->where('active', true)],
            'quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'amount' => ['required', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'description' => ['nullable', 'string', 'max:200'],
            'notes' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['nullable', 'string', 'max:200', 'regex:/^(?:manual:)?[A-Za-z0-9_.-]{1,200}$/'],
        ];
    }
}
