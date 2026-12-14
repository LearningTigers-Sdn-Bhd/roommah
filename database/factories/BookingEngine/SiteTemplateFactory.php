<?php

declare(strict_types=1);

namespace Database\Factories\BookingEngine;

use App\Enums\BookingEngine\SiteTemplateStatus;
use App\Enums\BookingEngine\SiteTemplateType;
use App\Models\BookingEngine\SiteTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SiteTemplate>
 */
final class SiteTemplateFactory extends Factory
{
    protected $model = SiteTemplate::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'key' => fake()->unique()->slug(2),
            'name' => fake()->words(2, true),
            'type' => SiteTemplateType::Standard,
            'property_id' => null,
            'status' => SiteTemplateStatus::Available,
            'allows_main_color' => true,
            'preview_url' => null,
        ];
    }
}
