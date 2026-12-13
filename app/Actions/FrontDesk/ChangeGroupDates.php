<?php

declare(strict_types=1);

namespace App\Actions\FrontDesk;

use App\Enums\Reservations\UnitStatus;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use App\Models\Rooms\RoomType;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Changes dates across selected units of a reservation atomically (all or nothing).
 */
final class ChangeGroupDates
{
    public function __construct(private ChangeUnitDates $changeUnitDates) {}

    /**
     * @param  list<int>  $unitIds
     */
    public function __invoke(
        User $actor,
        Reservation $reservation,
        array $unitIds,
        ?CarbonInterface $arrival,
        CarbonInterface $departure,
        ?string $restrictionOverrideReason = null,
    ): ChangeGroupDatesResult {
        $refused = null;

        try {
            return DB::transaction(function () use ($actor, $reservation, $unitIds, $arrival, $departure, $restrictionOverrideReason, &$refused): ChangeGroupDatesResult {
                $units = $reservation->units()->whereIn('id', $unitIds)->orderBy('id')->lockForUpdate()->get();

                if ($units->isEmpty()) {
                    $refused = ChangeGroupDatesResult::refused(ChangeGroupDatesResult::REFUSAL_NO_UNITS);

                    throw new RuntimeException('group-dates-refused');
                }

                RoomType::query()
                    ->where('property_id', $reservation->property_id)
                    ->whereIn('id', $units->pluck('room_type_id')->unique())
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get(['id']);

                $changed = 0;
                $unassignedUnits = 0;

                foreach ($units as $unit) {
                    /** @var ReservationUnit $unit */
                    $result = $unit->status === UnitStatus::CheckedIn && $departure->toDateString() < $unit->departure_date->toDateString()
                        ? StayDatesResult::refused(ChangeGroupDatesResult::REFUSAL_SHORTER_IN_HOUSE)
                        : ($this->changeUnitDates)(
                            $actor,
                            $unit,
                            $arrival ?? $unit->arrival_date,
                            $departure,
                            restrictionOverrideReason: $restrictionOverrideReason,
                        );

                    if ($result->refusal === UnitStayResult::REFUSAL_DATES_UNCHANGED) {
                        continue;
                    }

                    if ($result->isRefused()) {
                        $refused = ChangeGroupDatesResult::refused((string) $result->refusal, $unit->id);

                        throw new RuntimeException('group-dates-refused');
                    }

                    $changed++;
                    $unassignedUnits += $result->unassignedNights > 0 ? 1 : 0;
                }

                if ($changed === 0) {
                    $refused = ChangeGroupDatesResult::refused(UnitStayResult::REFUSAL_DATES_UNCHANGED);

                    throw new RuntimeException('group-dates-refused');
                }

                return ChangeGroupDatesResult::done($changed, $unassignedUnits);
            });
        } catch (RuntimeException $exception) {
            if ($exception->getMessage() === 'group-dates-refused' && $refused instanceof ChangeGroupDatesResult) {
                return $refused;
            }

            throw $exception;
        }
    }
}
