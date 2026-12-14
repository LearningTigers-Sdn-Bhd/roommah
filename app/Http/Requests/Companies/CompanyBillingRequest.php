<?php

declare(strict_types=1);

namespace App\Http\Requests\Companies;

use App\Support\Input;
use App\Support\IsoCodes;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/**
 * Tax numbers and billing address, edited by staff until the company takes them over in the portal.
 */
final class CompanyBillingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $country = Str::of(Input::text($this->input('billing_country_code')))->upper()->toString();

        $this->merge([
            'brn' => Input::optionalText($this->input('brn')),
            'tin' => Input::optionalText($this->input('tin')),
            'sst_registration_number' => Input::optionalText($this->input('sst_registration_number')),
            'billing_address_line1' => Input::optionalText($this->input('billing_address_line1')),
            'billing_address_line2' => Input::optionalText($this->input('billing_address_line2')),
            'billing_city' => Input::optionalText($this->input('billing_city')),
            'billing_postal_code' => Input::optionalText($this->input('billing_postal_code')),
            'billing_state_code' => Input::optionalText($this->input('billing_state_code')),
            'billing_country_code' => $country === '' ? null : $country,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return self::fieldRules();
    }

    /**
     * The tax and billing address rules, shared with bulk add.
     *
     * @return array<string, list<mixed>>
     */
    public static function fieldRules(): array
    {
        return [
            'brn' => ['nullable', 'string', 'max:30'],
            'tin' => ['nullable', 'string', 'max:30'],
            'sst_registration_number' => ['nullable', 'string', 'max:30'],
            'billing_address_line1' => ['nullable', 'string', 'max:150'],
            'billing_address_line2' => ['nullable', 'string', 'max:150'],
            'billing_city' => ['nullable', 'string', 'max:100'],
            'billing_postal_code' => ['nullable', 'string', 'max:20'],
            'billing_state_code' => ['nullable', 'string', 'max:100'],
            'billing_country_code' => [
                'nullable', 'string', 'size:2',
                static function (string $attribute, mixed $value, Closure $fail): void {
                    if (! is_string($value) || ! IsoCodes::isCountry($value)) {
                        $fail(__('Pick a country from the list.'));
                    }
                },
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function billingAttributes(): array
    {
        return $this->validated();
    }
}
