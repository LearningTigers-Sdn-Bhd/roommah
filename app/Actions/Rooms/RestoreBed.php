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

final class RestoreBed
{
    /**
     * Bring an archived bed back at the end of its room's list. Refused while the room is archived
     * or an active bed in the room uses the label.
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

            if ($bed->archived_at === null) {
                throw ActionRefused::because(
                    __('Bed :label is already active.', ['label' => $bed->label]),
                    'bed_already_active',
                );
            }

            if ($locked->archived_at !== null) {
                throw ActionRefused::because(
                    __('Room :number is archived. Restore it before restoring a bed.', ['number' => $locked->number]),
                    'room_archived',
                );
            }

            $labelTaken = Bed::query()
                ->where('room_id', $locked->id)
                ->active()
                ->whereRaw('lower(label) = ?', [mb_strtolower($bed->label)])
                ->exists();

            if ($labelTaken) {
                throw ActionRefused::because(
                    __('Bed :label cannot be restored. Another active bed in the room uses the same label.', ['label' => $bed->label]),
                    'bed_label_taken',
                );
            }

            $bed->forceFill([
                'archived_at' => null,
                'position' => ((int) Bed::query()->where('room_id', $locked->id)->max('position')) + 1,
            ])->save();

            activity()
                ->performedOn($bed)
                ->causedBy($actor)
                ->event('bed.restored')
                ->withProperties(['property_id' => $property->id, 'room_id' => $locked->id, 'label' => $bed->label])
                ->tap(static fn ($activity) => $activity->property_id = $property->id)
                ->log('Bed restored');

            $today = CarbonImmutable::today($property->settings->time_zone ?? config('app.timezone'));
            event(new RoomInventoryChanged($property->id, $today->toDateString(), $today->addDays(499)->toDateString(), $locked->room_type_id));
        });
    }
}
