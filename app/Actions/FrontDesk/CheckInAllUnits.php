<?php

declare(strict_types=1);

namespace App\Actions\FrontDesk;

use App\Data\FrontDesk\CollectNowData;
use App\Enums\FrontDesk\EndedStayChoice;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\FrontDesk\EndedStayCheckIn;

/**
 * Checks in selected units of a reservation sequentially, each in its own atomic transaction.
 */
final class CheckInAllUnits
{
    public function __construct(
        private CheckInAndCollect $checkInAndCollect,
        private CheckInEndedStay $checkInEndedStay,
        private EndedStayCheckIn $endedStayCheckIn,
        private CurrentBusinessDate $currentBusinessDate,
    ) {}

    /**
     * @param  list<int>  $unitIds
     * @return array<int, CheckInAndCollectResult>
     */
    public function __invoke(
        User $actor,
        Reservation $reservation,
        array $unitIds,
        bool $withoutCard = false,
        ?EndedStayChoice $endedStayChoice = null,
        ?string $arrivedAt = null,
        ?CollectNowData $collect = null,
    ): array {
        $results = [];
        $businessDate = $this->currentBusinessDate->date($reservation->property);

        foreach ($reservation->units()->whereIn('id', $unitIds)->orderBy('id')->get() as $unit) {
            /** @var ReservationUnit $unit */
            $isEndedStay = $endedStayChoice !== null && $businessDate !== null && $this->endedStayCheckIn->isOffered($unit, $businessDate);
            $unitCollect = $collect === null ? null : new CollectNowData(
                taxes: $collect->taxes,
                deposit: $collect->deposit,
                paymentMethodId: $collect->paymentMethodId,
                reference: $collect->reference,
                idempotencyKey: $collect->idempotencyKey.':'.$unit->id,
                roomCharges: $collect->roomCharges,
                taxIds: $collect->taxIds,
                chargeCodeIds: $collect->chargeCodeIds,
                masterTaxIds: $collect->masterTaxIds,
            );

            $results[$unit->id] = $isEndedStay
                ? ($this->checkInEndedStay)($actor, $unit, $endedStayChoice, $arrivedAt, withoutCard: $withoutCard, collect: $unitCollect)
                : ($this->checkInAndCollect)($actor, $unit, null, $withoutCard, null, $unitCollect);
        }

        return $results;
    }
}
