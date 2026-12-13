<?php

declare(strict_types=1);

namespace App\Actions\FrontDesk;

use App\Data\FrontDesk\CollectNowData;
use App\Enums\FrontDesk\EndedStayChoice;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\FrontDesk\EndedStayCheckIn;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Checks in a Confirmed overnight unit whose departure date equals the current open business date.
 */
final class CheckInEndedStay
{
    public function __construct(
        private CurrentBusinessDate $currentBusinessDate,
        private EndedStayCheckIn $endedStayCheckIn,
        private CheckInAndCollect $checkInAndCollect,
        private ChangeUnitDates $changeUnitDates,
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
            return $this->moveToToday($actor, $unit, $businessDate, $nationality, $withoutCard, $creditOverrideReason, $collect);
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

    private function moveToToday(
        User $actor,
        ReservationUnit $unit,
        CarbonImmutable $businessDate,
        ?string $nationality,
        bool $withoutCard,
        ?string $creditOverrideReason,
        ?CollectNowData $collect,
    ): CheckInAndCollectResult {
        try {
            return DB::transaction(function () use ($actor, $unit, $businessDate, $nationality, $withoutCard, $creditOverrideReason, $collect): CheckInAndCollectResult {
                $moved = ($this->changeUnitDates)($actor, $unit, $businessDate, $businessDate->addDay());

                if ($moved->isRefused() || $moved->unit === null) {
                    throw new UnitStayRefused(UnitStayResult::refused((string) $moved->refusal));
                }

                $result = ($this->checkInAndCollect)($actor, $moved->unit, $nationality, $withoutCard, $creditOverrideReason, $collect);

                if ($result->stay->isRefused()) {
                    throw new UnitStayRefused($result->stay);
                }

                if ($result->paymentRefusal !== null) {
                    throw new CollectNowRefused($result);
                }

                return $result;
            });
        } catch (UnitStayRefused $refused) {
            return new CheckInAndCollectResult($refused->result);
        } catch (CollectNowRefused $refused) {
            return new CheckInAndCollectResult($refused->result->stay, [], $refused->result->paymentRefusal);
        }
    }
}
