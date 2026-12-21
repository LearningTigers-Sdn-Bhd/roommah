<?php

declare(strict_types=1);

namespace App\Actions\Housekeeping;

use App\Enums\Notifications\NotificationType;
use App\Events\Housekeeping\HousekeepingRoomsFlagged;
use App\Models\Platform\Activity;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomStatus;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class SetNeedsMaintenance
{
    public function __invoke(User $actor, Room $room, bool $needsMaintenance, bool $notify = true): void
    {
        DB::transaction(function () use ($actor, $room, $needsMaintenance, $notify): void {
            $roomStatus = RoomStatus::query()->where('room_id', $room->id)->lockForUpdate()->firstOrFail();

            if ($roomStatus->needs_maintenance === $needsMaintenance) {
                return;
            }

            $roomStatus->forceFill(['needs_maintenance' => $needsMaintenance])->save();

            activity()
                ->performedOn($room)
                ->causedBy($actor)
                ->event('housekeeping.maintenance_set')
                ->withProperties(['room_id' => $room->id, 'needs_maintenance' => $needsMaintenance])
                ->tap(static function (Activity $activity) use ($room): void {
                    $activity->property_id = $room->property_id;
                })
                ->log('Room maintenance flag updated');

            if ($notify && $needsMaintenance) {
                HousekeepingRoomsFlagged::dispatch($room->property_id, NotificationType::RoomNeedsMaintenance, [$room->number], $actor->id);
            }
        });
    }
}
