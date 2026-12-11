<?php

declare(strict_types=1);

namespace Database\Factories\Platform;

use App\Enums\Platform\AmenityType;
use App\Models\Platform\AmenityCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AmenityCategory>
 */
final class AmenityCategoryFactory extends Factory
{
    protected $model = AmenityCategory::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => AmenityType::Property,
            'name' => fake()->unique()->words(2, true),
            'position' => fn (): int => ((int) AmenityCategory::query()->max('position')) + 1,
        ];
    }

    public function room(): static
    {
        return $this->state(fn (array $attributes): array => ['type' => AmenityType::Room]);
    }
}
