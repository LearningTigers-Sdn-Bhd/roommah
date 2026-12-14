<?php

declare(strict_types=1);

namespace App\Http\Requests\CityLedger;

use App\Support\Input;
use Illuminate\Foundation\Http\FormRequest;

final class CompanyPortalLoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'portal_email' => Input::optionalText($this->input('portal_email')),
            'portal_cancel_cutoff_days' => Input::optionalText($this->input('portal_cancel_cutoff_days')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'portal_email' => ['nullable', 'string', 'email', 'max:255'],
            'portal_cancel_cutoff_days' => ['nullable', 'integer', 'min:0', 'max:365'],
        ];
    }
}
