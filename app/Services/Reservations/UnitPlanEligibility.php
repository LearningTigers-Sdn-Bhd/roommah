<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Actions\Reservations\ReservationResult;
use App\Models\Rates\RatePlan;
use App\Models\Rooms\RoomType;
use App\Services\Rates\CompanyRateAccess;

/**
 * Whether a rate plan may sell this room type to this reservation's company at the front desk.
 */
final class UnitPlanEligibility
{
    public function __construct(private CompanyRateAccess $companyRateAccess) {}

    /**
     * The refusal code, or null when the plan may be used.
     */
    public function refusal(RatePlan $ratePlan, RoomType $roomType, ?int $companyId, bool $fromChannel): ?string
    {
        if (! $ratePlan->roomTypes()->whereKey($roomType->id)->exists()) {
            return ReservationResult::REFUSAL_RATE_PLAN_NOT_LINKED;
        }

        if (! $fromChannel && ! $this->companyRateAccess->deskAllows($ratePlan, $companyId)) {
            return ReservationResult::REFUSAL_RATE_PLAN_NOT_LINKED_TO_COMPANY;
        }

        return null;
    }
}
