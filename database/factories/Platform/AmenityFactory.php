<?php

declare(strict_types=1);

namespace Database\Factories\Platform;

use App\Enums\Platform\AmenityType;
use App\Models\Platform\Amenity;
use App\Models\Platform\AmenityCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Amenity>
 */
final class AmenityFactory extends Factory
{
    protected $model = Amenity::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(2, true),
            'type' => AmenityType::Property,
            'amenity_category_id' => fn (array $attributes): int => AmenityCategory::query()->firstOrCreate(
                ['type' => $attributes['type'], 'name' => 'General'],
                ['position' => ((int) AmenityCategory::query()->max('position')) + 1],
            )->id,
            'icon' => null,
            'position' => fn (): int => ((int) Amenity::query()->max('position')) + 1,
            'active' => true,
        ];
    }

    public function room(): static
    {
        return $this->state(fn (array $attributes): array => ['type' => AmenityType::Room]);
    }

    public function inCategory(AmenityCategory $category): static
    {
        return $this->state(fn (array $attributes): array => [
            'type' => $category->type,
            'amenity_category_id' => $category->id,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => ['active' => false]);
    }
}
