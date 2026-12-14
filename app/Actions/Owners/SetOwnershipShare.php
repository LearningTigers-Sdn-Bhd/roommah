<?php

declare(strict_types=1);

namespace App\Actions\Owners;

use App\Enums\Owners\OwnerStatementStatus;
use App\Exceptions\ActionRefused;
use App\Models\Owners\OwnerStatement;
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

            // A share is part of an issued statement. Once a revision that is still in force covers the ownership's
            // dates, end the ownership and add the unit again with the new share.
            $statements = OwnerStatement::query()
                ->where('property_id', $owner->property_id)
                ->where('unit_owner_id', $owner->id)
                ->where('status', '!=', OwnerStatementStatus::Voided->value)
                ->where('month', '>=', $locked->starts_on->startOfMonth()->toDateString())
                ->when($locked->ends_on !== null, fn ($query) => $query->where('month', '<=', $locked->ends_on?->startOfMonth()->toDateString()));

            if ($statements->exists()) {
                throw ActionRefused::because(__('A statement already uses this share. End the ownership and add the unit again with the new share.'), 'share_in_statement');
            }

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
