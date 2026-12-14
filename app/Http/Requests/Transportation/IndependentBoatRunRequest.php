<?php

declare(strict_types=1);

namespace App\Http\Requests\Transportation;

use App\Enums\Transportation\RunJobType;
use App\Enums\Transportation\RunKind;
use App\Enums\Transportation\TransportDirection;
use App\Enums\Transportation\TransportMode;
use App\Models\Property\Property;
use App\Models\Transportation\TransportCrewMember;
use App\Models\Transportation\TransportVehicle;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use LogicException;

final class IndependentBoatRunRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $property = $this->route('property');
        if (! $property instanceof Property) {
            throw new LogicException('The property route binding is missing.');
        }

        return [
            'date' => ['required', 'date_format:Y-m-d'],
            'kind' => ['required', Rule::enum(RunKind::class)],
            'direction' => ['exclude_unless:kind,guests', 'required', Rule::enum(TransportDirection::class)],
            'leaves_at' => ['required', 'date_format:H:i'],
            'arrives_at' => ['exclude_unless:kind,guests', 'required', 'date_format:H:i', 'after:leaves_at'],
            'pickup_point' => ['nullable', 'string', 'max:150'],
            'vehicle_id' => ['nullable', 'integer', Rule::exists(TransportVehicle::class, 'id')->where('property_id', $property->id)->where('mode', TransportMode::Boat->value)->where('active', true)],
            'job_type' => ['exclude_unless:kind,job', 'required', Rule::enum(RunJobType::class)],
            'note' => ['required_if:job_type,other', 'nullable', 'string', 'max:500'],
            'done' => ['sometimes', 'boolean'],
            'crew' => ['sometimes', 'array', 'max:20'],
            'crew.*' => ['required', 'integer', 'distinct', Rule::exists(TransportCrewMember::class, 'id')->where('property_id', $property->id)->where('active', true)->whereNull('deleted_at')],
        ];
    }
}
