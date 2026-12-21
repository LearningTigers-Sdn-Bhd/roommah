<?php

declare(strict_types=1);

namespace App\Events\Housekeeping;

use App\Enums\Notifications\NotificationType;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Rooms were assigned to a housekeeper, or flagged for maintenance.
 */
final class HousekeepingRoomsFlagged implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    /**
     * @param  list<string>  $roomNumbers
     */
    public function __construct(
        public readonly int $propertyId,
        public readonly NotificationType $type,
        public readonly array $roomNumbers,
        public readonly int $actorId,
        public readonly ?int $assigneeId = null,
    ) {}
}
