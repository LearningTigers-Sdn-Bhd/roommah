<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Rooms\SellUnit;
use App\Models\Platform\Activity;
use App\Models\Reservations\ReservationUnit;
use App\Models\Rooms\Bed;
use App\Models\Rooms\RoomType;
use App\Models\User;
use App\Services\Availability\FreeUnits;
use Illuminate\Support\Facades\DB;

/**
 * Assigns a bed to every night of an overnight bed reservation unit under lock.
 */
final class AssignBed
{
    public function __construct(private FreeUnits $freeUnits) {}

    public function __invoke(?User $actor, ReservationUnit $unit, Bed $bed): AssignmentResult
    {
        return DB::transaction(function () use ($actor, $unit, $bed): AssignmentResult {
            $locked = ReservationUnit::query()->lockForUpdate()->findOrFail($unit->id);
            $roomType = RoomType::query()->lockForUpdate()->findOrFail($locked->room_type_id);

            if (! in_array($locked->status, [UnitStatus::Confirmed, UnitStatus::CheckedIn], true)) {
                return AssignmentResult::refused(AssignmentResult::REFUSAL_UNIT_NOT_OPEN);
            }

            if ($locked->stay_type === StayType::DayUse) {
                return AssignmentResult::refused(AssignmentResult::REFUSAL_DAY_USE_UNIT);
            }

            $bed->loadMissing('room');

            if ($bed->room->property_id !== $locked->property_id || $roomType->sell_unit !== SellUnit::Bed || ! $this->freeUnits->isSellable($roomType, $bed->id)) {
                return AssignmentResult::refused(AssignmentResult::REFUSAL_BED_NOT_FOUND);
            }

            $taken = $this->freeUnits->firstTakenNight(
                $roomType,
                $bed->id,
                $locked->arrival_date,
                $locked->departure_date,
                $locked->id,
                $locked->arrival_time,
                $locked->departure_time,
            );

            if ($taken !== null) {
                return AssignmentResult::refused(AssignmentResult::REFUSAL_BED_NOT_FREE, $taken);
            }

            $locked->nights()->update(['room_id' => null, 'bed_id' => $bed->id]);

            activity()
                ->performedOn($locked->reservation)
                ->causedBy($actor)
                ->event('reservation.bed_assigned')
                ->withProperties([
                    'property_id' => $locked->property_id,
                    'reservation_unit_id' => $locked->id,
                    'bed_id' => $bed->id,
                ])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log('Bed assigned to unit');

            return AssignmentResult::assigned();
        });
    }
}
