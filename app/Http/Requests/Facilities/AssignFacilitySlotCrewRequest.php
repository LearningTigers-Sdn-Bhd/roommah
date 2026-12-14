<?php

declare(strict_types=1);

namespace App\Http\Requests\Facilities;

use Illuminate\Foundation\Http\FormRequest;

final class AssignFacilitySlotCrewRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'date' => ['required', 'date_format:Y-m-d', 'not_regex:/^0000-/'],
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i', 'after:starts_at'],
            'facility_guide_id' => ['nullable', 'integer', 'min:1'],
            'facility_boatman_id' => ['nullable', 'integer', 'min:1'],
            'facility_boat_id' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /** @return array{facility_guide_id: ?int, facility_boatman_id: ?int, facility_boat_id: ?int} */
    public function crew(): array
    {
        return [
            'facility_guide_id' => $this->crewId('facility_guide_id'),
            'facility_boatman_id' => $this->crewId('facility_boatman_id'),
            'facility_boat_id' => $this->crewId('facility_boat_id'),
        ];
    }

    private function crewId(string $field): ?int
    {
        $id = $this->validated($field);

        return $id === null ? null : (int) $id;
    }
}
