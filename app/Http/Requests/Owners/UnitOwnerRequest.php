<?php

declare(strict_types=1);

namespace App\Http\Requests\Owners;

use App\Enums\Guests\Gender;
use App\Enums\Owners\UnitOwnerKind;
use App\Support\Input;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UnitOwnerRequest extends FormRequest
{
    private const array TEXT_FIELDS = [
        'name', 'identity_number', 'phone', 'email', 'address', 'notes', 'registration_number',
        'pic_name', 'pic_identity_number', 'pic_phone', 'pic_email', 'login_email',
    ];

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $clean = [];

        foreach (self::TEXT_FIELDS as $field) {
            $clean[$field] = Input::optionalText($this->input($field));
        }

        $this->merge($clean);
    }

    /**
     * An individual needs the person's details. A company needs its own and a person in charge.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $company = $this->input('kind') === UnitOwnerKind::Company->value;
        $company_only = $company ? 'required' : 'prohibited';

        return [
            'kind' => ['required', Rule::enum(UnitOwnerKind::class)],
            'name' => ['bail', 'required', 'string', 'max:120'],
            'identity_number' => [$company ? 'prohibited' : 'required', 'nullable', 'string', 'max:30'],
            'gender' => [$company ? 'prohibited' : 'required', 'nullable', Rule::enum(Gender::class)],
            'phone' => [$company ? 'prohibited' : 'required', 'nullable', 'string', 'max:40'],
            'email' => ['required', 'string', 'email:rfc', 'max:255'],
            'address' => ['required', 'string', 'max:500'],
            'registration_number' => [$company_only, 'nullable', 'string', 'max:40'],
            'pic_name' => [$company_only, 'nullable', 'string', 'max:120'],
            'pic_identity_number' => [$company_only, 'nullable', 'string', 'max:30'],
            'pic_gender' => [$company_only, 'nullable', Rule::enum(Gender::class)],
            'pic_phone' => [$company_only, 'nullable', 'string', 'max:40'],
            'pic_email' => [$company_only, 'nullable', 'string', 'email:rfc', 'max:255'],
            'notes' => ['nullable', 'string', 'max:500'],
            'login_email' => ['nullable', 'string', 'email:rfc', 'max:255'],
        ];
    }

    /**
     * The owner columns only: the login email is applied by its own Action.
     *
     * @return array<string, mixed>
     */
    public function ownerAttributes(): array
    {
        $validated = $this->safe()->except('login_email');
        $company = ($validated['kind'] ?? null) === UnitOwnerKind::Company->value;
        $onlyKind = $company
            ? ['identity_number', 'gender', 'phone']
            : ['registration_number', 'pic_name', 'pic_identity_number', 'pic_gender', 'pic_phone', 'pic_email'];

        return [...$validated, ...array_fill_keys($onlyKind, null)];
    }

    public function loginEmail(): ?string
    {
        $email = $this->validated('login_email');

        return is_string($email) ? $email : null;
    }
}
