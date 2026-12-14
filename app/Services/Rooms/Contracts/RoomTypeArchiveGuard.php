<?php

declare(strict_types=1);

namespace App\Services\Rooms\Contracts;

use App\Models\Rooms\RoomType;

/**
 * Answers whether a room type is still on a channel manager. Owned by Rooms so the module never has to know about
 * channels; the channel manager binds its implementation.
 */
interface RoomTypeArchiveGuard
{
    /**
     * The refusal, or null when the room type can be archived.
     */
    public function roomTypeBlocker(RoomType $roomType): ?string;
}
