<?php

declare(strict_types=1);

namespace App\Actions\Rooms;

use App\Events\Rooms\RoomTypeRateScopeChanged;
use App\Events\Rooms\RoomTypeStructureChanged;
use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Models\Rooms\RoomType;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

final class RestoreRoomType
{
    /**
     * Bring an archived room type back at the end of the list.
     */
    public function __invoke(Property $property, User $actor, RoomType $roomType): void
    {
        try {
            DB::transaction(function () use ($property, $actor, $roomType): void {
                $property = Property::query()->lockForUpdate()->findOrFail($property->id);
                $locked = RoomType::query()
                    ->where('property_id', $property->id)
                    ->lockForUpdate()
                    ->findOrFail($roomType->id);

                if ($locked->archived_at === null) {
                    throw ActionRefused::because(
                        __(':name is already active.', ['name' => $locked->name]),
                        'room_type_already_active',
                    );
                }

                if (RoomType::query()
                    ->where('property_id', $property->id)
                    ->active()
                    ->whereRaw('lower(name) = ?', [mb_strtolower($locked->name)])
                    ->exists()) {
                    throw ActionRefused::because(
                        __('Another active room type uses the name :name. Rename that room type first.', ['name' => $locked->name]),
                        'room_type_name_taken',
                    );
                }

                $locked->forceFill([
                    'archived_at' => null,
                    'position' => ((int) RoomType::query()
                        ->where('property_id', $property->id)
                        ->max('position')) + 1,
                ])->save();

                activity()
                    ->performedOn($locked)
                    ->causedBy($actor)
                    ->event('room_type.restored')
                    ->withProperties(['property_id' => $property->id, 'name' => $locked->name])
                    ->tap(fn ($activity) => $activity->property_id = $property->id)
                    ->log('Room type restored');
            });
        } catch (QueryException $exception) {
            if ($exception->getCode() !== '23505') {
                throw $exception;
            }

            throw ActionRefused::because(
                __('Another active room type uses this name. Rename that room type first.'),
                'room_type_name_taken',
            );
        }

        RoomTypeRateScopeChanged::dispatch($roomType->refresh());
        RoomTypeStructureChanged::dispatch($property->id);
    }
}
