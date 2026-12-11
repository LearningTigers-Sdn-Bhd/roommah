<?php

declare(strict_types=1);

namespace App\Actions\Catalogues;

use App\Enums\Catalogues\SurchargeType;
use App\Exceptions\ActionRefused;
use App\Models\Catalogues\ChargeItem;
use App\Models\Catalogues\PaymentMethod;
use App\Models\Catalogues\TransactionCode;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class UpdatePaymentMethod
{
    public function __construct(private RecordTransactionCodeVersion $recordVersion) {}

    /**
     * Save method settings and keep its payment code in step. The type never changes.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function __invoke(User $actor, PaymentMethod $paymentMethod, array $attributes): bool
    {
        try {
            return DB::transaction(fn (): bool => $this->save($actor, $paymentMethod, $attributes));
        } catch (QueryException $exception) {
            if ($exception->getCode() !== '23505') {
                throw $exception;
            }
            throw ValidationException::withMessages([
                'name' => __('This name or code was just taken. Reload and try again.'),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function save(User $actor, PaymentMethod $paymentMethod, array $attributes): bool
    {
        $property = Property::query()->lockForUpdate()->findOrFail($paymentMethod->property_id);
        $paymentMethod = PaymentMethod::query()->lockForUpdate()->findOrFail($paymentMethod->id);
        $transactionCode = TransactionCode::query()->lockForUpdate()->findOrFail($paymentMethod->transaction_code_id);

        $attributes = $this->normalizeSurcharge($paymentMethod, $attributes);
        $attributes['type'] = $paymentMethod->type->value;

        if (! $paymentMethod->active && $attributes['active']) {
            $attributes['position'] = ((int) $property->paymentMethods()->visible()->active()->max('position')) + 1;
        }

        $code = $attributes['code'] ?? null;
        unset($attributes['code'], $attributes['type']);
        $paymentMethod->fill($attributes);

        $transactionCode->name = $paymentMethod->name;
        $transactionCode->active = $paymentMethod->active;
        if ($code !== null) {
            $transactionCode->code = $code;
        }

        $changes = array_keys([...$paymentMethod->getDirty(), ...$transactionCode->getDirty()]);
        if ($changes === []) {
            return true;
        }

        ($this->recordVersion)($actor, $transactionCode);
        $paymentMethod->save();
        $transactionCode->save();

        activity()
            ->performedOn($paymentMethod)
            ->causedBy($actor)
            ->event('payment_method.updated')
            ->withProperties(['property_id' => $paymentMethod->property_id, 'changed' => array_values(array_unique($changes))])
            ->tap(fn ($activity) => $activity->property_id = $paymentMethod->property_id)
            ->log('Payment method updated');

        return true;
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function normalizeSurcharge(PaymentMethod $paymentMethod, array $attributes): array
    {
        if ($attributes['surcharge_type'] === SurchargeType::None->value) {
            $attributes['surcharge_value'] = null;
            $attributes['surcharge_charge_item_id'] = null;

            return $attributes;
        }

        $currentId = $paymentMethod->surcharge_charge_item_id;
        $available = ChargeItem::query()
            ->where('property_id', $paymentMethod->property_id)
            ->whereKey($attributes['surcharge_charge_item_id'] ?? null)
            ->where(function (Builder $query) use ($currentId): void {
                $query->active()->when($currentId !== null, fn (Builder $query) => $query->orWhereKey($currentId));
            })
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
}
