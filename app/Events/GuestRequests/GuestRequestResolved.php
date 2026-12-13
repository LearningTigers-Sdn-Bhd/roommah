<?php

declare(strict_types=1);

namespace App\Events\GuestRequests;

use App\Models\GuestRequests\GuestRequest;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

final class GuestRequestResolved implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly GuestRequest $guestRequest,
    ) {}
}
