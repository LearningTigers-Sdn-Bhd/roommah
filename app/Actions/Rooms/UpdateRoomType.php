<?php

declare(strict_types=1);

namespace App\Actions\Rooms;

use App\Enums\Rooms\SellUnit;
use App\Events\Rooms\RoomTypeRateScopeChanged;
use App\Events\Rooms\RoomTypeStructureChanged;
use App\Exceptions\ActionRefused;
use App\Models\Rooms\RoomType;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class UpdateRoomType
{
    /**
     * Save changes to an active room type. The sell unit needs its feature; a type that
     * already sells beds keeps it. Once the type has any room, archived ones too, the sell
     * unit is locked. Writes no activity log when nothing changed.
     *
     * @param  array<string, mixed>  $attributes  Validated room type fields.
     */
    public function __invoke(User $actor, RoomType $roomType, array $attributes): bool
    {
        $sellUnitChanged = false;
        $structureChanged = false;

        try {
            $saved = DB::transaction(function () use ($actor, $roomType, $attributes, &$sellUnitChanged, &$structureChanged): bool {
                return $this->save($actor, $roomType, $attributes, $sellUnitChanged, $structureChanged);
            });
        } catch (QueryException $exception) {
            if ($exception->getCode() !== '23505') {
                throw $exception;
            }

            throw ValidationException::withMessages([
                'name' => __('Another active room type already uses this name. Use a different name.'),
            ]);
        }

        if ($sellUnitChanged) {
            RoomTypeRateScopeChanged::dispatch($roomType->refresh());
        }

        if ($structureChanged) {
            RoomTypeStructureChanged::dispatch($roomType->property_id);
        }

        return $saved;
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function save(User $actor, RoomType $roomType, array $attributes, bool &$sellUnitChanged, bool &$structureChanged): bool
    {
        $roomType = RoomType::query()->lockForUpdate()->findOrFail($roomType->id);
        $roomType->loadMissing('property');

        if ($roomType->archived_at !== null) {
            throw ActionRefused::because(
                __(':name is archived. Restore it before editing.', ['name' => $roomType->name]),
                'room_type_archived',
            );
        }

        $unit = $attributes['sell_unit'] ?? null;

        if ($unit !== null && $unit !== $roomType->sell_unit->value && $roomType->rooms()->exists()) {
            throw ActionRefused::because(
                __(':name already has rooms. Move them to another room type before you change what it sells.', ['name' => $roomType->name]),
                'sell_unit_locked',
            );
        }

        if (
            $unit === SellUnit::Bed->value
            && $roomType->sell_unit !== SellUnit::Bed
            && ! in_array(SellUnit::Bed, SellUnit::availableFor($roomType->property), true)
        ) {
            throw ActionRefused::because(
                __('Bed room types are not available yet. Sell this room type as a private room.'),
                'bed_room_types_disabled',
            );
        }

        $roomType->fill($attributes);
        $changes = $roomType->getDirty();

        if ($changes === []) {
            return false;
        }

        $sellUnitChanged = array_key_exists('sell_unit', $changes);
        $structureChanged = array_intersect(array_keys($changes), ['name', 'description', 'max_adults', 'max_children', 'base_occupancy', 'sell_unit']) !== [];
        $roomType->save();

        activity()
            ->performedOn($roomType)
            ->causedBy($actor)
            ->event('room_type.updated')
            ->withProperties(['property_id' => $roomType->property_id, 'changed' => array_keys($changes)])
            ->tap(fn ($activity) => $activity->property_id = $roomType->property_id)
            ->log('Room type updated');

        return true;
    }
}
