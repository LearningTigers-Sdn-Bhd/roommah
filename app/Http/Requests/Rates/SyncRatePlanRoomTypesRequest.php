<?php

declare(strict_types=1);

namespace App\Http\Requests\Rates;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class SyncRatePlanRoomTypesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        if (! $this->has('room_type_ids')) {
            $this->merge(['room_type_ids' => []]);
        }
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'room_type_ids' => ['present', 'array'],
            'room_type_ids.*' => ['integer', 'min:1', 'max:999999999999999999', 'distinct'],
        ];
    }

    /**
     * @return list<int>
     */
    public function roomTypeIds(): array
    {
        /** @var list<int|string> $ids */
        $ids = $this->validated('room_type_ids');

        return array_values(array_unique(array_map(intval(...), $ids)));
    }
}
