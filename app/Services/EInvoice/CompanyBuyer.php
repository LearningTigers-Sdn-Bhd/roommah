<?php

declare(strict_types=1);

namespace App\Services\EInvoice;

use App\Models\Companies\Company;

/**
 * A company buyer needs a TIN and a registration number, so LHDN can match it. Individuals are not supported yet.
 */
final class CompanyBuyer
{
    /** @return array<string, string> */
    public function from(Company $company): array
    {
        return [
            'name' => (string) $company->name,
            'tin' => (string) $company->tin,
            'brn' => (string) $company->brn,
            'msic' => '',
            'industry' => '',
            'email' => (string) $company->contact_email,
            'phone' => (string) $company->contact_phone,
            'address' => (string) $company->billing_address_line1,
            'city' => (string) $company->billing_city,
            'postcode' => (string) $company->billing_postal_code,
            'state' => (string) $company->billing_state_code,
        ];
    }

    /** @return list<string> */
    public function missing(Company $company): array
    {
        $checks = [
            'tax number (TIN)' => filled($company->tin),
            'registration number (BRN)' => filled($company->brn),
            'billing street address' => filled($company->billing_address_line1),
            'billing city' => filled($company->billing_city),
            'billing postcode' => filled($company->billing_postal_code),
            'billing state code (2 digits)' => preg_match('/^\d{2}$/', (string) $company->billing_state_code) === 1,
        ];

        return array_keys(array_filter($checks, fn (bool $filled): bool => ! $filled));
    }
}
