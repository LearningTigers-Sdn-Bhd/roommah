<?php

declare(strict_types=1);

namespace App\Actions\Rooms;

use App\Data\Rooms\RoomBulkResultData;
use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Models\Rooms\Room;
use App\Models\User;
use Illuminate\Support\Collection;

final class ArchiveRooms
{
    public function __construct(private readonly ArchiveRoom $archiveRoom) {}

    /**
     * Archive each room through ArchiveRoom, with the same rules as a single archive. A room
     * already archived is listed and the others still archive.
     *
     * @param  Collection<int, Room>  $rooms
     */
    public function __invoke(Property $property, User $actor, Collection $rooms): RoomBulkResultData
    {
        $done = 0;
        $refused = [];

        foreach ($rooms as $room) {
            try {
                ($this->archiveRoom)($property, $actor, $room);
                $done++;
            } catch (ActionRefused $exception) {
                $refused[] = $exception->getMessage();
            }
        }

        return new RoomBulkResultData($done, $refused);
    }
}
