<?php

declare(strict_types=1);

namespace App\Data\Rates;

use App\Models\Rates\RatePlan;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class RateCalendarEndingData extends Data
{
    /**
     * @param  list<string>  $roomTypeNames
     */
    public function __construct(
        public int $ratePlanId,
        public string $ratePlanName,
        public array $roomTypeNames,
    ) {}

    /**
     * @param  list<string>  $roomTypeNames
     */
    public static function fromModel(RatePlan $ratePlan, array $roomTypeNames): self
    {
        return new self(
            ratePlanId: $ratePlan->id,
            ratePlanName: $ratePlan->name,
            roomTypeNames: $roomTypeNames,
        );
    }
}
