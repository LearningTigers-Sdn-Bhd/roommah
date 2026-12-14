<?php

declare(strict_types=1);

namespace App\Http\Requests\Transportation;

use App\Enums\Catalogues\AgeBandPricing;
use App\Enums\Catalogues\ChargingUnit;
use App\Http\Requests\Catalogues\CatalogueRules;
use App\Models\Catalogues\ChargeItem;
use App\Models\Property\Property;
use App\Support\Input;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use LogicException;

final class TransportFareRequest extends FormRequest
{
    /** The `can:settings.manage` route middleware authorizes this request. */
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => Input::text($this->input('name')),
            'code' => CatalogueRules::normalizeCode($this->input('code')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $property = $this->route('property');
        $fare = $this->route('chargeItem');
        $fare = $fare instanceof ChargeItem ? $fare : null;

        if (! $property instanceof Property) {
            throw new LogicException('The property route binding is missing.');
        }

        $groupIds = $property->ageGroups()->pluck('id')->all();

        return [
            'name' => CatalogueRules::name($property, $fare?->id),
            'code' => $fare === null ? CatalogueRules::code($property) : CatalogueRules::code($property, $fare->transaction_code_id),
            'charging_unit' => ['required', Rule::in([ChargingUnit::PerGuest->value, ChargingUnit::PerItem->value])],
            'default_amount' => ['required', ...CatalogueRules::money($property), 'min:0.01', 'max:9999999999.99'],
            'allow_override' => ['sometimes', 'boolean'],
            'active' => ['sometimes', 'boolean'],
            'tax_ids' => ['sometimes', 'array'],
            'tax_ids.*' => ['integer', 'distinct', Rule::exists('taxes', 'id')->where('property_id', $property->id)],
            'child_prices' => ['sometimes', 'array'],
            'child_prices.*.property_age_group_id' => ['required', 'integer', 'distinct', Rule::in($groupIds)],
            'child_prices.*.pricing' => ['required', Rule::enum(AgeBandPricing::class)],
            'child_prices.*.value' => ['nullable', 'numeric', 'min:0', 'max:9999999999.99'],
        ];
    }

    /**
     * The values `UpdateChargeItem` takes. An edit that sends no `active` keeps the fare's own state.
     *
     * @return array{name: string, code: string, description: string|null, default_amount: string, charging_unit: string, allow_override: bool, active: bool, tax_ids: list<int>, child_prices: list<array{property_age_group_id: int, pricing: string, value: string|null}>|null}
     */
    public function chargeItemAttributes(?ChargeItem $fare = null): array
    {
        /** @var array<string, mixed> $validated */
        $validated = $this->validated();

        return [
            'name' => (string) $validated['name'],
            'code' => (string) $validated['code'],
            'description' => $fare?->description,
            'default_amount' => (string) $validated['default_amount'],
            'charging_unit' => (string) $validated['charging_unit'],
            'allow_override' => (bool) ($validated['allow_override'] ?? $fare->allow_override ?? true),
            'active' => (bool) ($validated['active'] ?? $fare->active ?? true),
            'tax_ids' => array_map(intval(...), array_values((array) ($validated['tax_ids'] ?? []))),
            'child_prices' => isset($validated['child_prices']) ? array_map(static fn (array $row): array => [
                'property_age_group_id' => (int) $row['property_age_group_id'],
                'pricing' => (string) $row['pricing'],
                'value' => isset($row['value']) ? (string) $row['value'] : null,
            ], array_values((array) $validated['child_prices'])) : null,
        ];
    }
}
