<?php

declare(strict_types=1);

namespace Database\Factories\BookingEngine;

use App\Enums\BookingEngine\BookingEngineMode;
use App\Enums\Payments\PaymentMode;
use App\Models\BookingEngine\PropertyBookingSite;
use App\Models\Property\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PropertyBookingSite>
 */
final class PropertyBookingSiteFactory extends Factory
{
    protected $model = PropertyBookingSite::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'mode' => BookingEngineMode::Microsite,
            'payment_mode' => PaymentMode::Test,
            'site_template_id' => null,
            'main_color' => null,
            'seo_title' => null,
            'seo_description' => null,
            'published_at' => null,
        ];
    }

    public function published(): static
    {
        return $this->state(fn (): array => ['published_at' => now()]);
    }

    public function apiOnly(): static
    {
        return $this->state(fn (): array => ['mode' => BookingEngineMode::ApiOnly]);
    }
}
