<?php

declare(strict_types=1);

namespace App\Services\Owners;

use App\Data\Owners\OwnerInvitationData;
use App\Data\Owners\OwnerPropertyData;
use App\Enums\Owners\UnitOwnerLinkStatus;
use App\Enums\Property\PropertyStatus;
use App\Features\UnitOwners;
use App\Models\Owners\RoomOwnerContract;
use App\Models\Owners\UnitOwnerUser;
use App\Models\User;
use Illuminate\Support\Collection;
use Laravel\Pennant\Feature;

/**
 * The properties an owner login may open, and the invitations waiting for an answer. Only live properties with the
 * feature on and an unarchived owner count. The queries do not grow with the number of properties.
 */
final class OwnerProperties
{
    /**
     * @return list<OwnerPropertyData>
     */
    public function active(User $user): array
    {
        $links = $this->links($user, UnitOwnerLinkStatus::Active);
        $counts = RoomOwnerContract::query()
            ->whereIn('unit_owner_id', $links->pluck('unit_owner_id')->all())
            ->selectRaw('unit_owner_id, count(distinct room_id) as units')
            ->groupBy('unit_owner_id')
            ->pluck('units', 'unit_owner_id');

        return array_values($links->map(static fn (UnitOwnerUser $link): OwnerPropertyData => new OwnerPropertyData(
            code: $link->property->code,
            name: $link->property->name,
            unitCount: (int) ($counts[$link->unit_owner_id] ?? 0),
        ))->all());
    }

    /**
     * @return list<OwnerInvitationData>
     */
    public function invitations(User $user): array
    {
        return array_values($this->links($user, UnitOwnerLinkStatus::Pending)->map(static fn (UnitOwnerUser $link): OwnerInvitationData => new OwnerInvitationData(
            linkId: $link->id,
            propertyName: $link->property->name,
            ownerName: $link->unitOwner->name,
        ))->all());
    }

    /**
     * @return Collection<int, UnitOwnerUser>
     */
    private function links(User $user, UnitOwnerLinkStatus $status): Collection
    {
        if (! $user->is_unit_owner || $user->isDeactivated()) {
            return new Collection;
        }

        $links = UnitOwnerUser::query()
            ->where('user_id', $user->id)
            ->where('status', $status->value)
            ->whereHas('property', fn ($properties) => $properties->where('status', PropertyStatus::Live->value))
            ->whereHas('unitOwner', fn ($owners) => $owners->whereNull('archived_at')->whereColumn('unit_owners.property_id', 'unit_owner_users.property_id'))
            ->with(['property:id,code,name,status', 'unitOwner:id,property_id,name'])
            ->get();

        Feature::for($links->pluck('property')->all())->load([UnitOwners::class]);

        return $links->filter(static fn (UnitOwnerUser $link): bool => Feature::for($link->property)->active(UnitOwners::class))
            ->sortBy(static fn (UnitOwnerUser $link): string => mb_strtolower($link->property->name))
            ->values();
    }
}
