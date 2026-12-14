<?php

declare(strict_types=1);

namespace App\Http\Requests\EInvoice;

use Brick\Math\BigDecimal;
use Illuminate\Foundation\Http\FormRequest;

final class IssueCreditNoteRequest extends FormRequest
{
    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'refund' => ['required', 'boolean'],
        ];
    }

    public function amount(): BigDecimal
    {
        return BigDecimal::of((string) $this->validated('amount'));
    }
}
