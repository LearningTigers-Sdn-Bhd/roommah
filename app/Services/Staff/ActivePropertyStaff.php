<?php

declare(strict_types=1);

namespace App\Services\Staff;

use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

final class ActivePropertyStaff
{
    /**
     * @return Builder<User>
     */
    public function query(int $propertyId): Builder
    {
        // An account can remain active elsewhere after losing access to this property.
        return User::query()
            ->select('users.*')
            ->join('property_memberships', 'property_memberships.user_id', '=', 'users.id')
            ->where('property_memberships.property_id', $propertyId)
            ->whereNull('property_memberships.deactivated_at')
            ->whereNull('users.deactivated_at');
    }

    public function find(Property $property, int $id): ?User
    {
        return $this->query($property->id)->find($id);
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    public function optionsFor(Property $property): array
    {
        return array_values($this->query($property->id)
            ->select('users.id', 'users.name')
            ->orderBy('users.name')
            ->orderBy('users.id')
            ->toBase()
            ->get()
            ->map(static fn (object $row): array => ['id' => (int) $row->id, 'name' => (string) $row->name])
            ->all());
    }
}
