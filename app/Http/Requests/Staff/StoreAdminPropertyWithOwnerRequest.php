<?php

declare(strict_types=1);

namespace App\Http\Requests\Staff;

use App\Enums\Property\PropertyType;
use App\Support\IsoCodes;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

final class StoreAdminPropertyWithOwnerRequest extends FormRequest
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
            'name' => ['required', 'string', 'max:150'],
            'type' => ['required', 'string', Rule::enum(PropertyType::class)],
            'setup_method' => ['sometimes', 'required', Rule::in(['invite', 'password'])],
            'password' => ['exclude_unless:setup_method,password', 'required', 'string', 'max:72', 'confirmed', Password::default()],
            'owner_name' => ['required_if:setup_method,password', 'nullable', 'string', 'max:100', 'regex:~^[\pL\pM .’\x27/@-]+$~u'],
            'unit_owners' => ['sometimes', 'boolean'],
            'owner_email' => ['required', 'email', 'max:255'],
            'country_code' => ['sometimes', 'string', 'size:2', 'alpha', static function (string $attribute, mixed $value, Closure $fail): void {
                if (is_string($value) && ! IsoCodes::isCountry($value)) {
                    $fail(__('Choose a valid country.'));
                }
            }],
        ];
    }
}
