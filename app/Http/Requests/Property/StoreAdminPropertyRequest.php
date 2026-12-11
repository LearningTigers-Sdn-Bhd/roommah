<?php

declare(strict_types=1);

namespace App\Http\Requests\Property;

use App\Enums\Property\PropertyType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreAdminPropertyRequest extends FormRequest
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
            'country_code' => ['sometimes', 'string', 'size:2', 'alpha'],
        ];
    }
}
