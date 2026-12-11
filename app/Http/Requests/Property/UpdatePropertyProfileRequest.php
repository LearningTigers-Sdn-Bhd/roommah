<?php

declare(strict_types=1);

namespace App\Http\Requests\Property;

use App\Support\IsoCodes;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

final class UpdatePropertyProfileRequest extends FormRequest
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
            'about' => ['nullable', 'string', 'max:3000'],
            'address_line1' => ['nullable', 'string', 'max:255'],
            'address_line2' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'state_code' => ['nullable', 'string', 'max:50'],
            'postal_code' => ['nullable', 'string', 'max:20'],
            'country_code' => ['sometimes', 'string', 'size:2', 'alpha', static function (string $attribute, mixed $value, Closure $fail): void {
                if (is_string($value) && ! IsoCodes::isCountry($value)) {
                    $fail(__('Choose a valid country.'));
                }
            }],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:50'],
        ];
    }
}
