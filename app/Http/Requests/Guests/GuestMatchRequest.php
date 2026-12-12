<?php

declare(strict_types=1);

namespace App\Http\Requests\Guests;

use App\Support\Input;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class GuestMatchRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $cleaned = [];

        foreach (['name', 'email', 'phone', 'date_of_birth'] as $field) {
            if ($this->exists($field)) {
                $cleaned[$field] = Input::optionalText($this->input($field));
            }
        }

        if ($cleaned !== []) {
            $this->merge($cleaned);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'name' => ['bail', 'nullable', 'string', 'max:150'],
            'email' => ['bail', 'nullable', 'string', 'max:255'],
            'phone' => ['bail', 'nullable', 'string', 'max:30'],
            'date_of_birth' => ['bail', 'nullable', 'date_format:Y-m-d'],
            'id_numbers' => ['bail', 'nullable', 'array', 'max:5'],
            'id_numbers.*' => ['bail', 'string', 'max:40'],
            'exclude_guest_id' => ['bail', 'nullable', 'integer', 'min:1', 'max:999999999999999999'],
        ];
    }
}
