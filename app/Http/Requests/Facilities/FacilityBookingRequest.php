<?php

declare(strict_types=1);

namespace App\Http\Requests\Facilities;

use App\Http\Requests\Catalogues\CatalogueRules;
use App\Models\Facilities\FacilityBooking;
use App\Models\Property\Property;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use LogicException;

final class FacilityBookingRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $property = $this->route('property');
        if (! $property instanceof Property) {
            throw new LogicException('Missing property binding.');
        }
        $update = $this->route('facilityBooking') instanceof FacilityBooking;

        return [
            'reservation_id' => [$update ? 'prohibited' : 'required', 'integer', Rule::exists('reservations', 'id')->where('property_id', $property->id)],
            'facility_id' => [$update ? 'prohibited' : 'required', 'integer', Rule::exists('facilities', 'id')->where('property_id', $property->id)],
            'reservation_unit_id' => ['nullable', 'integer', Rule::exists('reservation_units', 'id')->where('property_id', $property->id)],
            'folio_id' => ['nullable', 'integer', Rule::exists('folios', 'id')->where('property_id', $property->id)],
            'booking_date' => [$update ? 'sometimes' : 'required', 'required', 'date_format:Y-m-d', 'not_regex:/^0000-/'],
            'starts_at' => [$update ? 'sometimes' : 'required', 'required', 'date_format:H:i'],
            'ends_at' => [$update ? 'sometimes' : 'required', 'required', 'date_format:H:i'],
            'quantity' => [$update ? 'sometimes' : 'required', 'required', 'integer', 'between:1,100000'],
            'children' => ['sometimes', 'integer', 'between:0,100000'],
            'private' => ['sometimes', 'boolean'],
            'unit_amount' => ['nullable', ...CatalogueRules::money($property), 'between:0,9999999999.99'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
