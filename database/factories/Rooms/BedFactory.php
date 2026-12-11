<?php

declare(strict_types=1);

namespace Database\Factories\Rooms;

use App\Models\Rooms\Bed;
use App\Models\Rooms\BedStatus;
use App\Models\Rooms\Room;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Bed>
 */
final class BedFactory extends Factory
{
    protected $model = Bed::class;

    /**
     * The label starts with a digit, so it never matches the short labels tests set by hand.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'room_id' => Room::factory(),
            'label' => (string) fake()->unique()->numberBetween(100000, 999999),
            'position' => 0,
        ];
    }

    /**
     * Give every bed its housekeeping status row, as CreateBed and GenerateBeds do.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (Bed $bed): void {
            if (! BedStatus::query()->where('bed_id', $bed->id)->exists()) {
                BedStatus::factory()->for($bed)->create();
            }
        });
    }

    public function archived(): static
    {
        return $this->state(fn (array $attributes): array => ['archived_at' => now()]);
    }
}
