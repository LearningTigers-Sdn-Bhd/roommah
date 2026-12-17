<?php

declare(strict_types=1);

namespace App\Services\Staff;

use App\Data\Staff\StaffInvitationData;
use App\Data\Staff\StaffMemberData;
use App\Models\Property\Property;
use App\Models\Staff\PropertyMembership;
use App\Models\Staff\Role;
use App\Models\Staff\StaffInvitation;
use Illuminate\Support\Facades\DB;

final class PropertyStaff
{
    /**
     * @return list<StaffMemberData>
     */
    public function listMembers(Property $property, bool $deactivated = false): array
    {
        $memberships = PropertyMembership::query()
            ->where('property_id', $property->id)
            ->when(
                $deactivated,
                static fn ($query) => $query->whereNotNull('deactivated_at'),
                static fn ($query) => $query->whereNull('deactivated_at'),
            )
            ->with('user')
            ->orderBy('id')
            ->get();

        $userIds = array_values(array_map(
            static fn (PropertyMembership $membership): int => $membership->user_id,
            $memberships->all(),
        ));
        $rolesByUser = $this->rolesByUserId($property, $userIds);

        return array_values(array_map(
            static function (PropertyMembership $membership) use ($rolesByUser): StaffMemberData {
                $role = $rolesByUser[$membership->user_id] ?? null;

                return new StaffMemberData(
                    id: $membership->user->id,
                    name: $membership->user->name,
                    email: $membership->user->email,
                    role_id: $role?->id,
                    role_name: $role?->name,
                    is_owner: $role?->isOwner() ?? false,
                    deactivated_at: $membership->deactivated_at?->toIso8601String(),
                    created_at: $membership->created_at?->toIso8601String() ?? '',
                );
            },
            $memberships->all(),
        ));
    }

    /**
     * @return list<StaffInvitationData>
     */
    public function listOpenInvitations(Property $property): array
    {
        $invitations = StaffInvitation::query()
            ->where('property_id', $property->id)
            ->open()
            ->with('role')
            ->orderByDesc('created_at')
            ->get();

        return array_values(array_map(
            static fn (StaffInvitation $invitation): StaffInvitationData => StaffInvitationData::fromInvitation($invitation),
            $invitations->all(),
        ));
    }

    /**
     * @param  list<int>  $userIds
     * @return array<int, Role>
     */
    public function rolesByUserId(Property $property, array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        $assignments = DB::table('model_has_roles')
            ->where('property_id', $property->id)
            ->where('model_type', 'user')
            ->whereIn('model_id', $userIds)
            ->get(['model_id', 'role_id']);

        $roleIds = $assignments->pluck('role_id')->unique()->all();
        $roles = Role::query()->where('property_id', $property->id)->whereIn('id', $roleIds)->get()->keyBy('id');

        /** @var array<int, Role> $map */
        $map = [];

        foreach ($assignments as $row) {
            $role = $roles->get((int) $row->role_id);

            if ($role instanceof Role) {
                $map[(int) $row->model_id] = $role;
            }
        }

        return $map;
    }
}
