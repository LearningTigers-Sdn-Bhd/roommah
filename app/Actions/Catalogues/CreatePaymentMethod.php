<?php

declare(strict_types=1);

namespace App\Actions\Catalogues;

use App\Enums\Catalogues\PaymentMethodType;
use App\Enums\Catalogues\SurchargeType;
use App\Enums\Catalogues\TransactionKind;
use App\Exceptions\ActionRefused;
use App\Models\Catalogues\ChargeItem;
use App\Models\Catalogues\PaymentMethod;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CreatePaymentMethod
{
    /**
     * Add a payment method with its own payment code at the end of the visible list.
     *
     * @param  array{name: string, code: string, type: string, surcharge_type: string, surcharge_value?: string|null, surcharge_charge_item_id?: int|null, requires_reference: bool, active: bool}  $attributes
     */
    public function __invoke(Property $property, User $actor, array $attributes): PaymentMethod
    {
        try {
            return DB::transaction(function () use ($property, $actor, $attributes): PaymentMethod {
                $property = Property::query()->lockForUpdate()->findOrFail($property->id);
                $type = PaymentMethodType::from($attributes['type']);
                $attributes = $this->normalizeSurcharge($property, $attributes);

                $transactionCode = $property->transactionCodes()->create([
                    'system_key' => null,
                    'code' => $attributes['code'],
                    'name' => $attributes['name'],
                    'kind' => TransactionKind::Payment,
                    'category' => $type->category(),
                    'gl_account_code' => null,
                    'is_system' => false,
                    'active' => $attributes['active'],
                ]);

                unset($attributes['code']);
                $paymentMethod = new PaymentMethod($attributes);
                $paymentMethod->property_id = $property->id;
                $paymentMethod->transaction_code_id = $transactionCode->id;
                $paymentMethod->position = ((int) $property->paymentMethods()->visible()->active()->max('position')) + 1;
                $paymentMethod->save();

                activity()
                    ->performedOn($paymentMethod)
                    ->causedBy($actor)
                    ->event('payment_method.created')
                    ->withProperties([
                        'property_id' => $property->id,
                        'name' => $paymentMethod->name,
                        'code' => $transactionCode->code,
                    ])
                    ->tap(fn ($activity) => $activity->property_id = $property->id)
                    ->log('Payment method created');

                return $paymentMethod;
            });
        } catch (QueryException $exception) {
            throw $this->duplicateField($exception);
        }
    }

    /**
     * @param  array{name: string, code: string, type: string, surcharge_type: string, surcharge_value?: string|null, surcharge_charge_item_id?: int|null, requires_reference: bool, active: bool}  $attributes
     * @return array<string, mixed>
     */
    private function normalizeSurcharge(Property $property, array $attributes): array
    {
        if ($attributes['surcharge_type'] === SurchargeType::None->value) {
            $attributes['surcharge_value'] = null;
            $attributes['surcharge_charge_item_id'] = null;

            return $attributes;
        }

        $available = ChargeItem::query()
            ->where('property_id', $property->id)
            ->active()
            ->whereKey($attributes['surcharge_charge_item_id'] ?? null)
            ->lockForUpdate()
            ->exists();

        if (! $available) {
            throw ActionRefused::because(
                __('The charge item is no longer active. Choose another one and try again.'),
                'surcharge_charge_item_unavailable',
            );
        }

        return $attributes;
    }

    private function duplicateField(QueryException $exception): ValidationException|QueryException
    {
        if ($exception->getCode() !== '23505') {
            return $exception;
        }

        return ValidationException::withMessages([
            'name' => __('This name or code was just taken. Reload and try again.'),
        ]);
    }
}
