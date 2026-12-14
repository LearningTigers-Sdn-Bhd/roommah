<?php

declare(strict_types=1);

namespace App\Http\Requests\Facilities;

use App\Enums\Facilities\FacilityBookedBy;
use App\Enums\Facilities\FacilityRateBasis;
use App\Http\Requests\Catalogues\CatalogueRules;
use App\Models\Facilities\Facility;
use App\Models\Property\Property;
use App\Support\Input;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use LogicException;

final class SaveFacilityRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $name = Input::text($this->input('name'));
        $facility = $this->route('facility');
        $fallback = $facility instanceof Facility ? $facility->chargeItem->transactionCode->code : Str::limit(CatalogueRules::normalizeCode($name), 20, '');
        $this->merge([
            'name' => $name,
            'code' => CatalogueRules::normalizeCode($this->input('code', $fallback === '' ? 'FACILITY' : $fallback)),
        ]);
        if ($this->boolean('charge_by_hand')) {
            $this->merge(['default_amount' => null]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $property = $this->route('property');
        $facility = $this->route('facility');
        if (! $property instanceof Property) {
            throw new LogicException('Missing property route binding.');
        }
        $item = $facility instanceof Facility ? $facility->chargeItem : null;

        return [
            'name' => CatalogueRules::name($property, $item?->id),
            'code' => CatalogueRules::code($property, $item?->transaction_code_id),
            'description' => ['nullable', 'string', 'max:2000'],
            'booked_by' => ['required', Rule::enum(FacilityBookedBy::class)],
            'capacity' => ['required', 'integer', 'between:1,100000'],
            'rate_basis' => ['required', Rule::enum(FacilityRateBasis::class)],
            'charge_by_hand' => ['sometimes', 'boolean'],
            'default_amount' => ['required_unless:charge_by_hand,true', 'nullable', ...CatalogueRules::money($property), 'min:0.01', 'max:9999999999.99'],
            'private_amount' => ['nullable', 'prohibited_unless:booked_by,person', ...CatalogueRules::money($property), 'min:0', 'max:9999999999.99'],
            'active' => ['sometimes', 'boolean'],
            'needs_guide' => ['sometimes', 'boolean'],
            'needs_boat' => ['sometimes', 'boolean'],
            'tax_ids' => ['sometimes', 'array', 'list'],
            'tax_ids.*' => ['integer', 'distinct', Rule::exists('taxes', 'id')->where('property_id', $property->id)],
        ];
    }
}
