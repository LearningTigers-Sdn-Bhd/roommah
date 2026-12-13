<?php

declare(strict_types=1);

namespace App\Http\Requests\Registration;

use App\Enums\Registration\RegistrationCardScope;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateRegistrationCardSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'registration_card_scope' => ['required', 'string', Rule::enum(RegistrationCardScope::class)],
            'card_required_for_check_in' => ['required', 'boolean'],
            'id_document_retention_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'security_deposit_amount' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:9999999999.99'],
        ];
    }
}
