<?php

declare(strict_types=1);

namespace App\Events\Rooms;

use App\Models\Rooms\RoomType;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Raised when a room type is created, restored, or changes sell unit so rate plan coverage can reconcile.
 */
final class RoomTypeRateScopeChanged
{
    use Dispatchable;

    public function __construct(
        public readonly RoomType $roomType,
    ) {}
}
