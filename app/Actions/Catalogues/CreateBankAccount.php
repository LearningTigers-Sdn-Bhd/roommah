<?php

declare(strict_types=1);

namespace App\Actions\Catalogues;

use App\Models\Catalogues\PropertyBankAccount;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CreateBankAccount
{
    /**
     * Add a bank account at the end of the property's available list.
     *
     * @param  array{bank_name: string, account_name: string, account_number: string, swift_code?: string|null, active: bool}  $attributes
     */
    public function __invoke(Property $property, User $actor, array $attributes): PropertyBankAccount
    {
        try {
            return DB::transaction(function () use ($property, $actor, $attributes): PropertyBankAccount {
                $property = Property::query()->lockForUpdate()->findOrFail($property->id);

                $bankAccount = new PropertyBankAccount($attributes);
                $bankAccount->property_id = $property->id;
                $bankAccount->position = ((int) $property->bankAccounts()->active()->max('position')) + 1;
                $bankAccount->save();

                activity()
                    ->performedOn($bankAccount)
                    ->causedBy($actor)
                    ->event('bank_account.created')
                    ->withProperties([
                        'property_id' => $property->id,
                        'bank_name' => $bankAccount->bank_name,
                        'account_number_last_four' => mb_substr($bankAccount->account_number, -4),
                    ])
                    ->tap(fn ($activity) => $activity->property_id = $property->id)
                    ->log('Bank account created');

                return $bankAccount;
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
}
