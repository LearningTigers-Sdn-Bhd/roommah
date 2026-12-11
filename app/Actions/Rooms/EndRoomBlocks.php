<?php

declare(strict_types=1);

namespace App\Actions\Rooms;

use App\Data\Rooms\RoomBulkResultData;
use App\Enums\Rooms\HousekeepingStatus;
use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Models\Rooms\RoomBlock;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

final class EndRoomBlocks
{
    public function __construct(private readonly EndRoomBlock $endRoomBlock) {}

    /**
     * End several blocks that are running today. Each block is its own transaction. One status
     * is applied to every whole-room block, as when one block ends.
     *
     * @param  Collection<int, RoomBlock>  $blocks
     */
    public function __invoke(Property $property, User $actor, Collection $blocks, ?HousekeepingStatus $status): RoomBulkResultData
    {
        $done = 0;
        $refused = [];

        foreach ($blocks as $block) {
            try {
                ($this->endRoomBlock)($property, $actor, $block, $status);
                $done++;
            } catch (ActionRefused $exception) {
                $refused[] = RoomBlockBulkMessage::for($block).': '.$exception->getMessage();
            }
        }

        return new RoomBulkResultData($done, $refused);
    }
}
