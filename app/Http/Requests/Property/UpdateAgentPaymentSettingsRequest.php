<?php

declare(strict_types=1);

namespace App\Http\Requests\Property;

use Illuminate\Foundation\Http\FormRequest;

final class UpdateAgentPaymentSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'agent_deposit_percent' => ['required', 'integer', 'between:1,100'],
            'agent_deposit_hours' => ['required', 'integer', 'between:1,8760'],
            'agent_full_payment_days' => ['required', 'integer', 'between:1,365'],
        ];
    }
}
