<?php

declare(strict_types=1);

namespace App\Http\Requests\Folio;

use App\Models\Property\Property;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreFolioChargeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Property $property */
        $property = $this->route('property');
        /** @var Model $reservation */
        $reservation = $this->route('reservation');
        $reservationId = $reservation->getKey();

        return [
            'charge_item_id' => ['required', 'integer', Rule::exists('charge_items', 'id')->where('property_id', $property->id)->where('active', true)],
            'reservation_unit_id' => ['required', 'integer', Rule::exists('reservation_units', 'id')->where('property_id', $property->id)->where('reservation_id', $reservationId)],
            'target_folio_id' => ['nullable', 'integer', Rule::exists('folios', 'id')->where('property_id', $property->id)->where('reservation_id', $reservationId)],
            'quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'amount' => ['required', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'description' => ['nullable', 'string', 'max:200'],
            'notes' => ['nullable', 'string', 'max:500'],
            'service_date' => ['nullable', 'date_format:Y-m-d'],
            'idempotency_key' => ['nullable', 'string', 'max:200', 'regex:/^(?:manual:)?[A-Za-z0-9_.-]{1,200}$/'],
        ];
    }
}
