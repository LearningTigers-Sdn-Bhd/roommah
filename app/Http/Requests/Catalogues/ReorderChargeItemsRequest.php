<?php

declare(strict_types=1);

namespace App\Http\Requests\Catalogues;

use Illuminate\Foundation\Http\FormRequest;

final class ReorderChargeItemsRequest extends FormRequest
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
            'charge_item_ids' => ['present', 'list'],
            'charge_item_ids.*' => ['integer', 'distinct'],
        ];
    }
}
