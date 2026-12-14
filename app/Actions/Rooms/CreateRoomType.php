<?php

declare(strict_types=1);

namespace App\Actions\Rooms;

use App\Enums\Rooms\SellUnit;
use App\Events\Rooms\RoomTypeRateScopeChanged;
use App\Events\Rooms\RoomTypeStructureChanged;
use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Models\Rooms\RoomType;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CreateRoomType
{
    /**
     * Add a room type at the end of the list.
     *
     * @param  array<string, mixed>  $attributes  Validated room type fields.
     */
    public function __invoke(Property $property, User $actor, array $attributes): RoomType
    {
        $unit = $attributes['sell_unit'] ?? null;

        if ($unit === SellUnit::Bed->value && ! in_array(SellUnit::Bed, SellUnit::availableFor($property), true)) {
            throw ActionRefused::because(
                __('Bed room types are not available yet. Sell this room type as a private room.'),
                'bed_room_types_disabled',
            );
        }

        try {
            $roomType = DB::transaction(function () use ($property, $actor, $attributes): RoomType {
                $property = Property::query()->lockForUpdate()->findOrFail($property->id);

                $roomType = new RoomType($attributes);
                $roomType->property_id = $property->id;
                $roomType->position = ((int) RoomType::query()
                    ->where('property_id', $property->id)
                    ->max('position')) + 1;
                $roomType->save();

                activity()
                    ->performedOn($roomType)
                    ->causedBy($actor)
                    ->event('room_type.created')
                    ->withProperties(['property_id' => $property->id, 'name' => $roomType->name])
                    ->tap(fn ($activity) => $activity->property_id = $property->id)
                    ->log('Room type created');

                return $roomType;
            });
        } catch (QueryException $exception) {
            throw $this->duplicateName($exception);
        }

        RoomTypeRateScopeChanged::dispatch($roomType);
        RoomTypeStructureChanged::dispatch($roomType->property_id);

        return $roomType;
    }

    private function duplicateName(QueryException $exception): QueryException|ValidationException
    {
        if ($exception->getCode() !== '23505') {
            return $exception;
        }

        return ValidationException::withMessages([
            'name' => __('Another active room type already uses this name. Use a different name.'),
        ]);
    }
}
