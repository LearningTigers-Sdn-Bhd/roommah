<?php

declare(strict_types=1);

namespace App\Actions\Housekeeping;

use App\Enums\Rooms\HousekeepingStatus;
use App\Models\Rooms\BedStatus;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomStatus;
use App\Models\User;

final class SyncDormRoomStatus
{
    /**
     * Recalculate a dorm room's summary status from its active beds:
     * - Any active Dirty bed -> Dirty
     * - All active beds Inspected -> Inspected
     * - Otherwise -> Clean
     * - No active beds -> leave unchanged
     */
    public function __invoke(Room $room, ?User $actor = null): void
    {
        $statuses = BedStatus::query()
            ->whereHas('bed', static fn ($q) => $q->where('room_id', $room->id)->active())
            ->pluck('status');

        if ($statuses->isEmpty()) {
            return;
        }

        $summary = match (true) {
            $statuses->contains(HousekeepingStatus::Dirty) => HousekeepingStatus::Dirty,
            $statuses->every(static fn (HousekeepingStatus $s): bool => $s === HousekeepingStatus::Inspected) => HousekeepingStatus::Inspected,
            default => HousekeepingStatus::Clean,
        };

        $roomStatus = RoomStatus::query()->where('room_id', $room->id)->lockForUpdate()->first();

        if ($roomStatus === null || $roomStatus->status === $summary) {
            return;
        }

        $roomStatus->forceFill([
            'status' => $summary,
            'last_changed_by' => $actor?->id,
            'last_changed_at' => now(),
        ])->save();
    }
}
