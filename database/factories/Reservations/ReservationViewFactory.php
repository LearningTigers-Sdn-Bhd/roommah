<?php

declare(strict_types=1);

namespace Database\Factories\Reservations;

use App\Enums\Reservations\ReservationViewRule;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationView;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReservationView>
 */
final class ReservationViewFactory extends Factory
{
    protected $model = ReservationView::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'builtin_key' => null,
            'name' => fake()->unique()->words(2, true),
            'icon' => 'list',
            'position' => 10,
            'is_hidden' => false,
            'rule' => ReservationViewRule::All,
            'date_offset_days' => 0,
            'date_span_days' => 7,
            'shows_everyone' => false,
            'sort' => 'arrival',
        ];
    }
}
