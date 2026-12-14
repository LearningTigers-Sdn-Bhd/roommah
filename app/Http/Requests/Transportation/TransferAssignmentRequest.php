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

final class TransferAssignmentRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if ($this->route('transfer') !== null) {
            $this->merge(['leg_ids' => [$this->route('transfer')]]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $property = $this->route('property');
        if (! $property instanceof Property) {
            throw new LogicException('The property route binding is missing.');
        }
        $crew = Rule::exists(TransportCrewMember::class, 'id')->where('property_id', $property->id)->where('active', true)->whereNull('deleted_at');

        return [
            'leg_ids' => ['required', 'array', 'list', 'max:100'],
            'leg_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            'vehicle_id' => ['nullable', 'integer', Rule::exists(TransportVehicle::class, 'id')->where('property_id', $property->id)->where('mode', TransportMode::Road->value)->where('active', true)],
            'driver_id' => ['nullable', 'integer', $crew],
            'guide_id' => ['nullable', 'integer', $crew],
            'pickup_time' => ['nullable', 'date_format:H:i'],
        ];
    }
}
