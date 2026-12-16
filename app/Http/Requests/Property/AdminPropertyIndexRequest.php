<?php

declare(strict_types=1);

namespace App\Http\Requests\Property;

use Illuminate\Foundation\Http\FormRequest;

final class AdminPropertyIndexRequest extends FormRequest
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
            'search' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', 'string', 'max:50'],
            'type' => ['nullable', 'string', 'max:50'],
            'partner' => $this->input('partner') === 'direct' ? ['string'] : ['bail', 'nullable', 'integer', 'min:1', 'exists:partners,id'],
            'sort' => ['nullable', 'string', 'max:50'],
        ];
    }
}
