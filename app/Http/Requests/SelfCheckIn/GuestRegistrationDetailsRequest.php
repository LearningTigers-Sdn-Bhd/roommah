<?php

declare(strict_types=1);

namespace App\Http\Requests\SelfCheckIn;

use App\Enums\Guests\Gender;
use App\Services\Guests\CountryOptions;
use Illuminate\Validation\Rule;

final class GuestRegistrationDetailsRequest extends GuestRegistrationRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        $countries = Rule::in(app(CountryOptions::class)->codes());

        return [
            'full_name' => ['sometimes', 'required', 'string', 'max:150'],
            'nationality_code' => ['nullable', 'string', $countries],
            'date_of_birth' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today', 'after_or_equal:1900-01-01'],
            'gender' => ['nullable', 'string', Rule::enum(Gender::class)],
            'phone' => ['nullable', 'string', 'max:30'],
            'address_line1' => ['nullable', 'string', 'max:200'],
            'address_line2' => ['nullable', 'string', 'max:200'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'country_code' => ['nullable', 'string', $countries],
            'vehicle_plate' => ['nullable', 'string', 'max:20'],
            'remarks' => ['nullable', 'string', 'max:500'],
            'email' => ['missing'],
            'identity_document_id' => ['missing'],
        ];
    }
}
