<?php

declare(strict_types=1);

namespace Database\Factories\Rooms;

use App\Enums\Rooms\HousekeepingStatus;
use App\Models\Rooms\Bed;
use App\Models\Rooms\BedStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BedStatus>
 */
final class BedStatusFactory extends Factory
{
    protected $model = BedStatus::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'bed_id' => Bed::factory(),
            'status' => HousekeepingStatus::Clean,
            'last_changed_by' => null,
            'last_changed_at' => null,
        ];
    }
}
