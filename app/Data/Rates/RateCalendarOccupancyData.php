<?php

declare(strict_types=1);

namespace App\Data\Rates;

use App\Models\Rates\RateOccupancyPrice;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class RateCalendarOccupancyData extends Data
{
    public function __construct(
        public int $adults,
        public string $amount,
    ) {}

    public static function fromModel(RateOccupancyPrice $price): self
    {
        return new self(adults: $price->adults, amount: $price->amount);
    }
}
