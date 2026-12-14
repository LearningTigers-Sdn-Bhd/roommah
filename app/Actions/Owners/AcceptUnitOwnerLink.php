<?php

declare(strict_types=1);

namespace App\Actions\Owners;

use App\Enums\Owners\UnitOwnerLinkStatus;
use App\Enums\Property\PropertyStatus;
use App\Exceptions\ActionRefused;
use App\Features\UnitOwners;
use App\Models\Owners\UnitOwnerUser;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;

final class AcceptUnitOwnerLink
{
    public function __construct(private readonly LogOwnerEvent $log) {}

    /**
     * The owner login agrees to show its data at the property. Only the login the invitation was made for can accept,
     * only while the link is pending, the property is live, the feature is on and the owner is not archived.
     */
    public function __invoke(User $user, UnitOwnerUser $pending): void
    {
        DB::transaction(function () use ($user, $pending): void {
            $link = UnitOwnerUser::query()->where('user_id', $user->id)->with(['property', 'unitOwner'])->lockForUpdate()->find($pending->id);

            if (! $link instanceof UnitOwnerUser || ! $link->status->canTransitionTo(UnitOwnerLinkStatus::Active)
                || ! $user->is_unit_owner || $user->isDeactivated()
                || $link->unitOwner->archived_at !== null
                || $link->property->status !== PropertyStatus::Live
                || ! Feature::for($link->property)->active(UnitOwners::class)) {
                throw ActionRefused::because(__('This invitation is no longer available.'), 'invitation_unavailable');
            }

            $link->forceFill(['status' => UnitOwnerLinkStatus::Active, 'accepted_at' => now(), 'token_hash' => null, 'expires_at' => null])->save();

            ($this->log)($link->unitOwner, $user, $link->property_id, 'unit-owner.link-accepted', 'Unit owner link accepted', ['link_id' => $link->id]);
        });
    }
}
