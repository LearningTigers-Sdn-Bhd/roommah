<?php

declare(strict_types=1);

namespace App\Actions\Rooms;

use App\Events\Rooms\RoomInventoryChanged;
use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Models\Rooms\Room;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

final class RestoreRoom
{
    /**
     * Bring an archived room back at the end of the list.
     */
    public function __invoke(Property $property, User $actor, Room $room): void
    {
        try {
            DB::transaction(function () use ($property, $actor, $room): void {
                $property = Property::query()->lockForUpdate()->findOrFail($property->id);

                $locked = Room::query()
                    ->where('property_id', $property->id)
                    ->lockForUpdate()
                    ->findOrFail($room->id);

                if ($locked->archived_at === null) {
                    throw ActionRefused::because(
                        __('Room :number is already active.', ['number' => $locked->number]),
                        'room_already_active',
                    );
                }

                if (Room::query()
                    ->where('property_id', $property->id)
                    ->active()
                    ->whereRaw('lower(number) = ?', [mb_strtolower($locked->number)])
                    ->exists()) {
                    throw ActionRefused::because(
                        __('Room :number cannot be restored. Another active room uses the same number.', ['number' => $locked->number]),
                        'room_number_taken',
                    );
                }

                $locked->forceFill([
                    'archived_at' => null,
                    'position' => ((int) Room::query()->where('property_id', $property->id)->max('position')) + 1,
                ])->save();

                activity()
                    ->performedOn($locked)
                    ->causedBy($actor)
                    ->event('room.restored')
                    ->withProperties(['property_id' => $property->id, 'number' => $locked->number])
                    ->tap(fn ($activity) => $activity->property_id = $property->id)
                    ->log('Room restored');

                $today = CarbonImmutable::today($property->settings->time_zone ?? config('app.timezone'));
                event(new RoomInventoryChanged($property->id, $today->toDateString(), $today->addDays(499)->toDateString(), $locked->room_type_id));
            });
        } catch (QueryException $exception) {
            throw DuplicateRoomNumber::from($exception);
        }
    }
}
