<?php

declare(strict_types=1);

namespace App\Actions\Housekeeping;

use App\Enums\Housekeeping\HousekeepingRefusal;
use App\Enums\Rooms\HousekeepingStatus;
use App\Enums\Staff\PermissionEnum;
use App\Models\Platform\Activity;
use App\Models\Rooms\Bed;
use App\Models\Rooms\BedStatus;
use App\Models\Rooms\RoomStatus;
use App\Models\User;
use App\Services\Housekeeping\HousekeepingDate;
use App\Services\Housekeeping\RoomOutOfService;
use Illuminate\Support\Facades\DB;

final class UpdateBedStatus
{
    public function __construct(
        private RoomOutOfService $outOfService,
        private HousekeepingDate $housekeepingDate,
        private SyncDormRoomStatus $syncDormRoomStatus,
    ) {}

    public function __invoke(User $actor, Bed $bed, HousekeepingStatus $target): ?HousekeepingRefusal
    {
        $bed->loadMissing('room.property');

        if ($target === HousekeepingStatus::Inspected && ! $this->canInspect($actor, $bed->room->property_id)) {
            return HousekeepingRefusal::InspectionRequired;
        }

        return DB::transaction(function () use ($actor, $bed, $target): ?HousekeepingRefusal {
            $bed->loadMissing('room.property');
            // Serialize summary updates across different beds in the same dorm.
            RoomStatus::query()->where('room_id', $bed->room_id)->lockForUpdate()->firstOrFail();
            $bedStatus = BedStatus::query()->where('bed_id', $bed->id)->lockForUpdate()->firstOrFail();
            $date = $this->housekeepingDate->for($bed->room->property);

            if ($this->outOfService->bedBlock($bed, $date) !== null) {
                return HousekeepingRefusal::OutOfService;
            }

            if ($bedStatus->status === $target) {
                return null;
            }

            if (! $bedStatus->status->canTransitionTo($target)) {
                return HousekeepingRefusal::InvalidTransition;
            }

            $from = $bedStatus->status;
            $bedStatus->forceFill([
                'status' => $target,
                'last_changed_by' => $actor->id,
                'last_changed_at' => now(),
            ])->save();

            ($this->syncDormRoomStatus)($bed->room, $actor);

            activity()
                ->performedOn($bed)
                ->causedBy($actor)
                ->event('housekeeping.bed_status.changed')
                ->withProperties([
                    'room_id' => $bed->room_id,
                    'bed_id' => $bed->id,
                    'from' => $from->value,
                    'to' => $target->value,
                ])
                ->tap(static function (Activity $activity) use ($bed): void {
                    $activity->property_id = $bed->room->property_id;
                })
                ->log('Housekeeping bed status changed');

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
