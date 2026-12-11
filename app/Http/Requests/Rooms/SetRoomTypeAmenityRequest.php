<?php

declare(strict_types=1);

namespace App\Http\Requests\Rooms;

use Illuminate\Foundation\Http\FormRequest;

final class SetRoomTypeAmenityRequest extends FormRequest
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
            'amenity_id' => ['required', 'integer', 'min:1'],
            'active' => ['required', 'boolean'],
        ];
    }
}
