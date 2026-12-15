<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Actions\Packages\ReversePackageNights;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use App\Services\Reservations\Contracts\StayExtraSync;
use Carbon\CarbonImmutable;
use Illuminate\Container\Attributes\Tag;

/**
 * Calls every module that tagged a `StayExtraSync` as `stay-extras`. With none tagged it does nothing.
 */
final class StayExtras
{
    /**
     * @param  iterable<StayExtraSync>  $syncs
     */
    public function __construct(#[Tag('stay-extras')] private readonly iterable $syncs, private readonly ReversePackageNights $reversePackages) {}

    public function partyChanged(User $actor, ReservationUnit $unit): void
    {
        foreach ($this->syncs as $sync) {
            $sync->partyChanged($actor, $unit);
        }
    }

    public function datesChanged(?User $actor, ReservationUnit $unit, CarbonImmutable $oldArrival, CarbonImmutable $oldDeparture): void
    {
        foreach ($this->syncs as $sync) {
            $sync->datesChanged($actor, $unit, $oldArrival, $oldDeparture);
        }
    }

    public function cancelled(?User $actor, ReservationUnit $unit): void
    {
        foreach ($this->syncs as $sync) {
            $sync->cancelled($actor, $unit);
        }
        ($this->reversePackages)($actor, $unit);
    }
}
