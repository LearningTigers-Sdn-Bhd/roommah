<?php

declare(strict_types=1);

namespace App\Http\Requests\Staff;

use App\Enums\Property\PropertyType;
use App\Support\IsoCodes;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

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
            'owner_email' => ['required', 'email', 'max:255'],
            'country_code' => ['sometimes', 'string', 'size:2', 'alpha', static function (string $attribute, mixed $value, Closure $fail): void {
                if (is_string($value) && ! IsoCodes::isCountry($value)) {
                    $fail(__('Choose a valid country.'));
                }
            }],
        ];
    }
}
