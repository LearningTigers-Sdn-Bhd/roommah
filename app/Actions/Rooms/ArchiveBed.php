<?php

declare(strict_types=1);

namespace App\Actions\Rooms;

use App\Events\Rooms\RoomInventoryChanged;
use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Models\Rooms\Bed;
use App\Models\Rooms\Room;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class ArchiveBed
{
    public function __construct(private readonly EndOpenBlocksOnArchive $endOpenBlocks) {}

    /**
     * Hide a bed from new work. Its label becomes free and records keep pointing at it. Its
     * current and upcoming open blocks end; the room status stays as it is.
     */
    public function __invoke(Property $property, User $actor, Room $room, Bed $bed): void
    {
        DB::transaction(function () use ($property, $actor, $room, $bed): void {
            $property = Property::query()->lockForUpdate()->findOrFail($property->id);

            $locked = Room::query()
                ->where('property_id', $property->id)
                ->lockForUpdate()
                ->findOrFail($room->id);

            $bed = Bed::query()
                ->where('room_id', $locked->id)
                ->lockForUpdate()
                ->findOrFail($bed->id);

            if ($bed->archived_at !== null) {
                throw ActionRefused::because(
                    __('Bed :label is already archived. Refresh the bed list.', ['label' => $bed->label]),
                    'bed_already_archived',
                );
            }

            $bed->forceFill(['archived_at' => now()])->save();

            $ended = ($this->endOpenBlocks)($property, $locked, $bed);

            activity()
                ->performedOn($bed)
                ->causedBy($actor)
                ->event('bed.archived')
                ->withProperties(['property_id' => $property->id, 'room_id' => $locked->id, 'label' => $bed->label, 'ended_blocks' => $ended])
                ->tap(static fn ($activity) => $activity->property_id = $property->id)
                ->log('Bed archived');

            $today = CarbonImmutable::today($property->settings->time_zone ?? config('app.timezone'));
            event(new RoomInventoryChanged($property->id, $today->toDateString(), $today->addDays(499)->toDateString(), $locked->room_type_id));
        });
    }
}
