<?php

declare(strict_types=1);

namespace App\Data\DoorLocks;

use App\Models\DoorLocks\DoorLock;
use App\Models\DoorLocks\DoorPasscode;
use Carbon\CarbonImmutable;

final readonly class StayPasscodeTarget
{
    public function __construct(
        public DoorLock $lock,
        public CarbonImmutable $checkedInAt,
        public CarbonImmutable $startsAt,
        public CarbonImmutable $endsAt,
    ) {}

    public function matches(DoorPasscode $pin): bool
    {
        return $pin->door_lock_id === $this->lock->id
            && $pin->checked_in_at->equalTo($this->checkedInAt)
            && $pin->valid_from->equalTo($this->startsAt)
            && $pin->valid_until->equalTo($this->endsAt);
    }
}
