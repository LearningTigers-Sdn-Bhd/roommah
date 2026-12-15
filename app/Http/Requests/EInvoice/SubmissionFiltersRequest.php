<?php

declare(strict_types=1);

namespace App\Http\Requests\EInvoice;

use App\Enums\EInvoice\EInvoiceScope;
use App\Enums\EInvoice\EInvoiceStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SubmissionFiltersRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(EInvoiceStatus::class)],
            'scope' => ['nullable', Rule::enum(EInvoiceScope::class)],
            'page' => ['sometimes', 'integer', 'min:1', 'max:1000000'],
        ];
    }
}
