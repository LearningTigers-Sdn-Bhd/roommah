<?php

declare(strict_types=1);

namespace App\Actions\Housekeeping;

use App\Enums\Housekeeping\HousekeepingRefusal;
use App\Enums\Rooms\HousekeepingStatus;
use App\Enums\Staff\PermissionEnum;
use App\Models\Platform\Activity;
use App\Models\Rooms\BedStatus;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomStatus;
use App\Models\User;
use App\Services\Housekeeping\HousekeepingDate;
use App\Services\Housekeeping\RoomOutOfService;
use Illuminate\Support\Facades\DB;

final class UpdateHousekeepingRoomStatus
{
    public function __construct(
        private RoomOutOfService $outOfService,
        private HousekeepingDate $housekeepingDate,
    ) {}

    public function __invoke(User $actor, Room $room, HousekeepingStatus $target): ?HousekeepingRefusal
    {
        if ($target === HousekeepingStatus::Inspected && ! $this->canInspect($actor, $room->property_id)) {
            return HousekeepingRefusal::InspectionRequired;
        }

        return DB::transaction(function () use ($actor, $room, $target): ?HousekeepingRefusal {
            $roomStatus = RoomStatus::query()->where('room_id', $room->id)->lockForUpdate()->firstOrFail();
            $date = $this->housekeepingDate->for($room->property);

            if ($this->outOfService->roomBlock($room, $date) !== null) {
                return HousekeepingRefusal::OutOfService;
            }

            if ($roomStatus->status === $target) {
                return null;
            }

            if (! $roomStatus->status->canTransitionTo($target)) {
                return HousekeepingRefusal::InvalidTransition;
            }

            $from = $roomStatus->status;
            $roomStatus->forceFill([
                'status' => $target,
                'last_changed_by' => $actor->id,
                'last_changed_at' => now(),
            ])->save();

            $bedsChanged = BedStatus::query()
                ->whereHas('bed', static fn ($q) => $q->where('room_id', $room->id)->active())
                ->where('status', '!=', $target->value)
                ->update([
                    'status' => $target->value,
                    'last_changed_by' => $actor->id,
                    'last_changed_at' => now(),
                ]);

            activity()
                ->performedOn($room)
                ->causedBy($actor)
                ->event('housekeeping.room_status.changed')
                ->withProperties([
                    'room_id' => $room->id,
                    'from' => $from->value,
                    'to' => $target->value,
                    'beds_changed' => $bedsChanged,
                ])
                ->tap(static function (Activity $activity) use ($room): void {
                    $activity->property_id = $room->property_id;
                })
                ->log('Housekeeping room status changed');

            return null;
        });
    }

    private function canInspect(User $actor, int $propertyId): bool
    {
        $previousTeam = getPermissionsTeamId();
        setPermissionsTeamId($propertyId);

        try {
            $actor->unsetRelation('roles')->unsetRelation('permissions');

            return $actor->can(PermissionEnum::HousekeepingInspect->value);
        } finally {
            setPermissionsTeamId($previousTeam);
            $actor->unsetRelation('roles')->unsetRelation('permissions');
        }
    }
}
