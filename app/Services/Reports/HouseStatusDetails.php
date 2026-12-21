<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Data\Reports\ReportFilters;
use App\Models\Property\Property;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomType;
use App\Services\Housekeeping\HousekeepingDate;
use App\Services\Housekeeping\RoomCleanings;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

/** What a tile says about its room: print label, remark, assignee, cleaning times and the items to set up. */
final class HouseStatusDetails
{
    public function __construct(
        private HousekeepingItemsReport $items,
        private HousekeepingDate $businessDate,
        public readonly RoomCleanings $cleanings,
    ) {}

    /** @return Collection<int, Room> Rooms of the property by id. */
    public function rooms(Property $property): Collection
    {
        return Room::query()->where('property_id', $property->id)->with(['roomType', 'status'])->get()->keyBy('id');
    }

    /**
     * Items in each room on the date, upper case (EXTRA BED), by unit id.
     *
     * @return array<int, list<string>>
     */
    public function itemsByUnit(Property $property, string $date): array
    {
        $items = [];

        foreach ($this->items->rows($property, new ReportFilters(from: $date, to: $date)) as $row) {
            if ($row->values()['action'] !== __('Remove')) {
                $items[(int) explode(':', (string) $row->key)[0]][] = mb_strtoupper((string) $row->values()['item']);
            }
        }

        return $items;
    }

    /**
     * Priority and maintenance are current flags, not snapshots of other dates.
     *
     * @param  Collection<int, Room>  $rooms
     * @return array<int, list<string>>
     */
    public function warnings(Property $property, Collection $rooms, string $date): array
    {
        $current = $this->businessDate->for($property)->toDateString() === $date;
        $warnings = [];
        foreach ($rooms as $room) {
            $status = $room->status;
            $warnings[$room->id] = array_values(array_filter([
                $status?->do_not_disturb_on?->toDateString() === $date ? 'dnd' : null,
                $current && $status?->is_priority ? 'priority' : null,
                $current && $status?->needs_maintenance ? 'maintenance' : null,
            ]));
        }

        return $warnings;
    }

    /** The room's or type's print label, else the initials of the type ("Deluxe Super King" gives DSK). */
    public function label(?Room $room, RoomType $type): string
    {
        return $room->print_label ?? $type->print_label ?? Str::of($type->name)
            ->split('/[\s-]+/')
            ->reject(static fn (string $word): bool => $word === '' || mb_strtolower($word) === 'room')
            ->map(static fn (string $word): string => mb_strtoupper(mb_substr($word, 0, 1)))
            ->implode('');
    }
}
