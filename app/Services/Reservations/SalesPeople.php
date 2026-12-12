<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Models\Property\Property;
use App\Models\Staff\PropertyMembership;

/**
 * Active staff users of a property who can be assigned as a reservation's sales person.
 */
final class SalesPeople
{
    public function isAvailable(Property $property, int $userId): bool
    {
        return PropertyMembership::query()
            ->where('property_id', $property->id)
            ->active()
            ->where('user_id', $userId)
            ->exists();
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    public function options(Property $property): array
    {
        return array_values(PropertyMembership::query()
            ->where('property_id', $property->id)
            ->active()
            ->with('user:id,name')
            ->get()
            ->sortBy(static fn (PropertyMembership $membership): string => strtolower($membership->user->name))
            ->map(static fn (PropertyMembership $membership): array => [
                'id' => $membership->user_id,
                'name' => $membership->user->name,
            ])
            ->all());
    }
}
