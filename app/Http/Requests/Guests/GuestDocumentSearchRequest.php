<?php

declare(strict_types=1);

namespace App\Http\Requests\Guests;

use App\Services\Guests\IdentityNumber;
use Illuminate\Foundation\Http\FormRequest;

final class GuestDocumentSearchRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $number = $this->isJson() ? $this->json('number') : $this->post('number');
        $this->merge(['number' => is_string($number) ? (new IdentityNumber)->normalize($number) : $number]);
    }

    /** @return array<string, list<string>> */
    public function rules(): array
    {
        return [
            'number' => ['bail', 'required', 'string', 'min:4', 'max:40'],
            'page' => ['sometimes', 'integer', 'between:1,1000000'],
        ];
    }
}
