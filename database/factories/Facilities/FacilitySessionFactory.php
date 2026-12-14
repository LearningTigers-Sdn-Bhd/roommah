<?php

declare(strict_types=1);

namespace Database\Factories\Facilities;

use App\Models\Facilities\Facility;
use App\Models\Facilities\FacilitySession;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FacilitySession>
 */
final class FacilitySessionFactory extends Factory
{
    protected $model = FacilitySession::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'facility_id' => Facility::factory(),
            'property_id' => fn (array $attributes): ?int => Facility::query()->whereKey($attributes['facility_id'])->value('property_id'),
            'starts_at' => '20:00:00',
            'ends_at' => '22:00:00',
        ];
    }
}
