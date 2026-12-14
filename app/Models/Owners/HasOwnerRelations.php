<?php

declare(strict_types=1);

namespace App\Models\Owners;

use App\Models\Reservations\BookingSource;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The Owners module's relations on Property. They live here so Property stays small, and so scoped route bindings
 * (`{unitOwner}`, `{propertyCost}`, `{bookingSource}`) find an owner or source only inside the property of the URL.
 */
trait HasOwnerRelations
{
    /**
     * @return HasMany<UnitOwner, $this>
     */
    public function unitOwners(): HasMany
    {
        return $this->hasMany(UnitOwner::class);
    }

    /**
     * @return HasMany<PropertyCost, $this>
     */
    public function propertyCosts(): HasMany
    {
        return $this->hasMany(PropertyCost::class);
    }

    /**
     * @return HasMany<BookingSource, $this>
     */
    public function bookingSources(): HasMany
    {
        return $this->hasMany(BookingSource::class);
    }
}
