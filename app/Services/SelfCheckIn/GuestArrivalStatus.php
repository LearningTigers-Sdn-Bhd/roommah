<?php

declare(strict_types=1);

namespace App\Services\SelfCheckIn;

use App\Models\Reservations\ReservationUnit;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\FrontDesk\StayDay;

final class GuestArrivalStatus
{
    public function __construct(
        private ArrivalEligibility $eligibility,
        private CurrentBusinessDate $dates,
        private StayDay $day,
        private ReadyArrivalRoom $rooms,
    ) {}

    public function refusal(ReservationUnit $unit): ?string
    {
        $reason = $this->eligibility->refusal($unit);
        if ($reason !== null) {
            return $reason;
        }

        $businessDate = $this->dates->date($unit->property);
        if ($businessDate === null) {
            return 'business_date_closed';
        }

        $day = $this->day->forCheckIn($unit, $businessDate);
        $assignment = $this->rooms->assignment($unit, $day);
        $ready = $assignment['room'] === null && $assignment['bed'] === null
            ? $this->rooms->canAutoAssign($unit)
            : $this->rooms->isReady($unit, $day, $assignment);

        return $ready ? null : 'room_not_ready';
    }
}
