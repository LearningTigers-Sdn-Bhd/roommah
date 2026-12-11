<?php

declare(strict_types=1);

namespace App\Actions\Rooms;

use App\Data\Rooms\RoomBulkResultData;
use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Models\Rooms\RoomBlock;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

final class CancelRoomBlocks
{
    public function __construct(private readonly CancelRoomBlock $cancelRoomBlock) {}

    /**
     * Cancel several blocks that have not started. Each block is its own transaction.
     *
     * @param  Collection<int, RoomBlock>  $blocks
     */
    public function __invoke(Property $property, User $actor, Collection $blocks): RoomBulkResultData
    {
        $done = 0;
        $refused = [];

        foreach ($blocks as $block) {
            try {
                ($this->cancelRoomBlock)($property, $actor, $block);
                $done++;
            } catch (ActionRefused $exception) {
                $refused[] = RoomBlockBulkMessage::for($block).': '.$exception->getMessage();
            }
        }

        return new RoomBulkResultData($done, $refused);
    }
}
