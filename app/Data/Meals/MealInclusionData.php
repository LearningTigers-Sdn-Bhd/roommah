<?php

declare(strict_types=1);

namespace App\Data\Meals;

use App\Enums\Rates\InclusionEnd;
use App\Enums\Rates\InclusionStart;
use App\Models\Rates\RatePlanInclusion;
use Spatie\LaravelData\Data;

/**
 * A rate plan inclusion that serves a meal, as the entitlement resolver reads it.
 */
final class MealInclusionData extends Data
{
    public function __construct(
        public int $mealPeriodId,
        public string $mealPeriodName,
        public string $mealPeriodStartsAt,
        public InclusionStart $startsOn,
        public InclusionEnd $endsOn,
        public ?string $mealPeriodEndsAt = null,
    ) {}

    /**
     * Load the inclusion's `mealPeriod` first. The inclusion must serve a meal.
     */
    public static function fromInclusion(RatePlanInclusion $inclusion): self
    {
        $period = $inclusion->mealPeriod;

        return new self($period->id, $period->name, $period->starts_at, $inclusion->starts_on, $inclusion->ends_on, $period->ends_at);
    }
}
