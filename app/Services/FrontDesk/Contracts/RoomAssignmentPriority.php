<?php

declare(strict_types=1);

namespace App\Services\FrontDesk\Contracts;

interface RoomAssignmentPriority
{
    /** @return list<int> */
    public function preferredRoomIds(int $propertyId): array;
}
