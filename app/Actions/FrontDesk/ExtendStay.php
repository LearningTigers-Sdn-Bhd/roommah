<?php

declare(strict_types=1);

namespace App\Actions\FrontDesk;

use App\Actions\Folio\PostMissedNights;
use App\Enums\Reservations\UnitStatus;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

final class ExtendStay
{
    public function __construct(
        private ChangeUnitDates $changeUnitDates,
        private PostMissedNights $postMissedNights,
    ) {}

    public function __invoke(
        ?User $actor,
        ReservationUnit $unit,
        CarbonInterface $newDeparture,
        ?string $restrictionOverrideReason = null,
    ): StayDatesResult {
        if ($newDeparture->toImmutable()->startOfDay()->lte($unit->departure_date->toImmutable()->startOfDay())) {
            return StayDatesResult::refused(UnitStayResult::REFUSAL_NOT_AN_EXTENSION);
        }

        try {
            return DB::transaction(function () use ($actor, $unit, $newDeparture, $restrictionOverrideReason): StayDatesResult {
                $result = ($this->changeUnitDates)(
                    $actor,
                    $unit,
                    $unit->arrival_date,
                    $newDeparture,
                    restrictionOverrideReason: $restrictionOverrideReason,
                );

                if ($result->isRefused()) {
                    throw new UnitStayRefused(UnitStayResult::refused((string) $result->refusal));
                }

                $fresh = $unit->fresh();

                if ($fresh !== null && $fresh->status === UnitStatus::CheckedIn) {
                    $missed = ($this->postMissedNights)($actor, $fresh);

                    if ($missed->isRefused()) {
                        throw new UnitStayRefused(UnitStayResult::refused((string) $missed->refusal));
                    }
                }

                return $result;
            });
        } catch (UnitStayRefused $refused) {
            return StayDatesResult::refused((string) $refused->result->refusal);
        }
    }
}
