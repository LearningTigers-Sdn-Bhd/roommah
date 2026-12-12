<?php

declare(strict_types=1);

namespace App\Http\Requests\Guests;

use App\Support\Input;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class BlacklistGuestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->exists('reason')) {
            $this->merge(['reason' => Input::optionalText($this->input('reason'))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'reason' => ['bail', 'required', 'string', 'max:500'],
        ];
    }
}
