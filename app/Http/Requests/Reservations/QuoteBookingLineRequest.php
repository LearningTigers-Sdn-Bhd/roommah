<?php

declare(strict_types=1);

namespace App\Http\Requests\Reservations;

use App\Data\Reservations\NewAddOnData;
use App\Enums\Reservations\StayType;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class QuoteBookingLineRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'stay_type' => ['nullable', 'string', Rule::enum(StayType::class)],
            'room_type_id' => ['required', 'integer', 'min:1'],
            'rate_plan_id' => ['required', 'integer', 'min:1'],
            'company_id' => ['nullable', 'integer', 'min:1', 'max:9223372036854775807'],
            'arrival_date' => ['required', 'date_format:Y-m-d'],
            'departure_date' => ['required_unless:stay_type,day_use', 'nullable', 'date_format:Y-m-d'],
            'start_time' => ['required_if:stay_type,day_use', 'nullable', 'date_format:H:i'],
            'hours' => ['required_if:stay_type,day_use', 'nullable', 'integer', 'between:1,24'],
            'adults' => ['required', 'integer', 'min:1', 'max:99'],
            'child_ages' => ['nullable', 'array', 'max:20'],
            'child_ages.*' => ['required', 'integer', 'between:0,17'],
            'beds' => ['nullable', 'integer', 'min:1', 'max:99'],
            'whole_room' => ['nullable', 'boolean'],
            'override_total' => ['nullable', 'string', 'regex:/^\d+(\.\d{1,2})?$/'],
            'add_ons' => ['nullable', 'array', 'max:20'],
            'add_ons.*.charge_item_id' => ['required', 'integer', 'min:1'],
            'add_ons.*.quantity' => ['nullable', 'integer', 'min:1', 'max:999'],
            'add_ons.*.unit_amount' => ['nullable', 'string', 'regex:/^\d+(\.\d{1,2})?$/'],
            'add_ons.*.service_date' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    public function isDayUse(): bool
    {
        return $this->validated('stay_type') === StayType::DayUse->value;
    }

    /**
     * @return list<NewAddOnData>
     */
    public function addOns(): array
    {
        $addOns = $this->validated('add_ons');

        if (! is_array($addOns)) {
            return [];
        }

        return array_values(array_map(static fn (array $addOn): NewAddOnData => new NewAddOnData(
            chargeItemId: (int) $addOn['charge_item_id'],
            quantity: isset($addOn['quantity']) ? (int) $addOn['quantity'] : null,
            unitAmount: $addOn['unit_amount'] ?? null,
            serviceDate: isset($addOn['service_date']) ? CarbonImmutable::parse((string) $addOn['service_date']) : null,
        ), $addOns));
    }
}
