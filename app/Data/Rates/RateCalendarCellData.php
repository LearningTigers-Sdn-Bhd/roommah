<?php

declare(strict_types=1);

namespace App\Data\Rates;

use App\Models\Rates\Rate;
use Brick\Math\BigDecimal;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class RateCalendarCellData extends Data
{
    /**
     * @param  list<RateCalendarOccupancyData>  $occupancy
     * @param  list<RateCalendarHourData>  $hours
     */
    public function __construct(
        public string $date,
        public ?string $amount,
        public ?int $minStay,
        public ?int $maxStay,
        public bool $closedToArrival,
        public bool $closedToDeparture,
        public bool $stopSell,
        public array $occupancy = [],
        public array $hours = [],
    ) {}

    public static function fromRate(Rate $rate, ?string $amount): self
    {
        return new self(
            date: $rate->date->toDateString(),
            amount: $amount,
            minStay: $rate->min_stay,
            maxStay: $rate->max_stay,
            closedToArrival: $rate->closed_to_arrival,
            closedToDeparture: $rate->closed_to_departure,
            stopSell: $rate->stop_sell,
            occupancy: array_values($rate->occupancyPrices->sortBy('adults')->map(RateCalendarOccupancyData::fromModel(...))->all()),
        );
    }

    public static function forDayUse(Rate $rate): self
    {
        $hours = $rate->hourPrices->sortBy('hours')->values();
        $lowestAmount = null;
        $lowestDecimal = null;

        foreach ($hours as $price) {
            $decimal = BigDecimal::of($price->amount);

            if ($lowestDecimal === null || $decimal->isLessThan($lowestDecimal)) {
                $lowestDecimal = $decimal;
                $lowestAmount = $price->amount;
            }
        }

        return new self(
            date: $rate->date->toDateString(),
            amount: $lowestAmount,
            minStay: null,
            maxStay: null,
            closedToArrival: false,
            closedToDeparture: false,
            stopSell: $rate->stop_sell,
            hours: array_values($hours->map(RateCalendarHourData::fromModel(...))->all()),
        );
    }

    public static function priceOnly(string $date, ?string $amount): self
    {
        return new self($date, $amount, null, null, false, false, false);
    }
}
