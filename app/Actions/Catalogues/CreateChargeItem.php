<?php

declare(strict_types=1);

namespace App\Actions\Catalogues;

use App\Enums\Catalogues\ChargingUnit;
use App\Enums\Catalogues\TransactionCategory;
use App\Enums\Catalogues\TransactionKind;
use App\Models\Catalogues\ChargeItem;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CreateChargeItem
{
    /**
     * Add a charge item with its own charge code at the end of the active list.
     *
     * @param  array{name: string, code: string, category: TransactionCategory}  $attributes
     */
    public function __invoke(Property $property, User $actor, array $attributes): ChargeItem
    {
        try {
            return DB::transaction(function () use ($property, $actor, $attributes): ChargeItem {
                $property = Property::query()->lockForUpdate()->findOrFail($property->id);
                $transactionCode = $property->transactionCodes()->create([
                    'system_key' => null,
                    'code' => $attributes['code'],
                    'name' => $attributes['name'],
                    'kind' => TransactionKind::Charge,
                    'category' => $attributes['category'],
                    'gl_account_code' => null,
                    'is_system' => false,
                    'active' => true,
                ]);

                $chargeItem = new ChargeItem([
                    'name' => $attributes['name'],
                    'description' => null,
                    'default_amount' => null,
                    'charging_unit' => ChargingUnit::PerItem,
                    'allow_override' => true,
                    'auto_add' => false,
                    'auto_add_channels' => false,
                    'housekeeping_item' => false,
                    'needs_child_price_review' => false,
                    'active' => true,
                ]);
                $chargeItem->property_id = $property->id;
                $chargeItem->transaction_code_id = $transactionCode->id;
                $chargeItem->position = ((int) $chargeItem->newQuery()
                    ->where('property_id', $property->id)
                    ->active()
                    ->max('position')) + 1;
                $chargeItem->save();

                activity()
                    ->performedOn($chargeItem)
                    ->causedBy($actor)
                    ->event('charge_item.created')
                    ->withProperties([
                        'property_id' => $property->id,
                        'name' => $chargeItem->name,
                        'code' => $transactionCode->code,
                    ])
                    ->tap(fn ($activity) => $activity->property_id = $property->id)
                    ->log('Charge item created');

                return $chargeItem;
            });
        } catch (QueryException $exception) {
            throw $this->duplicateField($exception);
        }
    }

    private function duplicateField(QueryException $exception): ValidationException|QueryException
    {
        if ($exception->getCode() !== '23505') {
            return $exception;
        }

        return ValidationException::withMessages([
            'code' => __('This name or code was just taken. Reload and try again.'),
        ]);
    }
}
