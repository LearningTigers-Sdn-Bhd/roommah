<?php

declare(strict_types=1);

namespace App\Http\Requests\Guests;

use App\Enums\Guests\Gender;
use App\Enums\Property\Locale;
use App\Services\Guests\CountryOptions;
use Illuminate\Validation\Rule;
use Propaganistas\LaravelPhone\PhoneNumber;
use Propaganistas\LaravelPhone\Rules\Phone;

/**
 * Validation rules for a guest's profile fields.
 * A phone number typed without a country code is read as a number of the property's country.
 */
final class GuestProfileRules
{
    /**
     * @var list<string>
     */
    public const array FIELDS = [
        'full_name',
        'email',
        'phone',
        'nationality_code',
        'date_of_birth',
        'gender',
        'preferred_locale',
        'address_line1',
        'address_line2',
        'city',
        'state',
        'postal_code',
        'country_code',
    ];

    /**
     * @return array<string, list<mixed>>
     */
    public static function for(string $phoneRegion, bool $nameRequired = true, ?CountryOptions $countries = null): array
    {
        $countryCodes = ($countries ?? new CountryOptions)->codes();

        return [
            'full_name' => ['bail', $nameRequired ? 'required' : 'nullable', 'string', 'max:150'],
            'email' => ['bail', 'nullable', 'string', 'email:rfc', 'max:255'],
            'phone' => ['bail', 'nullable', 'string', 'max:30', (new Phone)->country($phoneRegion)->international()],
            'nationality_code' => ['bail', 'nullable', 'string', Rule::in($countryCodes)],
            'date_of_birth' => ['bail', 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'gender' => ['bail', 'nullable', 'string', Rule::enum(Gender::class)],
            'preferred_locale' => ['bail', 'nullable', 'string', Rule::enum(Locale::class)],
            'address_line1' => ['bail', 'nullable', 'string', 'max:150'],
            'address_line2' => ['bail', 'nullable', 'string', 'max:150'],
            'city' => ['bail', 'nullable', 'string', 'max:100'],
            'state' => ['bail', 'nullable', 'string', 'max:100'],
            'postal_code' => ['bail', 'nullable', 'string', 'max:20'],
            'country_code' => ['bail', 'nullable', 'string', Rule::in($countryCodes)],
        ];
    }

    /**
     * The profile fields of validated input, with the phone number in E.164. Other keys are dropped.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    public static function attributes(array $validated, string $phoneRegion): array
    {
        $attributes = array_intersect_key($validated, array_flip(self::FIELDS));

        if (is_string($attributes['phone'] ?? null) && $attributes['phone'] !== '') {
            $attributes['phone'] = (new PhoneNumber($attributes['phone'], $phoneRegion))->formatE164();
        }

        return $attributes;
    }
}
