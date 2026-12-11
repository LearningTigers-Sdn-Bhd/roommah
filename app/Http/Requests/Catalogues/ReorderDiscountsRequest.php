<?php

declare(strict_types=1);

namespace App\Http\Requests\Catalogues;

use Illuminate\Foundation\Http\FormRequest;

final class ReorderDiscountsRequest extends FormRequest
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
            'discount_ids' => ['present', 'array', 'min:0'],
            'discount_ids.*' => ['integer', 'distinct'],
        ];
    }

    /**
     * @return list<int>
     */
    public function orderedIds(): array
    {
        return array_map('intval', array_values($this->validated('discount_ids')));
    }
}
