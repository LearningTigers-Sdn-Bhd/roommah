<?php

declare(strict_types=1);

namespace App\Actions\Rooms;

use App\Enums\Rooms\HousekeepingStatus;
use App\Events\Rooms\RoomInventoryChanged;
use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomGroup;
use App\Models\Rooms\RoomStatus;
use App\Models\Rooms\RoomType;
use App\Models\User;
use App\Services\Rooms\RoomNumberAvailability;
use App\Services\Rooms\RoomNumberGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

final class GenerateRooms
{
    public function __construct(
        private readonly RoomNumberAvailability $availability,
        private readonly LockRoomType $lockRoomType,
    ) {}

    /**
     * Create many rooms of one active room type in one go. All or nothing: when an active room
     * already uses a number, nothing is written and the taken numbers are named. A plan entry
     * with a group name goes into the group with that name, created when missing; entries
     * without one go into `$group`.
     *
     * @param  list<array{number: string, group: string|null}>  $plan
     * @return int The number of rooms created.
     */
    public function __invoke(Property $property, User $actor, RoomType $roomType, ?RoomGroup $group, array $plan): int
    {
        if (count($plan) > RoomNumberGenerator::MAX_ROOMS) {
            throw ActionRefused::because(
                __('That is :count rooms. Create at most :max at a time.', ['count' => count($plan), 'max' => RoomNumberGenerator::MAX_ROOMS]),
                'too_many_rooms',
            );
        }

        try {
            return DB::transaction(fn (): int => $this->create($property, $actor, $roomType, $group, $plan));
        } catch (QueryException $exception) {
            throw DuplicateRoomNumber::from($exception);
        }
    }

    /**
     * @param  list<array{number: string, group: string|null}>  $plan
     */
    private function create(Property $property, User $actor, RoomType $roomType, ?RoomGroup $group, array $plan): int
    {
        $property = Property::query()->lockForUpdate()->findOrFail($property->id);
        $type = ($this->lockRoomType)($roomType->id, $property->id);

        if ($type === null || $type->archived_at !== null) {
            throw ActionRefused::because(
                __('That room type is archived or not yours. Choose an active room type.'),
                'room_type_not_available',
            );
        }

        $numbers = array_column($plan, 'number');
        $conflicts = $this->availability->taken($property, $numbers);

        if ($conflicts !== []) {
            $listed = array_slice($conflicts, 0, 10);
            $more = count($conflicts) - count($listed);

            throw ActionRefused::because(
                __('No rooms created. These numbers are already used: :numbers.:more Remove them from the list and try again.', [
                    'numbers' => implode(', ', $listed),
                    'more' => $more > 0 ? ' '.__('And :count more.', ['count' => $more]) : '',
                ]),
                'room_number_taken',
            );
        }

        $groupIds = $this->groupIdsByName($property, $this->groupNames($plan));
        $position = (int) Room::query()->where('property_id', $property->id)->max('position');
        $now = now();
        $statusRows = [];

        foreach ($plan as $entry) {
            $room = new Room([
                'room_type_id' => $type->id,
                'room_group_id' => $entry['group'] !== null ? $groupIds[mb_strtolower($entry['group'])] : $group?->id,
                'number' => $entry['number'],
                'position' => ++$position,
            ]);
            $room->property_id = $property->id;
            $room->save();

            $statusRows[] = [
                'room_id' => $room->id,
                'status' => HousekeepingStatus::Clean->value,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        RoomStatus::query()->insert($statusRows);

        activity()
            ->performedOn($type)
            ->causedBy($actor)
            ->event('room.generated')
            ->withProperties([
                'property_id' => $property->id,
                'room_type_id' => $type->id,
                'count' => count($plan),
                'first' => $numbers[0] ?? null,
                'last' => $numbers[count($numbers) - 1] ?? null,
            ])
            ->tap(static fn ($activity) => $activity->property_id = $property->id)
            ->log('Rooms generated');

        $today = CarbonImmutable::today($property->settings->time_zone ?? config('app.timezone'));
        event(new RoomInventoryChanged($property->id, $today->toDateString(), $today->addDays(499)->toDateString(), $type->id));

        return count($plan);
    }

    /**
     * @param  list<array{number: string, group: string|null}>  $plan
     * @return list<string>
     */
    private function groupNames(array $plan): array
    {
        $names = [];

        foreach ($plan as $entry) {
            if ($entry['group'] !== null && $entry['group'] !== '') {
                $names[mb_strtolower($entry['group'])] = $entry['group'];
            }
        }

        return array_values($names);
    }

    /**
     * Find or create one room group per name. Returns group ids keyed by lower-case name.
     *
     * @param  list<string>  $names
     * @return array<string, int>
     */
    private function groupIdsByName(Property $property, array $names): array
    {
        $ids = [];
        $position = (int) RoomGroup::query()->where('property_id', $property->id)->max('position');

        foreach ($names as $name) {
            $existing = RoomGroup::query()
                ->where('property_id', $property->id)
                ->whereRaw('lower(name) = ?', [mb_strtolower($name)])
                ->first();

            if ($existing === null) {
                $existing = new RoomGroup(['name' => $name, 'position' => ++$position]);
                $existing->property_id = $property->id;
                $existing->save();
            }

            $ids[mb_strtolower($name)] = $existing->id;
        }

        return $ids;
    }
}
