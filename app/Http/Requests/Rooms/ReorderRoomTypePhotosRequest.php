<?php

declare(strict_types=1);

namespace App\Http\Requests\Rooms;

use Illuminate\Foundation\Http\FormRequest;

final class ReorderRoomTypePhotosRequest extends FormRequest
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
            'order' => ['present', 'array', 'min:0'],
            'order.*' => ['integer', 'distinct'],
        ];
    }
}
