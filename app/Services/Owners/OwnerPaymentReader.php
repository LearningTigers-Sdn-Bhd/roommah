<?php

declare(strict_types=1);

namespace App\Services\Owners;

use App\Models\Owners\OwnerPayment;
use App\Models\Owners\UnitOwner;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Reads payment entries. The newest entry of an owner and month is where the payment stands. No entry means Pending.
 */
final class OwnerPaymentReader
{
    /**
     * @return Collection<int, OwnerPayment> Newest first.
     */
    public function history(UnitOwner $owner, CarbonImmutable $month): Collection
    {
        return OwnerPayment::query()
            ->where('property_id', $owner->property_id)
            ->where('unit_owner_id', $owner->id)
            ->where('month', $month->startOfMonth()->toDateString())
            ->orderByDesc('id')
            ->get();
    }

    /**
     * The newest entry of every owner in the month, in one query.
     *
     * @return Collection<int, OwnerPayment> Indexed by owner ID.
     */
    public function latestForMonth(int $propertyId, CarbonImmutable $month): Collection
    {
        return OwnerPayment::query()
            ->where('property_id', $propertyId)
            ->where('month', $month->startOfMonth()->toDateString())
            ->orderByDesc('id')
            ->get()
            ->unique('unit_owner_id')
            ->keyBy('unit_owner_id');
    }
}
