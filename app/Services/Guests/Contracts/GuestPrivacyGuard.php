<?php

declare(strict_types=1);

namespace App\Services\Guests\Contracts;

use App\Models\Guests\Guest;

/**
 * Supplies occupancy and folio-balance guards to Guests (Level 3) without upward module dependencies.
 */
interface GuestPrivacyGuard
{
    public function isInHouse(Guest $guest): bool;

    public function hasOpenBalance(Guest $guest): bool;
}
