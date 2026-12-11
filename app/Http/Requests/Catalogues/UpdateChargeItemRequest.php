<?php

declare(strict_types=1);

namespace App\Http\Requests\Catalogues;

use App\Enums\Catalogues\AgeBandPricing;
use App\Enums\Catalogues\ChargingUnit;
use App\Enums\Catalogues\TransactionCategory;
use App\Models\Catalogues\ChargeItem;
use App\Models\Property\Property;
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
            'name' => trim((string) $this->input('name')),
            'code' => CatalogueRules::normalizeCode($this->input('code')),
            'description' => filled($this->input('description')) ? trim((string) $this->input('description')) : null,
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
                function (string $attribute, mixed $value, Closure $fail) use ($property): void {
                    $unit = ChargingUnit::tryFrom((string) $this->input('charging_unit'));
                    if (! $unit?->pricesChildren()) {
                        return;
                    }

                    $groupIds = $property->ageGroups()->pluck('id')->all();
                    $sent = is_array($value) ? array_map(static fn (array $row): int => (int) $row['property_age_group_id'], $value) : [];
                    if (count($sent) !== count($groupIds) || array_diff($sent, $groupIds) !== []) {
                        $fail(__('The age groups changed. Reload the page and try again.'));
                    }
                },
            ],
            'child_prices.*.property_age_group_id' => [
                'required', 'integer', 'distinct',
                function (string $attribute, mixed $value, Closure $fail) use ($property): void {
                    if (! $property->ageGroups()->whereKey($value)->exists()) {
                        $fail(__('Choose age groups from this property.'));
                    }
                },
            ],
            'child_prices.*.pricing' => [
                'required', Rule::enum(AgeBandPricing::class),
                function (string $attribute, mixed $value, Closure $fail): void {
                    if ($value === AgeBandPricing::Percent->value && ! filled($this->input('default_amount'))) {
                        $fail(__('A percentage needs a default amount. Choose Free or a fixed amount.'));
                    }
                },
            ],
            'child_prices.*.value' => ['required_if:child_prices.*.pricing,percent,fixed', 'nullable', 'numeric',
                function (string $attribute, mixed $value, Closure $fail) use ($property): void {
                    $index = explode('.', $attribute)[1];
                    $pricing = $this->input("child_prices.{$index}.pricing");

                    if ($pricing === AgeBandPricing::Percent->value && (! is_numeric($value) || $value <= 0 || $value > 100 || preg_match('/^\d+(?:\.\d{1,2})?$/', (string) $value) !== 1)) {
                        $fail(__('Enter a percentage from 1 to 100 with at most 2 decimals.'));
                    }

                    if ($pricing === AgeBandPricing::Fixed->value && (! is_numeric($value) || $value < 0 || $value > 9999999999.99)) {
                        $fail(__('Enter an amount of 0 or more.'));
                    }

                    if ($pricing === AgeBandPricing::Fixed->value) {
                        $decimals = CatalogueRules::currencyDecimals($property);
                        $pattern = $decimals === 0 ? '/^\d+$/' : '/^\d+(?:\.\d{1,'.$decimals.'})?$/';
                        if (preg_match($pattern, (string) $value) !== 1) {
                            $fail(__('Use at most :count decimals.', ['count' => $decimals]));
                        }
                    }
                },
            ],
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
