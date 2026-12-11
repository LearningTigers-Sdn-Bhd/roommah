<?php

declare(strict_types=1);

namespace App\Events\Staff;

use App\Models\Property\Property;
use App\Models\Staff\Role;
use App\Models\User;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

final class StaffInvitationAccepted implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly Property $property,
        public readonly User $user,
        public readonly Role $role,
    ) {}
}
