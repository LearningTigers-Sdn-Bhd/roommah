<?php

declare(strict_types=1);

namespace App\Actions\Owners;

use App\Exceptions\ActionRefused;
use App\Models\Owners\UnitOwner;
use App\Models\Owners\UnitOwnerBankAccount;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class SaveOwnerBankAccount
{
    public function __construct(private readonly LogOwnerEvent $log) {}

    /**
     * Saves where an owner is paid. Returns false and logs nothing when nothing changed. The log keeps the names of
     * the changed fields and the last four digits, never the full number.
     *
     * @param  array{bank_name: string, account_name: string, account_number: string, swift_code: string|null}  $attributes
     */
    public function __invoke(User $actor, UnitOwner $unitOwner, array $attributes): bool
    {
        return DB::transaction(function () use ($actor, $unitOwner, $attributes): bool {
            $owner = UnitOwner::query()->where('property_id', $unitOwner->property_id)->lockForUpdate()->findOrFail($unitOwner->id);

            if ($owner->archived_at !== null) {
                throw ActionRefused::because(__('This unit owner is archived and cannot be edited.'), 'unit_owner_archived');
            }

            $account = UnitOwnerBankAccount::query()->where('unit_owner_id', $owner->id)->first() ?? new UnitOwnerBankAccount;
            $account->fill($attributes);

            if ($account->exists && ! $account->isDirty()) {
                return false;
            }

            $fields = array_keys($account->getDirty());
            $account->property_id = $owner->property_id;
            $account->unit_owner_id = $owner->id;
            $account->save();

            ($this->log)($owner, $actor, $owner->property_id, 'unit-owner.bank-account-changed', 'Unit owner bank account changed', [
                'fields' => $fields,
                'account_number_last_four' => mb_substr($account->account_number, -4),
            ]);

            return true;
        });
    }
}
