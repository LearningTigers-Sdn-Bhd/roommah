<?php

declare(strict_types=1);

namespace App\Http\Requests\Packages;

use App\Enums\Catalogues\ChargingUnit;
use App\Models\Property\Property;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class PackageSetupRequest extends FormRequest
{
    /** @return array<string,mixed> */
    public function rules(): array
    {
        $property = $this->route('property');
        abort_unless($property instanceof Property, 404);
        $local = fn (string $table) => Rule::exists($table, 'id')->where('property_id', $property->id);
        $amount = ['required', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'];
        $count = ['nullable', 'integer', 'between:1,99'];

        return [
            'legs' => 'sometimes|array|list|max:30',
            'legs.*' => 'array:leg_property_id,partner_rate_plan_id,third_party_name,default_nights',
            'legs.*.leg_property_id' => 'nullable|integer|min:1',
            'legs.*.partner_rate_plan_id' => 'nullable|integer|min:1',
            'legs.*.third_party_name' => 'nullable|string|max:150',
            'legs.*.default_nights' => 'required|integer|between:1,30',
            'prices' => 'sometimes|array|max:500',
            'prices.*' => 'array:room_type_id,arrival_from,arrival_to,min_pax,max_pax,min_guests,amount,children',
            'prices.*.room_type_id' => ['nullable', 'integer', $local('room_types')],
            'prices.*.arrival_from' => 'required|date_format:Y-m-d',
            'prices.*.arrival_to' => 'required|date_format:Y-m-d|after_or_equal:prices.*.arrival_from',
            'prices.*.amount' => $amount,
            'prices.*.min_pax' => $count, 'prices.*.max_pax' => $count, 'prices.*.min_guests' => $count,
            'prices.*.children' => 'sometimes|array',
            'prices.*.children.*' => 'array:property_age_group_id,amount',
            'prices.*.children.*.property_age_group_id' => ['required', 'integer', $local('property_age_groups')],
            'prices.*.children.*.amount' => $amount,
            'activities' => 'sometimes|array|max:100',
            'activities.*' => 'array:facility_id,facility_session_id,day_offset,is_default_selected',
            'activities.*.facility_id' => ['required', 'integer', $local('facilities')],
            'activities.*.facility_session_id' => ['nullable', 'integer', $local('facility_sessions')],
            'activities.*.day_offset' => 'required|integer|between:0,60',
            'activities.*.is_default_selected' => 'sometimes|boolean',
            'inclusions' => 'sometimes|array|max:100',
            'inclusions.*' => 'array:charge_item_id,meal_period_id,charging_unit,quantity,allocated_amount,starts_on,ends_on',
            'inclusions.*.charge_item_id' => ['required', 'integer', $local('charge_items')],
            'inclusions.*.meal_period_id' => ['nullable', 'integer', $local('meal_periods')],
            'inclusions.*.charging_unit' => ['required', Rule::enum(ChargingUnit::class)],
            'inclusions.*.quantity' => 'required|integer|between:1,999',
            'inclusions.*.allocated_amount' => $amount,
            'inclusions.*.starts_on' => 'required|in:arrival_day,day_after_arrival',
            'inclusions.*.ends_on' => 'required|in:departure_day,night_before_departure',
            'tour_facility_id' => ['nullable', 'integer', $local('facilities')],
            'extra_adult_amount' => ['sometimes', ...$amount], 'extra_child_amount' => ['sometimes', ...$amount],
            'single_supplement' => ['sometimes', ...$amount],
            'single_supplement_percent' => 'nullable|decimal:0,2|between:0,500',
            'bed_single_supplement_percent' => 'nullable|decimal:0,2|between:0,500',
            'child_with_one_adult_pays_adult' => 'sometimes|boolean', 'drop_out_pricing' => 'nullable|in:keep_price,reprice',
        ];
    }
}
