<?php

declare(strict_types=1);

namespace App\Events\Rooms;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Raised when a room type is created, restored, or changes a field shown on channel managers.
 */
final readonly class RoomTypeStructureChanged
{
    use Dispatchable;

    public function __construct(public int $propertyId) {}
}
