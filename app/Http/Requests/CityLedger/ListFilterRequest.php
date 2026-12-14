<?php

declare(strict_types=1);

namespace App\Http\Requests\CityLedger;

use Illuminate\Foundation\Http\FormRequest;

/**
 * The text filters of a list page. A list or an oversized value is a validation error, never a 500.
 */
final class ListFilterRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'string', 'max:30'],
            'type' => ['nullable', 'string', 'max:30'],
        ];
    }

    public function filter(string $key): string
    {
        return (string) ($this->validated($key) ?? '');
    }
}
