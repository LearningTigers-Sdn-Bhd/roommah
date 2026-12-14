<?php

declare(strict_types=1);

namespace App\Actions\Rooms;

use App\Enums\Rooms\HousekeepingStatus;
use App\Enums\Rooms\SellUnit;
use App\Events\Rooms\RoomInventoryChanged;
use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Models\Rooms\Bed;
use App\Models\Rooms\BedStatus;
use App\Models\Rooms\Room;
use App\Models\User;
use App\Services\Rooms\BedLabelGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

final class GenerateBeds
{
    public function __construct(private readonly BedLabelGenerator $labels) {}

    /**
     * Add `$count` beds to each active dorm room in `$roomIds`. The prefix defaults to the room's
     * letter, its place among the property's active dorm rooms, so a picked room keeps its letter
     * whichever rooms are picked. Numbers continue after the room's highest active label with the
     * same prefix. Rooms that are not active dorm rooms are skipped.
     *
     * @param  list<int>  $roomIds
     * @return int The number of beds created.
     */
    public function __invoke(Property $property, User $actor, array $roomIds, int $count, ?string $prefix = null): int
    {
        if ($count < 1 || $count > BedLabelGenerator::MAX_BEDS) {
            throw ActionRefused::because(
                __('Add between 1 and :max beds per room.', ['max' => BedLabelGenerator::MAX_BEDS]),
                'bed_count_invalid',
            );
        }

        try {
            return DB::transaction(fn (): int => $this->create($property, $actor, $roomIds, $count, $prefix));
        } catch (QueryException $exception) {
            throw DuplicateBedLabel::from($exception);
        }
    }

    /**
     * @param  list<int>  $roomIds
     */
    private function create(Property $property, User $actor, array $roomIds, int $count, ?string $prefix): int
    {
        $property = Property::query()->lockForUpdate()->findOrFail($property->id);

        $dormRooms = Room::query()
            ->where('property_id', $property->id)
            ->active()
            ->whereHas('roomType', static fn ($query) => $query->where('sell_unit', SellUnit::Bed->value))
            ->ordered()
            ->get();

        /** @var list<int> $targetIds */
        $targetIds = array_values($dormRooms->whereIn('id', $roomIds)->pluck('id')->map(intval(...))->all());

        if ($targetIds === []) {
            return 0;
        }

        Room::query()
            ->whereIn('id', $targetIds)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $letters = [];

        foreach ($dormRooms->values() as $index => $room) {
            $letters[$room->id] = $this->labels->letter($index);
        }

        $existing = Bed::query()->whereIn('room_id', $targetIds)->get()->groupBy('room_id');
        $now = now();
        $rows = [];

        foreach ($dormRooms->whereIn('id', $targetIds) as $room) {
            $beds = $existing->get($room->id) ?? new Collection;
            $roomPrefix = $prefix ?? $letters[$room->id];
            $start = $this->labels->nextNumber($roomPrefix, $beds->whereNull('archived_at')->pluck('label'));
            $position = (int) $beds->max('position');

            foreach ($this->labels->labels($roomPrefix, $count, $start) as $label) {
                if (mb_strlen($label) > 30) {
                    throw ActionRefused::because(
                        __('Bed :label is longer than 30 characters. Use a shorter prefix.', ['label' => $label]),
                        'bed_label_too_long',
                    );
                }

                $rows[] = [
                    'room_id' => $room->id,
                    'label' => $label,
                    'position' => ++$position,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        // A run can add thousands of beds while the property is locked, so insert in batches.
        foreach (array_chunk($rows, 1000) as $chunk) {
            Bed::query()->insert($chunk);
        }

        $this->createStatuses($targetIds);

        $created = count($rows);

        activity()
            ->performedOn($property)
            ->causedBy($actor)
            ->event('bed.generated')
            ->withProperties([
                'property_id' => $property->id,
                'room_ids' => $targetIds,
                'count_per_room' => $count,
                'prefix' => $prefix,
                'created' => $created,
            ])
            ->tap(static fn ($activity) => $activity->property_id = $property->id)
            ->log('Beds added');

        $today = CarbonImmutable::today($property->settings->time_zone ?? config('app.timezone'));
        $lastNight = $today->addDays(499)->toDateString();

        foreach ($dormRooms->whereIn('id', $targetIds)->pluck('room_type_id')->unique() as $roomTypeId) {
            event(new RoomInventoryChanged($property->id, $today->toDateString(), $lastNight, (int) $roomTypeId));
        }

        return $created;
    }

    /**
     * Give each new bed its Clean status row. The beds were just inserted, so the rows without
     * a status in these rooms are exactly the new ones. One query, then batched inserts.
     *
     * @param  list<int>  $roomIds
     */
    private function createStatuses(array $roomIds): void
    {
        $ids = Bed::query()
            ->whereIn('room_id', $roomIds)
            ->whereDoesntHave('status')
            ->pluck('id');

        if ($ids->isEmpty()) {
            return;
        }

        $now = now();
        $rows = $ids->map(static fn (int $id): array => [
            'bed_id' => $id,
            'status' => HousekeepingStatus::Clean->value,
            'created_at' => $now,
            'updated_at' => $now,
        ])->all();

        foreach (array_chunk($rows, 1000) as $chunk) {
            BedStatus::query()->insert($chunk);
        }
    }
}
