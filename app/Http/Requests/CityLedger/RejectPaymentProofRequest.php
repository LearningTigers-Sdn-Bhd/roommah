<?php

declare(strict_types=1);

namespace App\Http\Requests\CityLedger;

use App\Support\Input;
use Illuminate\Foundation\Http\FormRequest;

final class RejectPaymentProofRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['reason' => Input::text($this->input('reason'))]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:500']];
    }
}
