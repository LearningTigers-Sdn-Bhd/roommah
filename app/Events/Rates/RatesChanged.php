<?php

declare(strict_types=1);

namespace App\Events\Rates;

use App\Models\Rates\RatePlan;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Prices or selling restrictions of a rate plan changed for a date range (Y-m-d, inclusive).
 * Dispatched after commit so rolled-back writes never notify listeners.
 */
final class RatesChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public const int PLAN_WINDOW_DAYS = 500;

    public function __construct(
        public readonly int $propertyId,
        public readonly string $dateFrom,
        public readonly string $dateTo,
        public readonly ?int $roomTypeId = null,
        public readonly ?int $ratePlanId = null,
    ) {}

    public static function forPlan(RatePlan $plan): self
    {
        return new self(
            propertyId: $plan->property_id,
            dateFrom: now()->toDateString(),
            dateTo: now()->addDays(self::PLAN_WINDOW_DAYS)->toDateString(),
            roomTypeId: null,
            ratePlanId: $plan->id,
        );
    }
}
