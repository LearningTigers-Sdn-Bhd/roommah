<?php

declare(strict_types=1);

namespace App\Actions\Rooms;

use App\Data\Rooms\RoomBulkResultData;
use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Models\Rooms\Room;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

final class CreateRoomBlocks
{
    public function __construct(private readonly CreateRoomBlock $createRoomBlock) {}

    /**
     * Block several whole rooms for the same nights. Each room is its own transaction, so a
     * refused room does not stop the others.
     *
     * @param  Collection<int, Room>  $rooms
     * @param  array<string, mixed>  $attributes
     */
    public function __invoke(Property $property, User $actor, Collection $rooms, array $attributes): RoomBulkResultData
    {
        $done = 0;
        $refused = [];

        foreach ($rooms as $room) {
            try {
                ($this->createRoomBlock)($property, $actor, $room, null, $attributes);
                $done++;
            } catch (ActionRefused $exception) {
                $refused[] = $exception->getMessage();
            }
        }

        return new RoomBulkResultData($done, $refused);
    }
}
