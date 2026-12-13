<?php

declare(strict_types=1);

namespace App\Actions\FrontDesk;

use App\Data\FrontDesk\CollectNowData;
use App\Enums\FrontDesk\EndedStayChoice;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\FrontDesk\EndedStayCheckIn;

/**
 * Checks in a Confirmed overnight unit whose departure date equals the current open business date.
 */
final class CheckInEndedStay
{
    public function __construct(
        private CurrentBusinessDate $currentBusinessDate,
        private EndedStayCheckIn $endedStayCheckIn,
        private CheckInAndCollect $checkInAndCollect,
    ) {}

    public function __invoke(
        User $actor,
        ReservationUnit $unit,
        EndedStayChoice $choice,
        ?string $arrivedAt = null,
        ?string $nationality = null,
        bool $withoutCard = false,
        ?string $creditOverrideReason = null,
        ?CollectNowData $collect = null,
    ): CheckInAndCollectResult {
        $businessDate = $this->currentBusinessDate->date($unit->property);

        if ($businessDate === null) {
            return new CheckInAndCollectResult(UnitStayResult::refused(UnitStayResult::REFUSAL_NO_BUSINESS_DATE));
        }

        if (! $this->endedStayCheckIn->isOffered($unit, $businessDate)) {
            return new CheckInAndCollectResult(UnitStayResult::refused(UnitStayResult::REFUSAL_STAY_ENDED));
        }

        if ($choice === EndedStayChoice::ArrivingToday) {
            return new CheckInAndCollectResult(UnitStayResult::refused(UnitStayResult::REFUSAL_STAY_ENDED));
        }

        $arrived = $this->endedStayCheckIn->arrivedAt($unit, (string) $arrivedAt);

        if ($arrived->gt(now())) {
            return new CheckInAndCollectResult(UnitStayResult::refused(UnitStayResult::REFUSAL_ARRIVED_AT_IN_FUTURE));
        }

        return ($this->checkInAndCollect)(
            $actor,
            $unit,
            $nationality,
            $withoutCard,
            $creditOverrideReason,
            $collect,
            $arrived,
            $this->endedStayCheckIn->lastNight($unit),
        );
    }
}
