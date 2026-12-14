<?php

declare(strict_types=1);

namespace App\Actions\Owners;

use App\Enums\Owners\UnitOwnerLinkStatus;
use App\Exceptions\ActionRefused;
use App\Models\Owners\RoomOwnerContract;
use App\Models\Owners\UnitOwner;
use App\Models\User;
use App\Services\BusinessDates\PropertyBusinessDate;
use Illuminate\Support\Facades\DB;

final class ArchiveUnitOwner
{
    public function __construct(
        private readonly PropertyBusinessDate $businessDate,
        private readonly LogOwnerEvent $log,
    ) {}

    /**
     * Archives an owner who holds no unit today or later, and closes the owner's open portal link. Past ownership and
     * issued statements stay.
     */
    public function __invoke(User $actor, UnitOwner $unitOwner): void
    {
        DB::transaction(function () use ($actor, $unitOwner): void {
            $owner = UnitOwner::query()->where('property_id', $unitOwner->property_id)->with('property')->lockForUpdate()->findOrFail($unitOwner->id);

            if ($owner->archived_at !== null) {
                throw ActionRefused::because(__('This unit owner is already archived.'), 'unit_owner_archived');
            }

            $today = $this->businessDate->date($owner->property);
            $holdsUnit = RoomOwnerContract::query()
                ->where('property_id', $owner->property_id)
                ->where('unit_owner_id', $owner->id)
                ->notEndedBefore($today)
                ->exists();

            if ($holdsUnit) {
                throw ActionRefused::because(__('End this owner\'s unit ownerships first, then archive the owner.'), 'unit_owner_has_units');
            }

            $owner->links()->open()->update([
                'status' => UnitOwnerLinkStatus::Revoked->value,
                'revoked_at' => now(),
                'token_hash' => null,
            ]);
            $owner->forceFill(['archived_at' => now()])->save();

            ($this->log)($owner, $actor, $owner->property_id, 'unit-owner.archived', 'Unit owner archived');
        });
    }
}
