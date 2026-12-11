<?php

declare(strict_types=1);

namespace App\Http\Requests\Property;

use Illuminate\Foundation\Http\FormRequest;

final class UpdatePropertyBusinessRequest extends FormRequest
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
            'legal_name' => ['nullable', 'string', 'max:255'],
            'registration_number' => ['nullable', 'string', 'max:100'],
            'tin' => ['nullable', 'string', 'max:100'],
            'licences' => ['present', 'array', 'max:20'],
            'licences.*.id' => ['nullable', 'integer'],
            'licences.*.issuer' => ['required', 'string', 'max:150'],
            'licences.*.number' => ['required', 'string', 'max:50'],
            'licences.*.expires_on' => ['nullable', 'date'],
            'licences.*.show_on_documents' => ['required', 'boolean'],
        ];
    }
}
