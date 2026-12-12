<?php

declare(strict_types=1);

namespace App\Services\Guests\Contracts;

use App\Models\Guests\Guest;

/**
 * Repoints reservation and folio guest references during MergeGuests without upward imports from Guests (Level 3).
 */
interface GuestMergeRepoint
{
    /**
     * @return array{reservations_moved: int, unit_guests_moved: int, unit_guest_duplicates_removed: int, folios_moved: int}
     */
    public function repoint(Guest $survivor, Guest $merged): array;
}
