<?php

declare(strict_types=1);

namespace App\Http\Requests\Catalogues;

use Illuminate\Foundation\Http\FormRequest;

final class ReorderBankAccountsRequest extends FormRequest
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
            'bank_account_ids' => ['present', 'array', 'min:0'],
            'bank_account_ids.*' => ['integer', 'distinct'],
        ];
    }

    /**
     * @return list<int>
     */
    public function orderedIds(): array
    {
        return array_map('intval', array_values($this->validated('bank_account_ids')));
    }
}
