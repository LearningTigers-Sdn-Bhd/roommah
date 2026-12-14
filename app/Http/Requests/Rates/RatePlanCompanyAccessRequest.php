<?php

declare(strict_types=1);

namespace App\Http\Requests\Rates;

use App\Enums\Companies\CompanyAccess;
use App\Enums\Companies\CompanyRateMarket;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class RatePlanCompanyAccessRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'company_access' => ['required', Rule::enum(CompanyAccess::class)],
            'company_at_desk' => ['nullable', 'boolean'],
            'company_in_portal' => ['nullable', 'boolean'],
            'company_market' => ['nullable', Rule::enum(CompanyRateMarket::class)],
            'company_ids' => ['nullable', 'array', 'max:500'],
            'company_ids.*' => ['integer', 'min:1', 'max:9223372036854775807'],
        ];
    }
}
