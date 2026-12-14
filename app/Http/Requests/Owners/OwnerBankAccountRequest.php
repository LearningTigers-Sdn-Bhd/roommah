<?php

declare(strict_types=1);

namespace App\Http\Requests\Owners;

use App\Support\Input;
use Illuminate\Foundation\Http\FormRequest;

final class OwnerBankAccountRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'bank_name' => Input::text($this->input('bank_name')),
            'account_name' => Input::text($this->input('account_name')),
            'account_number' => preg_replace('/\s+/', '', Input::text($this->input('account_number'))),
            'swift_code' => Input::optionalText($this->input('swift_code')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'bank_name' => ['required', 'string', 'max:100'],
            'account_name' => ['required', 'string', 'max:120'],
            'account_number' => ['required', 'string', 'regex:/^[0-9A-Za-z-]{5,34}$/'],
            'swift_code' => ['nullable', 'string', 'regex:/^[A-Za-z0-9]{8}([A-Za-z0-9]{3})?$/'],
        ];
    }

    /**
     * @return array{bank_name: string, account_name: string, account_number: string, swift_code: string|null}
     */
    public function accountAttributes(): array
    {
        /** @var array{bank_name: string, account_name: string, account_number: string, swift_code: string|null} */
        return $this->validated();
    }
}
