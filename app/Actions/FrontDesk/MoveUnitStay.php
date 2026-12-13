<?php

declare(strict_types=1);

namespace App\Actions\FrontDesk;

use App\Actions\Reservations\AssignmentResult;
use App\Enums\Reservations\UnitStatus;
use App\Models\Reservations\ReservationUnit;
use App\Models\Rooms\Bed;
use App\Models\Rooms\Room;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Atomically moves a Confirmed unit to new dates and/or a new room/bed (used by Timeline drag).
 */
final class MoveUnitStay
{
    public const string SAME_ROOM_REASON = 'Stay dates moved on the Timeline';

    public function __construct(
        private ChangeUnitDates $changeUnitDates,
        private MoveUnit $moveUnit,
    ) {}

    public function __invoke(
        User $actor,
        ReservationUnit $unit,
        CarbonInterface $arrival,
        CarbonInterface $departure,
        Room|Bed $target,
        ?string $reason,
        ?string $restrictionOverrideReason = null,
    ): AssignmentResult {
        try {
            return DB::transaction(function () use ($actor, $unit, $arrival, $departure, $target, $reason, $restrictionOverrideReason): AssignmentResult {
                $locked = ReservationUnit::query()->where('property_id', $unit->property_id)->lockForUpdate()->findOrFail($unit->id);

                if ($locked->status !== UnitStatus::Confirmed) {
                    throw new MoveUnitStayRefused(AssignmentResult::refused(UnitStayResult::REFUSAL_INVALID_STATUS));
                }

                $newArrival = CarbonImmutable::instance($arrival)->startOfDay();
                $newDeparture = CarbonImmutable::instance($departure)->startOfDay();
                $keepsRoom = $this->keepsRoom($locked, $target);

                if (! $newArrival->equalTo($locked->arrival_date->toImmutable()->startOfDay()) || ! $newDeparture->equalTo($locked->departure_date->toImmutable()->startOfDay())) {
                    $dates = ($this->changeUnitDates)($actor, $locked, $newArrival, $newDeparture, restrictionOverrideReason: $restrictionOverrideReason);

                    if ($dates->isRefused()) {
                        throw new MoveUnitStayRefused(AssignmentResult::refused((string) $dates->refusal));
                    }
                }

                $moveReason = trim((string) $reason);

                if ($moveReason === '' && $keepsRoom) {
                    $moveReason = self::SAME_ROOM_REASON;
                }

                $moved = ($this->moveUnit)($actor, $locked->refresh(), $target, $newArrival, $moveReason);

                if ($moved->isRefused() && $moved->refusal !== AssignmentResult::REFUSAL_UNCHANGED) {
                    throw new MoveUnitStayRefused($moved);
                }

                return AssignmentResult::assigned();
            });
        } catch (MoveUnitStayRefused $refused) {
            return $refused->result;
        }
    }

    private function keepsRoom(ReservationUnit $unit, Room|Bed $target): bool
    {
        $nights = $unit->nights()->get();

        return $nights->isNotEmpty()
            && $nights->every(static fn ($night): bool => ($target instanceof Bed ? $night->bed_id : $night->room_id) === $target->id);
    }
}
