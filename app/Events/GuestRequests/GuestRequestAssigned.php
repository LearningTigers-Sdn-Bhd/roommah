<?php

declare(strict_types=1);

namespace App\Events\GuestRequests;

use App\Models\GuestRequests\GuestRequest;
use App\Models\User;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

final class GuestRequestAssigned implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly GuestRequest $guestRequest,
        public readonly User $actor,
        public readonly User $assignee,
    ) {}
}
