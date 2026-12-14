<?php

declare(strict_types=1);

namespace App\Http\Requests\EInvoice;

use App\Enums\EInvoice\EInvoiceEnvironment;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SaveEInvoiceSettingsRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'enabled' => ['required', 'boolean'],
            'consolidation_enabled' => ['required', 'boolean'],
            'environment' => ['required', Rule::enum(EInvoiceEnvironment::class)],
            'live_confirmed' => ['sometimes', 'boolean'],
            'client_id' => ['nullable', 'string', 'max:100'],
            'client_secret' => ['nullable', 'string', 'max:255'],
            'certificate' => ['nullable', 'string', 'max:20000'],
            'private_key' => ['nullable', 'string', 'max:20000'],
            'supplier_name' => ['nullable', 'string', 'max:150'],
            'supplier_tin' => ['nullable', 'string', 'max:20'],
            'supplier_brn' => ['nullable', 'string', 'max:20'],
            'supplier_msic' => ['nullable', 'string', 'max:5'],
            'supplier_email' => ['nullable', 'email', 'max:150'],
            'supplier_phone' => ['nullable', 'string', 'max:20'],
            'supplier_address_line1' => ['nullable', 'string', 'max:150'],
            'supplier_city' => ['nullable', 'string', 'max:100'],
            'supplier_postcode' => ['nullable', 'string', 'max:5'],
            'supplier_state_code' => ['nullable', 'string', 'max:2'],
        ];
    }
}
