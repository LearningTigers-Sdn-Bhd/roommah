<?php

declare(strict_types=1);

namespace App\Http\Requests\Platform;

use App\Enums\Platform\AmenityType;
use App\Support\Input;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Add a category or rename one. The type is only sent when adding, because it never changes.
 */
final class AmenityCategoryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['name' => Input::text($this->input('name'))]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $isNew = $this->route('amenityCategory') === null;

        return [
            'name' => ['required', 'string', 'max:60', 'regex:/[A-Za-z0-9]/'],
            'type' => [$isNew ? 'required' : 'prohibited', Rule::enum(AmenityType::class)],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.regex' => __('Use at least one letter or number.'),
        ];
    }
}
