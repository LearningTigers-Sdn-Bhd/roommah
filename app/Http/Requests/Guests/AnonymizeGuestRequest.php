<?php

declare(strict_types=1);

namespace App\Http\Requests\Guests;

use App\Support\Input;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class AnonymizeGuestRequest extends FormRequest
{
    public const string CONFIRMATION_WORD = 'Confirm';

    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->exists('confirmation')) {
            $this->merge(['confirmation' => Input::optionalText($this->input('confirmation'))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'confirmation' => [
                'bail',
                'required',
                'string',
                static function (string $attribute, mixed $value, Closure $fail): void {
                    if ($value !== self::CONFIRMATION_WORD) {
                        $fail(__('Type :word to archive this guest.', ['word' => self::CONFIRMATION_WORD]));
                    }
                },
            ],
        ];
    }
}
