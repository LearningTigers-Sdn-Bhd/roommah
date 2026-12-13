<?php

declare(strict_types=1);

namespace App\Http\Requests\Housekeeping;

use App\Support\Input;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class SetRoomFlagRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('remark')) {
            $this->merge(['remark' => Input::optionalText($this->input('remark'))]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'value' => ['sometimes', 'boolean'],
            'remark' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }
}
