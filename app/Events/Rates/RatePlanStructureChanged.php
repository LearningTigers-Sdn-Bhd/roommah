<?php

declare(strict_types=1);

namespace App\Events\Rates;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Raised when a rate plan is created, restored, linked/unlinked, derived, or changes a field shown on channel managers.
 */
final readonly class RatePlanStructureChanged
{
    use Dispatchable;

    public function __construct(public int $propertyId) {}
}
