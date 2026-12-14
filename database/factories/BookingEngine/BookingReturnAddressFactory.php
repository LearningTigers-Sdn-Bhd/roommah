<?php

declare(strict_types=1);

namespace Database\Factories\BookingEngine;

use App\Models\BookingEngine\BookingReturnAddress;
use App\Models\Property\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BookingReturnAddress>
 */
final class BookingReturnAddressFactory extends Factory
{
    protected $model = BookingReturnAddress::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'property_id' => Property::factory(),
            'url' => 'https://www.example.com/booking/done',
        ];
    }
}
