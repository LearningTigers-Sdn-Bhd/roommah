<?php

declare(strict_types=1);

namespace App\Services\Staff;

use App\Models\Property\Property;
use App\Models\Staff\PropertyMembership;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

final class StaffProperties
{
    /**
     * @return list<int>
     */
    public function activePropertyIds(User $user): array
    {
        /** @var list<int> $ids */
        $ids = $this->activeMemberships($user)
            ->orderBy('property_id')
            ->pluck('property_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->values()
            ->all();

        return $ids;
    }

    public function mayWorkAt(User $user, int $propertyId): bool
    {
        return $user->isPlatformAdmin() || in_array($propertyId, $this->activePropertyIds($user), true);
    }

    /**
     * @return Collection<int, Property>
     */
    public function accessibleProperties(User $user): Collection
    {
        return Property::query()
            ->whereIn('id', $this->activeMemberships($user)->select('property_id'))
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'status', 'property_group_id']);
    }

    /** The last opened property if the user may still open it, else the first by name. */
    public function defaultFor(User $user): ?Property
    {
        return Property::query()
            ->whereIn('id', $this->activeMemberships($user)->select('property_id'))
            ->orderByRaw('id = ? DESC', [$user->last_property_id ?? 0])
            ->orderBy('name')
            ->first();
    }

    /** @return Builder<PropertyMembership> */
    private function activeMemberships(User $user): Builder
    {
        return PropertyMembership::query()->where('user_id', $user->id)->active();
    }
}
