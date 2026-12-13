<?php

declare(strict_types=1);

namespace App\Services\Housekeeping;

use App\Enums\Housekeeping\HousekeepingRefusal;
use App\Models\Property\Property;
use App\Models\Staff\PropertyMembership;
use App\Models\User;

/**
 * Resolves and validates active property staff eligible for housekeeping assignment.
 */
final class HousekeepingStaff
{
    /**
     * @return list<array{id: int, name: string}>
     */
    public function optionsFor(Property $property): array
    {
        return array_values(PropertyMembership::query()
            ->where('property_id', $property->id)
            ->whereHas('user', static fn ($q) => $q->whereNull('deactivated_at'))
            ->with('user:id,name')
            ->get()
            ->map(static fn (PropertyMembership $m): array => [
                'id' => $m->user->id,
                'name' => $m->user->name,
            ])
            ->sortBy('name')
            ->all());
    }

    public function refusalFor(Property $property, User $candidate): ?HousekeepingRefusal
    {
        $belongs = PropertyMembership::query()
            ->where('property_id', $property->id)
            ->where('user_id', $candidate->id)
            ->exists();

        if (! $belongs) {
            return HousekeepingRefusal::ForeignHousekeeper;
        }

        if ($candidate->deactivated_at !== null) {
            return HousekeepingRefusal::InactiveHousekeeper;
        }

        return null;
    }
}
