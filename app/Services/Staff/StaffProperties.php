<?php

declare(strict_types=1);

namespace App\Services\Staff;

use App\Models\Property\Property;
use App\Models\Staff\PropertyMembership;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

final class StaffProperties
{
    /**
     * @return list<int>
     */
    public function activePropertyIds(User $user): array
    {
        /** @var list<int> $ids */
        $ids = PropertyMembership::query()
            ->where('user_id', $user->id)
            ->active()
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
        $ids = $this->activePropertyIds($user);

        if ($ids === []) {
            return new Collection;
        }

        return Property::query()
            ->whereIn('id', $ids)
            ->orderBy('name')
            ->get(['id', 'code', 'name', 'status']);
    }
}
