<?php

declare(strict_types=1);

namespace App\Services\Housekeeping;

use App\Enums\Housekeeping\HousekeepingRefusal;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Staff\ActivePropertyStaff;

final class HousekeepingStaff
{
    public function __construct(private readonly ActivePropertyStaff $staff) {}

    public function refusalFor(Property $property, User $candidate): ?HousekeepingRefusal
    {
        if ($candidate->deactivated_at !== null) {
            return HousekeepingRefusal::InactiveHousekeeper;
        }

        // Keep both membership and account active until the write commits.
        return $this->staff->query($property->id)->whereKey($candidate->id)->select('users.id')->sharedLock()->toBase()->first() === null
            ? HousekeepingRefusal::ForeignHousekeeper
            : null;
    }
}
