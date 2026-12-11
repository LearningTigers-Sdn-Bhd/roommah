<?php

declare(strict_types=1);

namespace App\Actions\Rooms;

use App\Models\Property\Property;
use App\Models\Rooms\Bed;
use App\Models\Rooms\Room;
use App\Services\BusinessDates\PropertyBusinessDate;
use Illuminate\Support\Collection;

final class EndOpenBlocksOnArchive
{
    public function __construct(private readonly PropertyBusinessDate $businessDate) {}

    /**
     * End the current and upcoming open blocks of a room, or of one bed, when its unit is
     * archived. Past blocks keep their dates and their `completed_at`. The caller holds the
     * property and room (and bed) locks.
     */
    public function __invoke(Property $property, Room $room, ?Bed $bed = null): int
    {
        $today = $this->businessDate->date($property);

        $query = $property->roomBlocks()
            ->where('room_id', $room->id)
            ->currentOrUpcoming($today)
            ->when($bed !== null, static fn ($query) => $query->where('bed_id', $bed->id));

        /** @var Collection<int, int> $ids */
        $ids = (clone $query)->orderBy('id')
            ->lockForUpdate()
            ->pluck('id');

        if ($ids->isEmpty()) {
            return 0;
        }

        $query->whereIn('id', $ids->all())->update(['completed_at' => now()]);

        return $ids->count();
    }
}
