<?php

declare(strict_types=1);

namespace Database\Factories\Reservations;

use App\Enums\Reservations\BookingSourceIcon;
use App\Enums\Reservations\BookingSourceType;
use App\Enums\Reservations\SwatchColor;
use App\Models\Property\Property;
use App\Models\Reservations\BookingSource;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BookingSource>
 */
final class BookingSourceFactory extends Factory
{
    protected $model = BookingSource::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'name' => 'Source '.fake()->unique()->numberBetween(1000, 99999),
            'type' => BookingSourceType::Direct,
            'ota_channel_id' => null,
            'is_system' => false,
            'is_active' => true,
            'sort_order' => 1,
            'badge_icon' => BookingSourceIcon::Phone,
            'badge_letters' => null,
            'badge_color' => SwatchColor::Blue,
        ];
    }

    public function walkIn(): static
    {
        return $this->state(fn (): array => [
            'name' => 'Walk-in',
            'type' => BookingSourceType::WalkIn,
            'is_system' => true,
            'sort_order' => 1001,
            'badge_icon' => BookingSourceIcon::Footprints,
            'badge_letters' => null,
            'badge_color' => SwatchColor::Teal,
        ]);
    }

    public function company(): static
    {
        return $this->state(fn (): array => [
            'name' => 'Company / Travel agent',
            'type' => BookingSourceType::Company,
            'is_system' => true,
            'sort_order' => 1000,
            'badge_icon' => BookingSourceIcon::BriefcaseBusiness,
            'badge_letters' => null,
            'badge_color' => SwatchColor::Amber,
        ]);
    }
}
