<?php

declare(strict_types=1);

namespace App\Services\Guests\Contracts;

use App\Data\Guests\GuestStayData;
use App\Models\Guests\Guest;
use App\Models\Property\Property;
use Illuminate\Database\Query\Builder;

/**
 * A guest's stays and the figures from them, calculated on each request. Reservations implements it, so Guests does not
 * import upwards. A stay is a unit the guest occupies that is checked in or checked out.
 */
interface GuestStayHistory
{
    /** @return list<GuestStayData> newest arrival first */
    public function stays(Guest $guest): array;

    /**
     * One row per guest with stays: guest_id, stays, spend, last_visit, latest_departure and in_house.
     */
    public function figures(Property $property): Builder;

    /** A query of the guest ids with a stay from the booking source. */
    public function guestIdsWithSource(Property $property, int $bookingSourceId): Builder;

    /**
     * @param  list<int>  $guestIds
     * @return array<int, string> the source of each guest's latest stay
     */
    public function latestSources(Property $property, array $guestIds): array;

    /** @return list<array{value: string, label: string}> */
    public function sourceOptions(Property $property): array;
}
