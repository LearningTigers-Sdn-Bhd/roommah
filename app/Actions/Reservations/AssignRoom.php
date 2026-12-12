<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Rooms\SellUnit;
use App\Models\Platform\Activity;
use App\Models\Reservations\ReservationUnit;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomType;
use App\Models\User;
use App\Services\Availability\FreeUnits;
use Illuminate\Support\Facades\DB;

/**
 * Assigns a room to every night of an overnight reservation unit under lock.
 */
final class AssignRoom
{
    public function __construct(private FreeUnits $freeUnits) {}

    public function __invoke(?User $actor, ReservationUnit $unit, Room $room): AssignmentResult
    {
        return DB::transaction(function () use ($actor, $unit, $room): AssignmentResult {
            $locked = ReservationUnit::query()->lockForUpdate()->findOrFail($unit->id);
            $roomType = RoomType::query()->lockForUpdate()->findOrFail($locked->room_type_id);

            if (! in_array($locked->status, [UnitStatus::Confirmed, UnitStatus::CheckedIn], true)) {
                return AssignmentResult::refused(AssignmentResult::REFUSAL_UNIT_NOT_OPEN);
            }

            if ($locked->stay_type === StayType::DayUse) {
                return AssignmentResult::refused(AssignmentResult::REFUSAL_DAY_USE_UNIT);
            }

            if ($room->property_id !== $locked->property_id || $roomType->sell_unit !== SellUnit::Room || ! $this->freeUnits->isSellable($roomType, $room->id)) {
                return AssignmentResult::refused(AssignmentResult::REFUSAL_ROOM_NOT_FOUND);
            }

            $taken = $this->freeUnits->firstTakenNight(
                $roomType,
                $room->id,
                $locked->arrival_date,
                $locked->departure_date,
                $locked->id,
                $locked->arrival_time,
                $locked->departure_time,
            );

            if ($taken !== null) {
                return AssignmentResult::refused(AssignmentResult::REFUSAL_ROOM_NOT_FREE, $taken);
            }

            $locked->nights()->update(['room_id' => $room->id, 'bed_id' => null]);

            activity()
                ->performedOn($locked->reservation)
                ->causedBy($actor)
                ->event('reservation.room_assigned')
                ->withProperties([
                    'property_id' => $locked->property_id,
                    'reservation_unit_id' => $locked->id,
                    'room_id' => $room->id,
                ])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log('Room assigned to unit');

            return AssignmentResult::assigned();
        });
    }
}
