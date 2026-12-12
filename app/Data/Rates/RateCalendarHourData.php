<?php

declare(strict_types=1);

namespace App\Data\Rates;

use App\Models\Rates\RateHourPrice;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class RateCalendarHourData extends Data
{
    public function __construct(
        public int $hours,
        public string $amount,
    ) {}

    public static function fromModel(RateHourPrice $price): self
    {
        return new self(hours: $price->hours, amount: $price->amount);
    }
}
