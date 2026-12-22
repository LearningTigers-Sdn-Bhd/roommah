<?php

declare(strict_types=1);

namespace App\Events\GuestRequests;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/** A guest sent a request from their stay page. */
final readonly class GuestRequestReceived implements ShouldDispatchAfterCommit
{
    public function __construct(public int $propertyId, public ?string $roomNumber) {}
}
