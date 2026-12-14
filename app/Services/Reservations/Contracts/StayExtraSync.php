<?php

declare(strict_types=1);

namespace App\Services\Reservations\Contracts;

use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Keeps what a stay carries (transport legs, activities, charges) in step when the stay changes. Owned by
 * Reservations so the hotel extras modules plug in without Reservations knowing them. Every method runs inside the
 * stay change's transaction, so the stay and its extras change together or not at all.
 */
interface StayExtraSync
{
    /**
     * The guests of the unit changed. Per guest charges must follow.
     */
    public function partyChanged(User $actor, ReservationUnit $unit): void;

    public function datesChanged(?User $actor, ReservationUnit $unit, CarbonImmutable $oldArrival, CarbonImmutable $oldDeparture): void;

    public function cancelled(?User $actor, ReservationUnit $unit): void;
}
