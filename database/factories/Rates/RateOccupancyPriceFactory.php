<?php

declare(strict_types=1);

namespace Database\Factories\Rates;

use App\Models\Rates\Rate;
use App\Models\Rates\RateOccupancyPrice;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RateOccupancyPrice>
 */
final class RateOccupancyPriceFactory extends Factory
{
    protected $model = RateOccupancyPrice::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'rate_id' => Rate::factory(),
            'adults' => 2,
            'amount' => '180.00',
        ];
    }
}
