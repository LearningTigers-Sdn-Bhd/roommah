<?php

declare(strict_types=1);

namespace App\Http\Requests\Transportation;

use App\Enums\Catalogues\ChargingUnit;
use App\Enums\Transportation\TransportDirection;
use App\Enums\Transportation\TransportMode;
use App\Models\Property\Property;
use App\Models\Transportation\TransportCrewMember;
use App\Models\Transportation\TransportVehicle;
use App\Services\Transportation\TransportFares;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use LogicException;

final class BoatDepartureRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(TransportFares $fares): array
    {
        $property = $this->route('property');
        if (! $property instanceof Property) {
            throw new LogicException('The property route binding is missing.');
        }

        return [
            'direction' => ['required', Rule::enum(TransportDirection::class)],
            'leaves_at' => ['required', 'date_format:H:i'],
            'arrives_at' => ['required', 'date_format:H:i', 'after:leaves_at'],
            'pickup_point' => ['nullable', 'string', 'max:150'],
            'seats' => ['nullable', 'integer', 'between:1,9999'],
            'charge_item_id' => ['nullable', 'integer', function (string $attribute, mixed $value, Closure $fail) use ($property, $fares): void {
                if (! $fares->fits($property, (int) $value, ChargingUnit::PerGuest)) {
                    $fail(__('Pick an available fare charged per guest.'));
                }
            }],
            'default_vehicle_id' => ['nullable', 'integer', Rule::exists(TransportVehicle::class, 'id')->where('property_id', $property->id)->where('mode', TransportMode::Boat->value)->where('active', true)],
            'active' => ['required', 'boolean'],
            'crew' => ['sometimes', 'array', 'max:20'],
            'crew.*' => ['required', 'integer', 'distinct', Rule::exists(TransportCrewMember::class, 'id')->where('property_id', $property->id)->where('active', true)->whereNull('deleted_at')],
        ];
    }
}
