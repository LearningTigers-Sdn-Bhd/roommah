<?php

declare(strict_types=1);

namespace App\Http\Requests\Commissions;

use App\Enums\Commissions\CommissionService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreCommissionRateRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'service' => ['bail', 'required', 'string', Rule::enum(CommissionService::class)],
            'rate' => ['bail', 'required', 'regex:/\A[0-9]{1,3}(?:\.[0-9]{1,2})?\z/', 'numeric', 'max:100'],
            'effective_from' => ['bail', 'required', 'string', 'date_format:Y-m-d'],
        ];
    }
}
