<?php

declare(strict_types=1);

namespace Database\Factories\Rates;

use App\Models\Rates\Rate;
use App\Models\Rates\RateHourPrice;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RateHourPrice>
 */
final class RateHourPriceFactory extends Factory
{
    protected $model = RateHourPrice::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'rate_id' => Rate::factory(),
            'hours' => 3,
            'amount' => '80.00',
        ];
    }
}
