<?php

declare(strict_types=1);

namespace App\Actions\Catalogues;

use App\Models\Catalogues\PropertyBankAccount;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class DeleteBankAccount
{
    /**
     * Soft delete a bank account so its number is free again. Proofs that name it keep it.
     */
    public function __invoke(User $actor, PropertyBankAccount $bankAccount): void
    {
        DB::transaction(function () use ($actor, $bankAccount): void {
            $bankAccount = PropertyBankAccount::query()->lockForUpdate()->findOrFail($bankAccount->id);
            $bankAccount->delete();

            activity()
                ->performedOn($bankAccount)
                ->causedBy($actor)
                ->event('bank_account.deleted')
                ->withProperties([
                    'property_id' => $bankAccount->property_id,
                    'bank_name' => $bankAccount->bank_name,
                    'account_number_last_four' => mb_substr($bankAccount->account_number, -4),
                ])
                ->tap(fn ($activity) => $activity->property_id = $bankAccount->property_id)
                ->log('Bank account deleted');
        });
    }
}
