<?php

declare(strict_types=1);

namespace App\Services\EInvoice;

use App\Models\EInvoice\PropertyEInvoiceSetting;

/**
 * The hotel, as LHDN sees the supplier on every document. Nothing is filled in for it: a gap is listed.
 */
final class SupplierDetails
{
    /** @return array<string, string> */
    public function from(PropertyEInvoiceSetting $settings): array
    {
        return [
            'name' => (string) $settings->supplier_name,
            'tin' => (string) $settings->supplier_tin,
            'brn' => (string) $settings->supplier_brn,
            'msic' => (string) $settings->supplier_msic,
            'industry' => 'Hotel and accommodation services',
            'email' => (string) $settings->supplier_email,
            'phone' => (string) $settings->supplier_phone,
            'address' => (string) $settings->supplier_address_line1,
            'city' => (string) $settings->supplier_city,
            'postcode' => (string) $settings->supplier_postcode,
            'state' => (string) $settings->supplier_state_code,
        ];
    }

    /** @return list<string> The labels of every missing or malformed field. Empty when the hotel is ready. */
    public function missing(PropertyEInvoiceSetting $settings): array
    {
        $checks = [
            'registered name' => filled($settings->supplier_name),
            'tax number (TIN)' => filled($settings->supplier_tin),
            'registration number (BRN, 12 digits)' => preg_match('/^\d{12}$/', (string) $settings->supplier_brn) === 1,
            'MSIC code (5 digits)' => preg_match('/^\d{5}$/', (string) $settings->supplier_msic) === 1,
            'email' => filled($settings->supplier_email),
            'phone' => filled($settings->supplier_phone),
            'street address' => filled($settings->supplier_address_line1),
            'city' => filled($settings->supplier_city),
            'postcode (5 digits)' => preg_match('/^\d{5}$/', (string) $settings->supplier_postcode) === 1,
            'state code (2 digits)' => preg_match('/^\d{2}$/', (string) $settings->supplier_state_code) === 1,
        ];

        return array_keys(array_filter($checks, fn (bool $filled): bool => ! $filled));
    }
}
