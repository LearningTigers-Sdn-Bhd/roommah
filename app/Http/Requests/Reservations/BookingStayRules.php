<?php

declare(strict_types=1);

namespace App\Http\Requests\Reservations;

use App\Enums\Reservations\BillingMode;
use App\Enums\Reservations\CollectedTaxesPayer;
use App\Enums\Reservations\StayType;
use App\Models\Property\Property;
use App\Models\Reservations\BookingSource;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Validation rules and after-checks for the stay & source section of StoreBookingRequest.
 */
final class BookingStayRules
{
    /**
     * @return array<string, list<mixed>>
     */
    public function rules(Property $property): array
    {
        return [
            'booking_source_id' => ['required', 'integer', Rule::exists('booking_sources', 'id')->where('property_id', $property->id)->where('is_active', true)],
            'external_reference' => ['nullable', 'string', 'max:100'],
            'arrival_date' => ['required', 'date_format:Y-m-d'],
            'stay_type' => ['nullable', 'string', Rule::enum(StayType::class)],
            'departure_date' => ['required_unless:stay_type,day_use', 'nullable', 'date_format:Y-m-d'],
            'start_time' => ['required_if:stay_type,day_use', 'nullable', 'date_format:H:i'],
            'arrival_time' => ['nullable', 'date_format:H:i'],
            'departure_time' => ['nullable', 'date_format:H:i'],
            'group_name' => ['nullable', 'string', 'max:150'],
            'company_id' => ['nullable', 'integer', 'min:1'],
            'sales_person_id' => ['nullable', 'integer', 'min:1'],
            'market_segment_id' => ['nullable', 'integer', 'min:1'],
            'billing_mode' => ['nullable', 'string', Rule::enum(BillingMode::class)],
            'collected_taxes_payer' => ['nullable', 'string', Rule::enum(CollectedTaxesPayer::class)],
            'notes' => ['nullable', 'string', 'max:2000'],
            'credit_override_reason' => ['nullable', 'string', 'max:500'],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function validateSource(Validator $validator, ?BookingSource $source, array $input): void
    {
        if ($validator->errors()->has('booking_source_id') || $source === null) {
            return;
        }

        $type = $source->type;

        if ($type->isBookingEngine()) {
            $validator->errors()->add('booking_source_id', __('This booking source is not available. Pick another.'));

            return;
        }

        if ($type->requiresCompany() && empty($input['company_id'])) {
            $validator->errors()->add('company_id', __('Select the company.'));
        }

        if ($type->requiresExternalReference() && trim((string) ($input['external_reference'] ?? '')) === '') {
            $validator->errors()->add('external_reference', __('Enter the OTA booking number.'));
        }
    }
}
