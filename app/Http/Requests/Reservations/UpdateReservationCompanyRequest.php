<?php

declare(strict_types=1);

namespace App\Http\Requests\Reservations;

use App\Enums\Reservations\CollectedTaxesPayer;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateReservationCompanyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'company_id' => ['nullable', 'integer', 'min:1'],
            'collected_taxes_payer' => ['nullable', 'string', Rule::enum(CollectedTaxesPayer::class)],
            'credit_override_reason' => ['nullable', 'string', 'max:500'],
        ];
    }
}
