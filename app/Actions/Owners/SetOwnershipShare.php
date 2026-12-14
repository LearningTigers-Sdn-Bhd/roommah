<?php

declare(strict_types=1);

namespace App\Actions\Owners;

use App\Models\Owners\RoomOwnerContract;
use App\Models\Owners\UnitOwner;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class SetOwnershipShare
{
    public function __construct(private readonly LogOwnerEvent $log) {}

    /**
     * Corrects the share of an ownership. Returns false when it did not change. The owner row is locked first, because
     * statement issuance takes the same lock before it reads the share.
     */
    public function __invoke(User $actor, RoomOwnerContract $contract, string $share): bool
    {
        return DB::transaction(function () use ($actor, $contract, $share): bool {
            $owner = UnitOwner::query()->where('property_id', $contract->property_id)->lockForUpdate()->findOrFail($contract->unit_owner_id);
            $locked = RoomOwnerContract::query()->where('property_id', $owner->property_id)->where('unit_owner_id', $owner->id)->lockForUpdate()->findOrFail($contract->id);

            $locked->owner_share_percent = $share;

            if (! $locked->isDirty('owner_share_percent')) {
                return false;
            }

            $locked->save();

            ($this->log)($owner, $actor, $owner->property_id, 'unit-owner.share-set', 'Ownership share set', [
                'contract_id' => $locked->id,
                'room_id' => $locked->room_id,
                'owner_share_percent' => $locked->owner_share_percent,
            ]);

            return true;
        });
    }
}
