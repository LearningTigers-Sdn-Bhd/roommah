<?php

declare(strict_types=1);

namespace App\Http\Requests\Reservations;

use App\Enums\Reservations\StayType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class FreeUnitsRequest extends FormRequest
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
            'stay_type' => ['nullable', 'string', Rule::enum(StayType::class)],
            'room_type_id' => ['required', 'integer', 'min:1'],
            'arrival_date' => ['required', 'date_format:Y-m-d'],
            'departure_date' => ['required_unless:stay_type,day_use', 'nullable', 'date_format:Y-m-d'],
            'start_time' => ['required_if:stay_type,day_use', 'nullable', 'date_format:H:i'],
            'hours' => ['required_if:stay_type,day_use', 'nullable', 'integer', 'between:1,24'],
        ];
    }

    public function isDayUse(): bool
    {
        return $this->validated('stay_type') === StayType::DayUse->value;
    }
}
