<?php

declare(strict_types=1);

namespace App\Actions\Rooms;

use App\Events\Rooms\RoomInventoryChanged;
use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Models\Rooms\Room;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class ArchiveRoom
{
    public function __construct(private readonly EndOpenBlocksOnArchive $endOpenBlocks) {}

    /**
     * Hide a room from new work. Its beds are left alone and records keep pointing at it. Its
     * current and upcoming open blocks, those on its beds included, end so nothing subtracts
     * them; the room status stays as it is.
     */
    public function __invoke(Property $property, User $actor, Room $room): void
    {
        DB::transaction(function () use ($property, $actor, $room): void {
            $property = Property::query()->lockForUpdate()->findOrFail($property->id);

            $locked = Room::query()
                ->where('property_id', $property->id)
                ->lockForUpdate()
                ->findOrFail($room->id);

            if ($locked->archived_at !== null) {
                throw ActionRefused::because(
                    __('Room :number is already archived. Refresh the room list.', ['number' => $locked->number]),
                    'room_already_archived',
                );
            }

            $locked->forceFill(['archived_at' => now()])->save();

            $ended = ($this->endOpenBlocks)($property, $locked);

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('room.archived')
                ->withProperties(['property_id' => $property->id, 'number' => $locked->number, 'ended_blocks' => $ended])
                ->tap(fn ($activity) => $activity->property_id = $property->id)
                ->log('Room archived');

            $today = CarbonImmutable::today($property->settings->time_zone ?? config('app.timezone'));
            event(new RoomInventoryChanged($property->id, $today->toDateString(), $today->addDays(499)->toDateString(), $locked->room_type_id));
        });
    }
}
