<?php

declare(strict_types=1);

namespace App\Services\Staff;

use App\Enums\Staff\DefaultRoleEnum;
use App\Models\Property\Property;
use App\Models\Staff\StaffInvitation;
use App\Models\User;
use App\Services\Property\DirectoryOwnerNames;
use Illuminate\Database\Eloquent\Builder;

final class PropertyOwners implements DirectoryOwnerNames
{
    public function isOwner(Property $property, User $user): bool
    {
        return $this->ownersQuery()
            ->where('roles.property_id', $property->id)
            ->where('users.id', $user->id)
            ->exists();
    }

    /** @return Builder<User> */
    public function firstNameForDirectory(): Builder
    {
        return $this->activeOwnersQuery()
            ->whereColumn('roles.property_id', 'properties.id')
            ->select('users.name')->orderBy('users.id')->limit(1);
    }

    /** @return list<int> */
    public function activeIds(Property $property): array
    {
        return array_values($this->activeOwnersQuery()->where('roles.property_id', $property->id)->pluck('users.id')->all());
    }

    public function firstFor(Property $property): ?User
    {
        return $this->activeOwnersQuery()->where('roles.property_id', $property->id)
            ->select('users.*')
            ->orderBy('users.id')
            ->first();
    }

    public function hasActiveOwner(Property $property): bool
    {
        return $this->activeOwnersQuery()->where('roles.property_id', $property->id)->exists();
    }

    public function openInvitation(Property $property): ?StaffInvitation
    {
        return $property->staffInvitations()
            ->open()
            ->whereRelation('role', 'default_role', DefaultRoleEnum::Owner->value)
            ->with('role')
            ->latest('id')
            ->first();
    }

    public function hasActiveOwnerOtherThan(Property $property, User $user): bool
    {
        return $this->activeOwnersQuery()->where('roles.property_id', $property->id)
            ->where('users.id', '<>', $user->id)
            ->exists();
    }

    /**
     * @return Builder<User>
     */
    private function activeOwnersQuery(): Builder
    {
        return $this->ownersQuery()
            ->whereNotNull('property_memberships.id')
            ->whereNull('property_memberships.deactivated_at')
            ->whereNull('users.deactivated_at');
    }

    /**
     * @return Builder<User>
     */
    private function ownersQuery(): Builder
    {
        $morphType = (new User)->getMorphClass();

        return User::query()
            ->join('model_has_roles', static function ($join) use ($morphType): void {
                $join->on('model_has_roles.model_id', '=', 'users.id')
                    ->where('model_has_roles.model_type', $morphType);
            })
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->leftJoin('property_memberships', static function ($join): void {
                $join->on('property_memberships.user_id', '=', 'users.id')
                    ->whereColumn('property_memberships.property_id', 'roles.property_id');
            })
            ->where('roles.default_role', DefaultRoleEnum::Owner->value);
    }
}
