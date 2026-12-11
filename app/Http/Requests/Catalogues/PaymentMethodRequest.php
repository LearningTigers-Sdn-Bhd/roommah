<?php

declare(strict_types=1);

namespace App\Http\Requests\Catalogues;

use App\Enums\Catalogues\PaymentMethodType;
use App\Enums\Catalogues\SurchargeType;
use App\Models\Catalogues\ChargeItem;
use App\Models\Catalogues\PaymentMethod;
use App\Models\Property\Property;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use LogicException;

final class PaymentMethodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $surchargeType = (string) $this->input('surcharge_type');

        $this->merge([
            'name' => trim((string) $this->input('name')),
            'code' => CatalogueRules::normalizeCode($this->input('code')),
            'surcharge_value' => $surchargeType === SurchargeType::None->value || ! filled($this->input('surcharge_value'))
                ? null
                : trim((string) $this->input('surcharge_value')),
            'surcharge_charge_item_id' => $surchargeType === SurchargeType::None->value || ! filled($this->input('surcharge_charge_item_id'))
                ? null
                : $this->integer('surcharge_charge_item_id'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $property = $this->property();
        $paymentMethod = $this->route('paymentMethod');
        if (! $paymentMethod instanceof PaymentMethod) {
            $paymentMethod = null;
        }

        return [
            'name' => [
                'required', 'string', 'max:100',
                function (string $attribute, mixed $value, Closure $fail) use ($property, $paymentMethod): void {
                    $taken = PaymentMethod::query()
                        ->where('property_id', $property->id)
                        ->whereRaw('lower(name) = ?', [mb_strtolower((string) $value)])
                        ->when($paymentMethod instanceof PaymentMethod, fn (Builder $query) => $query->whereKeyNot($paymentMethod->id))
                        ->exists();
                    if ($taken) {
                        $fail(__('Another payment method already uses this name.'));
                    }
                },
            ],
            'type' => $paymentMethod instanceof PaymentMethod
                ? ['exclude']
                : ['required', Rule::enum(PaymentMethodType::class)->only(PaymentMethodType::addableCases())],
            'code' => CatalogueRules::code($property, $paymentMethod?->transaction_code_id),
            'surcharge_type' => ['required', Rule::enum(SurchargeType::class)],
            'surcharge_value' => [
                'nullable',
                'required_unless:surcharge_type,'.SurchargeType::None->value,
                'numeric', 'min:0.01', 'max:9999999999.99',
                function (string $attribute, mixed $value, Closure $fail) use ($property): void {
                    if ($value === null || $value === '') {
                        return;
                    }
                    $percent = $this->input('surcharge_type') === SurchargeType::Percent->value;
                    $pattern = $percent ? '/^\d+(?:\.\d{1,2})?$/' : ($this->moneyPattern($property));
                    if (preg_match($pattern, (string) $value) !== 1) {
                        $fail($percent
                            ? __('Use at most 2 decimals.')
                            : __('Use at most :count decimals.', ['count' => CatalogueRules::currencyDecimals($property)]));

                        return;
                    }
                    if ($percent && (float) $value > 100) {
                        $fail(__('Enter a percentage from 0.01 to 100.'));
                    }
                },
            ],
            'surcharge_charge_item_id' => [
                'nullable',
                'required_unless:surcharge_type,'.SurchargeType::None->value,
                'integer',
                function (string $attribute, mixed $value, Closure $fail) use ($property, $paymentMethod): void {
                    if (! is_int($value)) {
                        return;
                    }
                    $available = ChargeItem::query()
                        ->where('property_id', $property->id)
                        ->whereKey($value)
                        ->where(function (Builder $query) use ($paymentMethod): void {
                            $query->active()->when(
                                $paymentMethod?->surcharge_charge_item_id !== null,
                                fn (Builder $query) => $query->orWhereKey($paymentMethod?->surcharge_charge_item_id),
                            );
                        })
                        ->exists();
                    if (! $available) {
                        $fail(__('Choose an active charge item from this property.'));
                    }
                },
            ],
            'requires_reference' => ['required', 'boolean'],
            'active' => ['required', 'boolean'],
        ];
    }

    private function moneyPattern(Property $property): string
    {
        $decimals = CatalogueRules::currencyDecimals($property);

        return $decimals === 0 ? '/^\d+$/' : '/^\d+(?:\.\d{1,'.$decimals.'})?$/';
    }

    private function property(): Property
    {
        $property = $this->route('property');
        if (! $property instanceof Property) {
            throw new LogicException('The property route binding is missing.');
        }

        return $property;
    }
}
