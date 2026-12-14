<?php

declare(strict_types=1);

namespace App\Http\Requests\CityLedger;

use App\Support\Input;
use Illuminate\Foundation\Http\FormRequest;

final class IssueCreditNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'amount' => Input::text($this->input('amount')),
            'reason' => Input::text($this->input('reason')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'string', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'reason' => ['required', 'string', 'max:500'],
        ];
    }
}
