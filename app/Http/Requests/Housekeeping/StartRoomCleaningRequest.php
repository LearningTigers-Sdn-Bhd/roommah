<?php

declare(strict_types=1);

namespace App\Http\Requests\Housekeeping;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class StartRoomCleaningRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'housekeeper_id' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
