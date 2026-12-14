<?php

declare(strict_types=1);

namespace Database\Factories\BookingEngine;

use App\Models\BookingEngine\PropertyFaq;
use App\Models\Property\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PropertyFaq>
 */
final class PropertyFaqFactory extends Factory
{
    protected $model = PropertyFaq::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'topic' => 'Staying',
            'question' => 'What time is check-in?',
            'answer' => 'Check-in starts at 3 pm.',
            'position' => 0,
            'active' => true,
        ];
    }
}
