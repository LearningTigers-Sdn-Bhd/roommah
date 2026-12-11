<?php

declare(strict_types=1);

namespace App\Actions\Catalogues;

use App\Models\Catalogues\PropertyBankAccount;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class UpdateBankAccount
{
    /**
     * Save a bank account, including whether it is available. A reactivated account goes to the end.
     *
     * @param  array{bank_name: string, account_name: string, account_number: string, swift_code?: string|null, active: bool}  $attributes
     */
    public function __invoke(User $actor, PropertyBankAccount $bankAccount, array $attributes): void
    {
        try {
            DB::transaction(function () use ($actor, $bankAccount, $attributes): void {
                $property = Property::query()->lockForUpdate()->findOrFail($bankAccount->property_id);
                $bankAccount = PropertyBankAccount::query()->lockForUpdate()->findOrFail($bankAccount->id);

                if (! $bankAccount->active && $attributes['active']) {
                    $attributes['position'] = ((int) $property->bankAccounts()->active()->max('position')) + 1;
                }

                $previousNumber = $bankAccount->account_number;
                $bankAccount->fill($attributes);
                $changes = array_keys($bankAccount->getDirty());

                if ($changes === []) {
                    return;
                }

                $bankAccount->save();

                $properties = [
                    'property_id' => $bankAccount->property_id,
                    'changed' => $changes,
                ];
                if ($bankAccount->account_number !== $previousNumber) {
                    $properties['account_number'] = [
                        'before' => $this->mask($previousNumber),
                        'after' => $this->mask($bankAccount->account_number),
                    ];
                }

                activity()
                    ->performedOn($bankAccount)
                    ->causedBy($actor)
                    ->event('bank_account.updated')
                    ->withProperties($properties)
                    ->tap(fn ($activity) => $activity->property_id = $bankAccount->property_id)
                    ->log('Bank account updated');
            });
        } catch (QueryException $exception) {
            if ($exception->getCode() !== '23505') {
                throw $exception;
            }
            throw ValidationException::withMessages([
                'account_number' => __('This account number is already on another account. Check the number and try again.'),
            ]);
        }
    }

    private function mask(string $accountNumber): string
    {
        return str_repeat('*', max(0, mb_strlen($accountNumber) - 4)).mb_substr($accountNumber, -4);
    }
}
