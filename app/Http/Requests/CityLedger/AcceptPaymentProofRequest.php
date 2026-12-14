<?php

declare(strict_types=1);

namespace App\Http\Requests\CityLedger;

use Illuminate\Foundation\Http\FormRequest;

final class AcceptPaymentProofRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'payment_method_id' => ['nullable', 'integer', 'min:1', 'max:9223372036854775807'],
        ];
    }
}
