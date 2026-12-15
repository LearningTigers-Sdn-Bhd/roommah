<?php

declare(strict_types=1);

namespace App\Services\Packages;

use App\Actions\Packages\ReversePackageNights;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\Reservations\Contracts\StayExtraSync;
use Carbon\CarbonImmutable;

/**
 * Reverses a cancelled package stay's posted nights and fares. Tagged after the other syncs, so it runs last.
 */
final readonly class PackageStayExtraSync implements StayExtraSync
{
    public function __construct(private ReversePackageNights $reversePackages) {}

    public function partyChanged(User $actor, ReservationUnit $unit): void {}

    public function datesChanged(?User $actor, ReservationUnit $unit, CarbonImmutable $oldArrival, CarbonImmutable $oldDeparture): void {}

    public function cancelled(?User $actor, ReservationUnit $unit): void
    {
        ($this->reversePackages)($actor, $unit);
    }
}
