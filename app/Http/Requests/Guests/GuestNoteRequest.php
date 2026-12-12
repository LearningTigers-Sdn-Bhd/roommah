<?php

declare(strict_types=1);

namespace App\Http\Requests\Guests;

use App\Support\Input;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class GuestNoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->exists('body')) {
            $this->merge(['body' => Input::optionalText($this->input('body'))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'body' => ['bail', 'required', 'string', 'max:2000'],
        ];
    }
}
