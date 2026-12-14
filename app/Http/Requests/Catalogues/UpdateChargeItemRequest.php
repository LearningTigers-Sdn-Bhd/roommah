<?php

declare(strict_types=1);

namespace App\Http\Requests\Catalogues;

use App\Enums\Catalogues\AgeBandPricing;
use App\Enums\Catalogues\ChargingUnit;
use App\Enums\Catalogues\TransactionCategory;
use App\Models\Catalogues\ChargeItem;
use App\Models\Property\Property;
use App\Support\Input;
use Brick\Math\BigDecimal;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use LogicException;

final class UpdateChargeItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => Input::text($this->input('name')),
            'code' => CatalogueRules::normalizeCode($this->input('code')),
            'description' => Input::optionalText($this->input('description')),
            'default_amount' => filled($this->input('default_amount')) ? $this->input('default_amount') : null,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $property = $this->property();
        $current = $this->route('chargeItem');
        $current = $current instanceof ChargeItem ? $current : null;
        abort_if($current?->transactionCode->category === TransactionCategory::Facility, 404);

        $groupIds = $this->has('child_prices') ? $property->ageGroups()->pluck('id')->all() : [];

        return [
            'name' => CatalogueRules::name($property, $current?->id),
            'code' => CatalogueRules::code($property, $current?->transaction_code_id),
            'category' => ['required', Rule::enum(TransactionCategory::class)->only(TransactionCategory::chargeItemCases())],
            'description' => ['nullable', 'string', 'max:2000'],
            'default_amount' => ['nullable', ...CatalogueRules::money($property), 'min:0.01', 'max:9999999999.99'],
            'charging_unit' => ['required', Rule::enum(ChargingUnit::class)],
            'allow_override' => ['required', 'boolean'],
            'auto_add' => [
                'sometimes', 'boolean',
                function (string $attribute, mixed $value, Closure $fail): void {
                    if (filter_var($value, FILTER_VALIDATE_BOOLEAN) && ! filled($this->input('default_amount'))) {
                        $fail(__('Set a fixed price first. An item priced when charging cannot be added to every new booking.'));
                    }
                },
            ],
            'auto_add_channels' => ['sometimes', 'boolean'],
            'housekeeping_item' => ['sometimes', 'boolean'],
            'active' => ['required', 'boolean'],
            'tax_ids' => ['sometimes', 'array'],
            'tax_ids.*' => [
                'integer', 'distinct',
                Rule::exists('taxes', 'id')->where('property_id', $property->id),
            ],
            'child_prices' => [
                'sometimes', 'array',
                function (string $attribute, mixed $value, Closure $fail) use ($groupIds): void {
                    $unit = ChargingUnit::tryFrom(Input::text($this->input('charging_unit')));
                    if (! $unit?->pricesChildren()) {
                        return;
                    }

                    $sent = array_map(intval(...), array_filter(
                        array_column(is_array($value) ? array_filter($value, is_array(...)) : [], 'property_age_group_id'),
                        is_numeric(...),
                    ));
                    if (count($sent) !== count($groupIds) || array_diff($sent, $groupIds) !== []) {
                        $fail(__('The age groups changed. Reload the page and try again.'));
                    }
                },
            ],
            'child_prices.*' => ['array'],
            'child_prices.*.property_age_group_id' => ['required', 'integer', 'distinct', Rule::in($groupIds)],
            'child_prices.*.pricing' => [
                'required', Rule::enum(AgeBandPricing::class),
                function (string $attribute, mixed $value, Closure $fail): void {
                    if ($value === AgeBandPricing::Percent->value && ! filled($this->input('default_amount'))) {
                        $fail(__('A percentage needs a default amount. Choose Free or a fixed amount.'));
                    }
                },
            ],
            'child_prices.*.value' => [
                'bail', 'required_if:child_prices.*.pricing,percent,fixed', 'nullable', 'numeric',
                function (string $attribute, mixed $value, Closure $fail) use ($property): void {
                    $index = explode('.', $attribute)[1];
                    $pricing = $this->input("child_prices.{$index}.pricing");

                    if (! in_array($pricing, [AgeBandPricing::Percent->value, AgeBandPricing::Fixed->value], true)) {
                        return;
                    }

                    $percent = $pricing === AgeBandPricing::Percent->value;
                    $decimals = $percent ? 2 : CatalogueRules::currencyDecimals($property);

                    if (! CatalogueRules::hasAtMostDecimals($value, $decimals)) {
                        $fail(CatalogueRules::decimalsMessage($decimals));

                        return;
                    }

                    $number = BigDecimal::of((string) $value);

                    if ($percent && ($number->isZero() || $number->isGreaterThan(100))) {
                        $fail(__('Enter a percentage above 0, up to 100.'));
                    } elseif ($number->isGreaterThan('9999999999.99')) {
                        $fail(__('Enter at most :max.', ['max' => '9999999999.99']));
                    }
                },
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'child_prices.*.property_age_group_id.in' => __('Choose age groups from this property.'),
        ];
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
