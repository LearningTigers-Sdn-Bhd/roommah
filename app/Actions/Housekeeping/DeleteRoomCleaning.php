<?php

declare(strict_types=1);

namespace App\Actions\Housekeeping;

use App\Models\Housekeeping\RoomCleaning;
use App\Models\Platform\Activity;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class DeleteRoomCleaning
{
    public function __invoke(User $actor, RoomCleaning $cleaning): void
    {
        DB::transaction(function () use ($actor, $cleaning): void {
            $locked = RoomCleaning::query()
                ->where('property_id', $cleaning->property_id)
                ->lockForUpdate()
                ->findOrFail($cleaning->id);

            $propertyId = $locked->property_id;
            $roomId = $locked->room_id;

            $locked->delete();

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('room_cleaning.deleted')
                ->withProperties(['room_id' => $roomId])
                ->tap(static function (Activity $activity) use ($propertyId): void {
                    $activity->property_id = $propertyId;
                })
                ->log('Room cleaning record deleted');
        });
    }
}
