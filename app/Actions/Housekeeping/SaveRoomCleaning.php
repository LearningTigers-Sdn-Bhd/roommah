<?php

declare(strict_types=1);

namespace App\Actions\Housekeeping;

use App\Enums\Housekeeping\HousekeepingRefusal;
use App\Enums\Rooms\HousekeepingStatus;
use App\Models\Housekeeping\RoomCleaning;
use App\Models\Platform\Activity;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomStatus;
use App\Models\User;
use App\Services\Housekeeping\HousekeepingDate;
use App\Services\Housekeeping\HousekeepingStaff;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class SaveRoomCleaning
{
    public function __construct(
        private UpdateHousekeepingRoomStatus $updateRoomStatus,
        private HousekeepingStaff $staff,
        private HousekeepingDate $housekeepingDate,
    ) {}

    public function __invoke(
        User $actor,
        Room $room,
        User $housekeeper,
        CarbonImmutable $startedAt,
        ?CarbonImmutable $finishedAt,
        ?RoomCleaning $existing = null,
    ): ?HousekeepingRefusal {
        if ($finishedAt !== null && $finishedAt->lt($startedAt)) {
            return HousekeepingRefusal::InvalidCleaningTimes;
        }

        $room->loadMissing('property');

        return DB::transaction(function () use ($actor, $room, $housekeeper, $startedAt, $finishedAt, $existing): ?HousekeepingRefusal {
            $refusal = $this->staff->refusalFor($room->property, $housekeeper);
            if ($refusal !== null) {
                return $refusal;
            }
            $roomStatus = RoomStatus::query()->where('room_id', $room->id)->lockForUpdate()->firstOrFail();

            if ($finishedAt === null) {
                $otherOpen = RoomCleaning::query()
                    ->where('room_id', $room->id)
                    ->whereNull('finished_at')
                    ->when($existing !== null, static fn ($q) => $q->whereKeyNot($existing->id))
                    ->exists();

                if ($otherOpen) {
                    return HousekeepingRefusal::CleaningInProgress;
                }
            }

            $overlaps = RoomCleaning::query()
                ->where('room_id', $room->id)
                ->when($existing !== null, static fn ($q) => $q->whereKeyNot($existing->id))
                ->where(static function ($q) use ($startedAt, $finishedAt): void {
                    $q->where(static function ($inner) use ($startedAt, $finishedAt): void {
                        if ($finishedAt === null) {
                            $inner->whereNull('finished_at')->orWhere('finished_at', '>', $startedAt);
                        } else {
                            $inner->where('started_at', '<', $finishedAt)
                                ->where(static fn ($end) => $end->whereNull('finished_at')->orWhere('finished_at', '>', $startedAt));
                        }
                    });
                })
                ->exists();

            if ($overlaps) {
                return HousekeepingRefusal::OverlappingCleaning;
            }

            $wasOpen = true;
            if ($existing !== null) {
                $locked = RoomCleaning::query()
                    ->where('property_id', $room->property_id)
                    ->where('room_id', $room->id)
                    ->lockForUpdate()
                    ->findOrFail($existing->id);

                $wasOpen = $locked->finished_at === null;
                $locked->forceFill([
                    'housekeeper_id' => $housekeeper->id,
                    'started_at' => $startedAt,
                    'finished_at' => $finishedAt,
                    'updated_by' => $actor->id,
                ])->save();

                $record = $locked;
                $event = 'room_cleaning.updated';
            } else {
                $record = new RoomCleaning([
                    'date' => $this->housekeepingDate->for($room->property)->toDateString(),
                    'housekeeper_id' => $housekeeper->id,
                    'started_at' => $startedAt,
                    'finished_at' => $finishedAt,
                    'created_by' => $actor->id,
                ]);
                $record->property_id = $room->property_id;
                $record->room_id = $room->id;
                $record->save();
                $event = 'room_cleaning.created';
            }

            if ($wasOpen && $finishedAt !== null && $roomStatus->status === HousekeepingStatus::Dirty) {
                ($this->updateRoomStatus)($actor, $room, HousekeepingStatus::Clean);
            }

            activity()
                ->performedOn($record)
                ->causedBy($actor)
                ->event($event)
                ->withProperties(['room_id' => $room->id, 'housekeeper_id' => $housekeeper->id])
                ->tap(static function (Activity $activity) use ($room): void {
                    $activity->property_id = $room->property_id;
                })
                ->log('Room cleaning record saved');

            return null;
        });
    }
}
