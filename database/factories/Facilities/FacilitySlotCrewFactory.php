<?php

declare(strict_types=1);

namespace Database\Factories\Facilities;

use App\Models\Facilities\Facility;
use App\Models\Facilities\FacilityGuide;
use App\Models\Facilities\FacilitySlotCrew;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FacilitySlotCrew>
 */
final class FacilitySlotCrewFactory extends Factory
{
    protected $model = FacilitySlotCrew::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'property_id' => fn (): int => (int) Facility::factory()->create()->property_id,
            'facility_id' => fn (array $attributes): int => Facility::factory()->create(['property_id' => $attributes['property_id']])->id,
            'slot_date' => '2026-12-15',
            'starts_at' => '09:00:00',
            'ends_at' => '12:00:00',
            'facility_guide_id' => fn (array $attributes): int => FacilityGuide::factory()->create(['property_id' => $attributes['property_id']])->id,
            'facility_boatman_id' => null,
            'facility_boat_id' => null,
        ];
    }
}
