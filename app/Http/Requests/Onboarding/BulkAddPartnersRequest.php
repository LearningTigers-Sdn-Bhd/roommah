<?php

declare(strict_types=1);

namespace App\Http\Requests\Onboarding;

use App\Services\Platform\PartnerSpreadsheets;
use Illuminate\Foundation\Http\FormRequest;

final class BulkAddPartnersRequest extends FormRequest
{
    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'rows' => ['required', 'array', 'list', 'min:1', 'max:'.PartnerSpreadsheets::MAX_ROWS],
            'rows.*.partner_name' => ['required', 'string', 'max:150'],
            'rows.*.name' => ['required', 'string', 'max:150'],
            'rows.*.email' => ['required', 'email', 'max:255', 'distinct:ignore_case'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['rows.*.partner_name' => __('partner name'), 'rows.*.name' => __('user name'), 'rows.*.email' => __('email')];
    }
}
