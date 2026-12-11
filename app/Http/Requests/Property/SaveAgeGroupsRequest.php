<?php

declare(strict_types=1);

namespace App\Http\Requests\Property;

use Illuminate\Foundation\Http\FormRequest;

final class SaveAgeGroupsRequest extends FormRequest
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
            'groups' => ['present', 'array', 'max:10'],
            'groups.*.id' => ['nullable', 'integer'],
            'groups.*.label' => ['required', 'string', 'max:50', 'distinct:ignore_case'],
            'groups.*.max_age' => ['required', 'integer', 'min:0', 'max:17'],
        ];
    }
}
