<?php

declare(strict_types=1);

namespace App\Http\Requests\Transportation;

use App\Enums\Transportation\TransportMode;
use App\Models\Property\Property;
use App\Models\Transportation\TransportCrewMember;
use App\Models\Transportation\TransportVehicle;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use LogicException;

final class BoatSailingRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['date' => $this->route('date')]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $property = $this->route('property');
        if (! $property instanceof Property) {
            throw new LogicException('The property route binding is missing.');
        }

        return [
            'date' => ['required', 'date_format:Y-m-d'],
            'additional' => ['sometimes', 'boolean'],
            'cancelled' => ['sometimes', 'boolean'],
            'leaves_at' => ['nullable', 'date_format:H:i'],
            'arrives_at' => ['nullable', 'date_format:H:i'],
            'pickup_point' => ['nullable', 'string', 'max:150'],
            'vehicle_id' => ['nullable', 'required_if:additional,true', 'integer', Rule::exists(TransportVehicle::class, 'id')->where('property_id', $property->id)->where('mode', TransportMode::Boat->value)->where('active', true)],
            'note' => ['nullable', 'string', 'max:500'],
            'crew' => ['sometimes', 'array', 'max:20'],
            'crew.*' => ['required', 'integer', 'distinct', Rule::exists(TransportCrewMember::class, 'id')->where('property_id', $property->id)->where('active', true)->whereNull('deleted_at')],
        ];
    }
}
